<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ruvelo\Wiki\Access\Access;
use Ruvelo\Wiki\Exceptions\EditConflict;
use Ruvelo\Wiki\Exceptions\InvalidTitle;
use Ruvelo\Wiki\Exceptions\PageAlreadyExists;
use Ruvelo\Wiki\Http\Controllers\Concerns\ChecksAccess;
use Ruvelo\Wiki\Markdown\Renderer;
use Ruvelo\Wiki\Models\Page;
use Ruvelo\Wiki\Models\Space;
use Ruvelo\Wiki\Support\Navigation;
use Symfony\Component\HttpFoundation\Response;

class PageController extends Controller
{
    use ChecksAccess;

    public function home(): Response
    {
        return $this->show(config('wiki.home', 'home'));
    }

    public function index(Request $request): Response
    {
        $pages = Page::query()
            ->visibleTo($request->user())
            ->orderBy('title')
            ->paginate(config('wiki.per_page', 50), ['id', 'title', 'slug', 'updated_at']);

        return response()->view('wiki::index', ['pages' => $pages]);
    }

    public function show(string $slug): Response
    {
        $page = Page::query()->where('slug', $slug)->first();
        $user = auth()->user();
        $access = app(Access::class);

        // A page you may not see looks like no page at all, except that it
        // can't be created again.
        if ($page === null || ! $access->can($user, 'view', $page)) {
            return response()->view('wiki::missing', [
                'slug' => $slug,
                'title' => Str::ucfirst(str_replace('-', ' ', $slug)),
                'canCreate' => $page === null,
            ], 404);
        }

        $html = $page->html();

        return response()->view('wiki::show', [
            'page' => $page,
            'html' => $html,
            'outline' => Navigation::outline($html),
            'author' => $page->revisions()->with('author')->first()?->authorName(),
            'backlinks' => $page->backlinks()->visibleTo($user)->orderBy('title')->get(['id', 'title', 'slug']),
            'space' => $page->space,
            'canEditPage' => $access->can($user, 'edit', $page),
            'canAdminPage' => $access->can($user, 'admin', $page),
        ]);
    }

    public function create(Request $request): Response
    {
        $spaces = app(Access::class)->editableSpaces($request->user());
        abort_if($spaces->isEmpty(), 403);

        return response()->view('wiki::edit', [
            'page' => null,
            'title' => (string) $request->query('title', ''),
            'body' => '',
            'base' => null,
            'preview' => '',
            'spaces' => $spaces,
            'space' => (string) $request->query('space', ''),
        ]);
    }

    public function store(Request $request, Renderer $renderer): Response|RedirectResponse
    {
        $data = $this->validated($request);

        if ($request->input('action') === 'preview') {
            return $this->previewForm(null, $data, $renderer);
        }

        $space = $this->targetSpace($request, null);

        try {
            $page = Page::draft($data['title'], $space);
        } catch (InvalidTitle|PageAlreadyExists $e) {
            throw ValidationException::withMessages(['title' => $e instanceof PageAlreadyExists ? __('wiki::wiki.messages.title_taken') : $e->getMessage()]);
        }

        $page->commit($data['title'], $data['body'], $data['summary'] ?? 'Created page', $request->user());

        return redirect()->route('wiki.show', $page)->with('wiki.status', __('wiki::wiki.messages.created'));
    }

    public function edit(Request $request, Page $page): Response
    {
        $this->authorizeWiki('edit', $page);

        return response()->view('wiki::edit', [
            'spaces' => app(Access::class)->editableSpaces($request->user()),
            'space' => $page->space?->slug,
            'page' => $page,
            'title' => $page->title,
            'body' => $page->body,
            'base' => $page->currentRevisionId(),
            'preview' => $page->html(),
        ]);
    }

    /**
     * The editor's live preview: Markdown in, HTML fragment out.
     */
    public function preview(Request $request, Renderer $renderer): Response
    {
        $data = $request->validate(['body' => ['nullable', 'string']]);

        return response($renderer->render($data['body'] ?? ''))->header('Content-Type', 'text/html; charset=UTF-8');
    }

    public function update(Request $request, Page $page, Renderer $renderer): Response|RedirectResponse
    {
        $this->authorizeWiki('edit', $page);
        $data = $this->validated($request);

        if ($request->input('action') === 'preview') {
            return $this->previewForm($page, $data, $renderer);
        }

        // Only a different space counts as a move: someone with an edit
        // grant on just this page can still save it where it is.
        $space = $request->filled('space') && $request->input('space') !== $page->space?->slug ? $this->targetSpace($request, $page) : null;
        $moved = $space !== null;

        if ($moved) {
            $page->space()->associate($space)->save();
        }

        if ($page->isUnchanged($data['title'], $data['body'])) {
            return redirect()->route('wiki.show', $page)->with('wiki.status', $moved ? __('wiki::wiki.messages.moved', ['space' => $space->name]) : __('wiki::wiki.messages.no_changes'));
        }

        try {
            $page->commit($data['title'], $data['body'], $data['summary'] ?? null, $request->user(), $request->integer('base'));
        } catch (EditConflict) {
            // The form comes back with the editor's text intact.
            throw ValidationException::withMessages([
                'body' => __('wiki::wiki.messages.conflict'),
            ]);
        }

        return redirect()->route('wiki.show', $page)->with('wiki.status', __('wiki::wiki.messages.saved'));
    }

    public function destroy(Page $page): RedirectResponse
    {
        $this->authorizeWiki('view', $page);
        abort_unless(app(Access::class)->canDelete(auth()->user(), $page), 403);
        $page->delete();

        return redirect()->route('wiki.index')->with('wiki.status', __('wiki::wiki.messages.deleted', ['title' => $page->title]));
    }

    /**
     * @return array{title: string, body: string, summary?: string|null, space?: string|null}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string'],
            'summary' => ['nullable', 'string', 'max:255'],
            'space' => ['nullable', 'string', 'max:255'],
        ]);

        $data['title'] = trim($data['title']);
        $data['body'] = str_replace("\r\n", "\n", $data['body'] ?? '');

        return $data;
    }

    /**
     * The space a page is created in or moved to: one the user may edit in.
     * Moving a page also needs edit rights where it is now, checked already.
     */
    private function targetSpace(Request $request, ?Page $page): Space
    {
        $slug = (string) $request->input('space', '');
        $space = $slug === '' ? ($page->space ?? Space::default()) : Space::query()->where('slug', $slug)->first();

        if ($space === null || ! app(Access::class)->can($request->user(), 'edit', $space)) {
            throw ValidationException::withMessages(['space' => __('wiki::wiki.messages.space_denied')]);
        }

        return $space;
    }

    /**
     * @param  array{title: string, body: string, summary?: string|null, space?: string|null}  $data
     */
    private function previewForm(?Page $page, array $data, Renderer $renderer): Response
    {
        return response()->view('wiki::edit', [
            'spaces' => app(Access::class)->editableSpaces(request()->user()),
            'space' => $data['space'] ?? $page?->space?->slug,
            'page' => $page,
            'title' => $data['title'],
            'body' => $data['body'],
            'summary' => $data['summary'] ?? null,
            'base' => request()->input('base'),
            'preview' => $renderer->render($data['body']),
        ]);
    }
}

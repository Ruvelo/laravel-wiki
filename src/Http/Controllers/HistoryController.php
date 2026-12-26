<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Ruvelo\Wiki\Http\Controllers\Concerns\ChecksAccess;
use Ruvelo\Wiki\Models\Page;
use Ruvelo\Wiki\Models\Revision;
use Ruvelo\Wiki\Support\Diff;
use Ruvelo\Wiki\Wiki;
use Symfony\Component\HttpFoundation\Response;

class HistoryController extends Controller
{
    use ChecksAccess;

    public function index(Page $page): Response
    {
        $this->authorizeWiki('view', $page);

        $revisions = $page->revisions()
            ->with('author')
            ->select(['id', 'page_id', 'title', 'summary', 'user_id', 'created_at'])
            ->paginate(config('wiki.per_page', 50));

        return response()->view('wiki::history', ['page' => $page, 'revisions' => $revisions]);
    }

    public function show(Page $page, Revision $revision): Response
    {
        $this->authorizeWiki('view', $page);
        $previous = $revision->previous();
        $diff = Diff::lines($previous->body ?? '', $revision->body);

        return response()->view('wiki::revision', [
            'page' => $page,
            'revision' => $revision,
            'previous' => $previous,
            'diff' => Diff::collapse($diff),
            'stats' => Diff::stats($diff),
            'isCurrent' => $revision->id === $page->currentRevisionId(),
            'canEditPage' => Wiki::can(auth()->user(), 'edit', $page),
        ]);
    }

    public function restore(Request $request, Page $page, Revision $revision): RedirectResponse
    {
        $this->authorizeWiki('edit', $page);
        $page->commit($revision->title, $revision->body, "Restored revision #{$revision->id}", $request->user());

        return redirect()->route('wiki.show', $page)->with('wiki.status', __('wiki::wiki.messages.restored', ['id' => $revision->id]));
    }

    public function recent(Request $request): Response
    {
        $revisions = Revision::query()
            ->whereIn('page_id', Page::query()->visibleTo($request->user())->select('id'))
            ->with(['page:id,title,slug', 'author'])
            ->select(['id', 'page_id', 'title', 'summary', 'user_id', 'created_at'])
            ->orderByDesc('id')
            ->paginate(config('wiki.per_page', 50));

        return response()->view('wiki::recent', ['revisions' => $revisions]);
    }
}

<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Ruvelo\Wiki\Access\Access;
use Ruvelo\Wiki\Models\Page;
use Ruvelo\Wiki\Models\Space;
use Symfony\Component\HttpFoundation\Response;

class SpaceController extends Controller
{
    public function index(Request $request, Access $access): Response
    {
        $user = $request->user();

        $spaces = Space::query()
            ->visibleTo($user)
            ->withCount(['pages' => fn ($pages) => $pages->visibleTo($user)])
            ->orderBy('name')
            ->get();

        return response()->view('wiki::spaces', [
            'spaces' => $spaces,
            'canCreateSpaces' => $access->isAdmin($user),
        ]);
    }

    /**
     * A space's pages. People with a grant on a page in a space they can't
     * otherwise open still see that page here.
     */
    public function show(Request $request, Space $space, Access $access): Response
    {
        $user = $request->user();

        $pages = Page::query()
            ->visibleTo($user)
            ->inSpace($space)
            ->orderBy('title')
            ->paginate(config('wiki.per_page', 50), ['id', 'title', 'slug', 'updated_at', 'visibility', 'space_id']);

        abort_if(! $access->can($user, 'view', $space) && $pages->isEmpty(), 404);

        return response()->view('wiki::space', [
            'space' => $space,
            'pages' => $pages,
            'canCreateHere' => $access->can($user, 'edit', $space),
            'canAdminSpace' => $access->can($user, 'admin', $space),
        ]);
    }

    /**
     * New spaces: wiki admins only (the `wiki-admin` gate).
     */
    public function store(Request $request, Access $access): RedirectResponse
    {
        abort_unless($access->isAdmin($request->user()), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'visibility' => ['required', Rule::in(Space::VISIBILITIES)],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $slug = Str::slug($data['name']);
        if ($slug === '' || Space::query()->where('slug', $slug)->exists()) {
            return back()->withErrors(['name' => $slug === '' ? __('wiki::wiki.messages.space_name_needs_letter') : __('wiki::wiki.messages.space_taken')])->withInput();
        }

        $space = Space::query()->create($data + ['slug' => $slug]);

        return redirect()->route('wiki.access.space', $space)->with('wiki.status', __('wiki::wiki.messages.space_created', ['name' => $space->name]));
    }
}

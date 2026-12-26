<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Ruvelo\Wiki\Http\Controllers\Concerns\ChecksAccess;
use Ruvelo\Wiki\Models\Grant;
use Ruvelo\Wiki\Models\Page;
use Ruvelo\Wiki\Models\Space;
use Ruvelo\Wiki\Support\Grants;
use Symfony\Component\HttpFoundation\Response;

/**
 * Who can see and change a space or a page. Needs `admin` on it.
 */
class AccessController extends Controller
{
    use ChecksAccess;

    public function space(Space $space): Response
    {
        $this->authorizeSpace($space);

        return response()->view('wiki::access', [
            'subject' => $space,
            'space' => $space,
            'page' => null,
            'grants' => $space->grants()->orderBy('grantee_type')->orderBy('grantee_id')->get(),
        ]);
    }

    public function updateSpace(Request $request, Space $space): RedirectResponse
    {
        $this->authorizeSpace($space);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'visibility' => ['sometimes', 'required', Rule::in(Space::VISIBILITIES)],
        ] + $this->grantRules());

        $space->fill(array_intersect_key($data, array_flip(['name', 'description', 'visibility'])))->save();
        $this->applyGrants($request, Grant::SPACE, $space->id);

        return redirect()->route('wiki.access.space', $space)->with('wiki.status', __('wiki::wiki.messages.access_saved'));
    }

    public function page(Page $page): Response
    {
        $this->authorizeWiki('admin', $page);

        return response()->view('wiki::access', [
            'subject' => $page,
            'space' => $page->space,
            'page' => $page,
            'grants' => Grant::query()->where('subject_type', Grant::PAGE)->where('subject_id', $page->id)
                ->orderBy('grantee_type')->orderBy('grantee_id')->get(),
        ]);
    }

    public function updatePage(Request $request, Page $page): RedirectResponse
    {
        $this->authorizeWiki('admin', $page);

        $data = $request->validate([
            // "inherit" (or empty): as the space. A page can only be stricter.
            'visibility' => ['sometimes', 'nullable', Rule::in(['inherit', ...Space::VISIBILITIES])],
        ] + $this->grantRules());

        if (array_key_exists('visibility', $data)) {
            $visibility = $data['visibility'];
            $page->visibility = in_array($visibility, [null, 'inherit', Space::PUBLIC], true) ? null : $visibility;
            $page->save();
        }

        $this->applyGrants($request, Grant::PAGE, $page->id);

        return redirect()->route('wiki.access.page', $page)->with('wiki.status', __('wiki::wiki.messages.access_saved'));
    }

    private function authorizeSpace(Space $space): void
    {
        $this->authorizeWiki('admin', $space);
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function grantRules(): array
    {
        return [
            'remove' => ['sometimes', 'array'],
            'remove.*' => ['integer'],
            'grantee_type' => ['nullable', Rule::in([Grant::USER, Grant::ROLE])],
            'grantee' => ['nullable', 'string', 'max:191'],
            'ability' => ['nullable', Rule::in(array_keys(Grant::LEVELS))],
        ];
    }

    private function applyGrants(Request $request, string $type, int $id): void
    {
        $remove = array_map(intval(...), (array) $request->input('remove', []));
        if ($remove !== []) {
            Grant::query()->where('subject_type', $type)->where('subject_id', $id)->whereIn('id', $remove)->delete();
        }

        $grantee = trim((string) $request->input('grantee', ''));
        if ($grantee === '') {
            return;
        }

        $granteeType = (string) $request->input('grantee_type', Grant::USER);
        $granteeId = $granteeType === Grant::ROLE ? $grantee : Grants::userId($grantee);

        if ($granteeId === null) {
            throw ValidationException::withMessages(['grantee' => __('wiki::wiki.messages.no_user', ['grantee' => $grantee])]);
        }

        Grants::give($type, $id, $granteeType, $granteeId, (string) $request->input('ability', Grant::VIEW));
    }
}

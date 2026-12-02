<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Ruvelo\Wiki\Mcp\Present;
use Ruvelo\Wiki\Models\Page;
use Ruvelo\Wiki\Models\Space;

#[IsReadOnly]
class ListPages extends Tool
{
    protected string $name = 'list_pages';

    protected string $title = 'List pages';

    protected string $description = 'List the wiki pages you can see alphabetically, a page of results at a time, optionally in one space. Returns titles, slugs, spaces and URLs; ask for the next page while has_more is true.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $schema->integer()->min(1)->default(1)->description('Which page of results, starting at 1.'),
            'per_page' => $schema->integer()->min(1)->max(100)->default(50)->description('Results per page, at most 100.'),
            'space' => $schema->string()->description('Only pages in this space (its slug).'),
        ];
    }

    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'space' => ['nullable', 'string', 'max:255'],
        ]);

        $pages = Page::query()
            ->visibleTo($request->user())
            ->with('space:id,slug')
            ->when($data['space'] ?? null, fn ($pages, string $space) => $pages->whereIn('space_id', Space::query()->where('slug', $space)->select('id')))
            ->orderBy('title')
            ->paginate($data['per_page'] ?? 50, ['id', 'space_id', 'title', 'slug', 'updated_at'], 'page', $data['page'] ?? 1);

        return Response::structured([
            'pages' => $pages->getCollection()->map(fn (Page $page): array => Present::summary($page))->all(),
            'page' => $pages->currentPage(),
            'per_page' => $pages->perPage(),
            'total' => $pages->total(),
            'has_more' => $pages->hasMorePages(),
        ]);
    }
}

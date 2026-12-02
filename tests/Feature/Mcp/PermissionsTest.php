<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Tests\Feature\Mcp;

use Illuminate\Testing\Fluent\AssertableJson;
use Ruvelo\Wiki\Mcp\Resources\WikiPage;
use Ruvelo\Wiki\Mcp\Tools\ListPages;
use Ruvelo\Wiki\Mcp\Tools\ReadPage;
use Ruvelo\Wiki\Mcp\Tools\RecentChanges;
use Ruvelo\Wiki\Mcp\Tools\SearchPages;
use Ruvelo\Wiki\Mcp\Tools\WritePage;
use Ruvelo\Wiki\Mcp\WikiServer;
use Ruvelo\Wiki\Models\Space;
use Ruvelo\Wiki\Wiki;

class PermissionsTest extends McpTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Space::query()->create(['name' => 'HR', 'slug' => 'hr', 'visibility' => Space::PRIVATE]);
        Wiki::create('Salaries', 'Ada earns a lot of money. See [[Budget]].', space: 'hr');
        Wiki::create('Budget', 'The money we have. Linked from [[Salaries]].');
    }

    public function test_read_tools_only_show_pages_the_user_may_view(): void
    {
        $bob = $this->user('Bob');

        WikiServer::actingAs($bob)->tool(SearchPages::class, ['query' => 'money'])
            ->assertStructuredContent(fn (AssertableJson $json) => $json->has('results', 1)->where('results.0.slug', 'budget')->etc());

        WikiServer::actingAs($bob)->tool(ListPages::class, [])
            ->assertStructuredContent(fn (AssertableJson $json) => $json->where('total', 1)->etc());

        WikiServer::actingAs($bob)->tool(ReadPage::class, ['page' => 'Salaries'])->assertHasErrors(['There is no page called']);

        // Budget links to Salaries, but the agent can't learn its title.
        WikiServer::actingAs($bob)->tool(ReadPage::class, ['page' => 'Budget'])
            ->assertStructuredContent(fn (AssertableJson $json) => $json
                ->where('links', [['slug' => 'salaries', 'title' => null, 'exists' => false]])
                ->where('backlinks', [])
                ->etc());

        WikiServer::actingAs($bob)->tool(RecentChanges::class, [])
            ->assertStructuredContent(fn (AssertableJson $json) => $json->has('changes', 1)->where('changes.0.slug', 'budget'));

        WikiServer::actingAs($bob)->resource(WikiPage::class, ['slug' => 'salaries'])->assertHasErrors(['There is no page with the slug']);
    }

    public function test_a_grant_opens_the_tools_too(): void
    {
        $ada = $this->user('Ada');
        Wiki::grant(Space::findByReference('hr'), 'view', user: $ada);

        WikiServer::actingAs($ada)->tool(ReadPage::class, ['page' => 'Salaries'])
            ->assertHasNoErrors()
            ->assertStructuredContent(fn (AssertableJson $json) => $json->where('space', 'hr')->etc());

        WikiServer::actingAs($ada)->tool(ListPages::class, ['space' => 'hr'])
            ->assertStructuredContent(fn (AssertableJson $json) => $json->where('total', 1)->where('pages.0.slug', 'salaries')->etc());
    }

    public function test_write_page_checks_the_page_and_the_space(): void
    {
        $this->app['config']->set('wiki.mcp.allow_writes', true);
        $bob = $this->user('Bob');
        $revision = Wiki::find('Salaries')->currentRevisionId();

        WikiServer::actingAs($bob)->tool(WritePage::class, ['title' => 'Salaries', 'body' => 'hacked', 'summary' => 'x', 'base_revision' => $revision])
            ->assertHasErrors(['You can’t write a page with that title']);
        $this->assertStringContainsString('Ada earns', Wiki::find('Salaries')->body);

        WikiServer::actingAs($bob)->tool(WritePage::class, ['title' => 'Payroll', 'body' => 'x', 'summary' => 'x', 'space' => 'hr'])
            ->assertHasErrors(['You can’t create pages in that space']);

        Wiki::grant(Space::findByReference('hr'), 'edit', user: $bob);
        WikiServer::actingAs($bob)->tool(WritePage::class, ['title' => 'Payroll', 'body' => 'x', 'summary' => 'x', 'space' => 'hr'])
            ->assertHasNoErrors();
        $this->assertSame('hr', Wiki::find('Payroll')->space->slug);
    }
}

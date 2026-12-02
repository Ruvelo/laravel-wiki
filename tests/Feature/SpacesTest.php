<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Ruvelo\Wiki\Access\Access;
use Ruvelo\Wiki\Models\Grant;
use Ruvelo\Wiki\Models\Page;
use Ruvelo\Wiki\Models\Space;
use Ruvelo\Wiki\Tests\Fixtures\User;
use Ruvelo\Wiki\Tests\TestCase;
use Ruvelo\Wiki\Wiki;

class SpacesTest extends TestCase
{
    private Space $hr;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hr = Space::query()->create(['name' => 'HR', 'slug' => 'hr', 'visibility' => Space::PRIVATE]);
    }

    private function withRoles(User $user, string ...$roles): User
    {
        $user->roles = array_values($roles);
        app(Access::class)->flush();

        return $user;
    }

    public function test_pages_go_to_the_default_public_space(): void
    {
        $page = Wiki::create('Ops', 'Runbooks.');

        $this->assertSame('general', $page->space->slug);
        $this->assertSame(Space::PUBLIC, $page->space->visibility);
        $this->get('/wiki/ops')->assertOk()->assertSee('Runbooks.');
        $this->assertTrue(Wiki::can(null, 'view', $page));
    }

    public function test_the_upgrade_migration_puts_existing_pages_in_a_public_default_space(): void
    {
        $migration = require __DIR__.'/../../database/migrations/2026_12_03_000000_add_wiki_spaces_and_permissions.php';
        $migration->down();

        DB::table('wiki_pages')->insert(['title' => 'Old page', 'slug' => 'old-page', 'body' => 'From 1.2', 'created_at' => now(), 'updated_at' => now()]);

        $migration->up();

        $page = Page::query()->where('slug', 'old-page')->firstOrFail();
        $this->assertSame('general', $page->space->slug);
        $this->assertNull($page->visibility);
        $this->get('/wiki/old-page')->assertOk()->assertSee('From 1.2');
    }

    public function test_a_private_page_looks_missing_to_people_without_access(): void
    {
        Wiki::create('Salaries', 'Ada earns a lot.', space: 'hr');

        $this->get('/wiki/salaries')->assertNotFound()->assertDontSee('Ada earns');
        $this->actingAs($this->user('Bob'))->get('/wiki/salaries')->assertNotFound()
            ->assertDontSee('Ada earns')
            // It can't be created again either, so no create button.
            ->assertDontSee('Create “');
    }

    public function test_user_and_role_grants_open_a_private_space(): void
    {
        $page = Wiki::create('Salaries', 'Ada earns a lot.', space: 'hr');
        $ada = $this->user('Ada');
        $bob = $this->withRoles($this->user('Bob'), 'hr-team');
        $eve = $this->user('Eve');

        Wiki::grant($this->hr, 'view', user: $ada);
        Wiki::grant($this->hr, 'edit', role: 'hr-team');

        $this->actingAs($ada)->get('/wiki/salaries')->assertOk()->assertSee('Ada earns');
        $this->assertFalse(Wiki::can($ada, 'edit', $page));
        $this->actingAs($ada)->get('/wiki/salaries/edit')->assertForbidden();

        $this->actingAs($bob)->get('/wiki/salaries/edit')->assertOk();
        $this->actingAs($bob)->put('/wiki/salaries', ['title' => 'Salaries', 'body' => 'Updated.', 'base' => $page->currentRevisionId()])->assertRedirect('/wiki/salaries');
        $this->assertSame('Updated.', $page->fresh()->body);

        $this->actingAs($eve)->get('/wiki/salaries/edit')->assertNotFound();
        $this->actingAs($eve)->put('/wiki/salaries', ['title' => 'x', 'body' => 'y'])->assertNotFound();
        $this->actingAs($eve)->delete('/wiki/salaries')->assertNotFound();
    }

    public function test_members_spaces_need_a_signed_in_user(): void
    {
        Space::query()->create(['name' => 'Staff', 'slug' => 'staff', 'visibility' => Space::MEMBERS]);
        Wiki::create('Lunch menu', 'Pasta.', space: 'staff');

        $this->get('/wiki/lunch-menu')->assertNotFound();
        $this->actingAs($this->user())->get('/wiki/lunch-menu')->assertOk()->assertSee('Pasta.');
    }

    public function test_a_page_can_be_stricter_than_its_space_but_not_looser(): void
    {
        $page = Wiki::create('Board minutes', 'Secret plans.');
        $page->update(['visibility' => Space::PRIVATE]);
        $ada = $this->user('Ada');

        $this->get('/wiki/board-minutes')->assertNotFound();
        $this->actingAs($ada)->get('/wiki/board-minutes')->assertNotFound();

        Wiki::grant($page, 'view', user: $ada);
        $this->actingAs($ada)->get('/wiki/board-minutes')->assertOk();

        // "public" on a page in a private space changes nothing.
        $hidden = Wiki::create('Payroll', 'Numbers.', space: 'hr');
        $hidden->update(['visibility' => Space::PUBLIC]);
        $this->assertFalse(Wiki::can(null, 'view', $hidden));
    }

    public function test_the_wiki_admin_gate_sees_everything(): void
    {
        Wiki::create('Salaries', 'Ada earns a lot.', space: 'hr');
        Gate::define('wiki-admin', fn ($user) => $user->name === 'Root');

        $root = $this->user('Root');
        $this->actingAs($root)->get('/wiki/salaries')->assertOk();
        $this->actingAs($root)->get('/wiki/salaries/edit')->assertOk();
    }

    public function test_lists_search_recent_changes_and_history_hide_private_pages(): void
    {
        Wiki::create('Salaries', 'Ada earns a lot of money.', space: 'hr');
        Wiki::create('Money tips', 'Spend less money.');

        foreach (['/wiki/_/pages', '/wiki/_/recent', '/wiki/_/search?q=money', '/wiki/_/spaces', '/wiki/money-tips'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('Salaries')->assertDontSee('Ada earns');
        }

        // The exact-title shortcut doesn't jump to it, nor reveal it.
        $this->get('/wiki/_/search?q=Salaries')->assertOk()->assertSee('Nothing matches');

        $this->get('/wiki/salaries/history')->assertNotFound();
        $revision = Page::query()->where('slug', 'salaries')->firstOrFail()->revisions()->first();
        $this->get("/wiki/salaries/history/{$revision->id}")->assertNotFound();
        $this->get('/wiki/_/spaces/hr')->assertNotFound();
    }

    public function test_backlinks_and_links_never_leak_a_private_page(): void
    {
        Wiki::create('Salaries', 'See [[Hiring plan]].', space: 'hr');
        Wiki::create('Hiring plan', 'Public plan. Also see [[Salaries|the pay page]].');

        $html = $this->get('/wiki/hiring-plan')->assertOk()->getContent();

        // Not in "What links here", even though it links here.
        $this->assertStringNotContainsString('<aside class="wiki-backlinks"', $html);
        // The link renders like a link to a missing page, and doesn't offer
        // to create it (to an editor either).
        $this->assertStringContainsString('class="wiki-link wiki-link--new"', $html);

        $editor = $this->actingAs($this->user())->get('/wiki/hiring-plan')->getContent();
        $this->assertStringNotContainsString('_/new?title=Salaries', $editor);
        $this->assertStringContainsString('href="'.route('wiki.show', 'salaries').'"', $editor);
    }

    public function test_the_automatic_menu_and_space_switcher_hide_private_pages_and_spaces(): void
    {
        Wiki::create('Salaries', 'x', space: 'hr');
        Space::query()->create(['name' => 'Engineering', 'slug' => 'engineering']);
        Wiki::create('Ops', 'x');

        $this->get('/wiki/ops')->assertOk()->assertDontSee('Salaries')->assertDontSee('>HR<', false)->assertSee('Engineering');

        $ada = $this->user('Ada');
        Wiki::grant($this->hr, 'view', user: $ada);
        $this->actingAs($ada)->get('/wiki/ops')->assertSee('Salaries')->assertSee('HR');
    }

    public function test_creating_pages_needs_edit_rights_on_the_space(): void
    {
        $ada = $this->user('Ada');

        $this->actingAs($ada)->post('/wiki/_/new', ['title' => 'Payroll', 'body' => 'x', 'space' => 'hr'])
            ->assertSessionHasErrors('space');
        $this->assertNull(Wiki::find('Payroll'));

        Wiki::grant($this->hr, 'edit', user: $ada);
        $this->actingAs($ada)->post('/wiki/_/new', ['title' => 'Payroll', 'body' => 'x', 'space' => 'hr'])
            ->assertRedirect('/wiki/payroll');
        $this->assertSame('hr', Wiki::find('Payroll')->space->slug);

        $this->actingAs($ada)->get('/wiki/_/new')->assertOk()->assertSee('<option value="hr"', false);
    }

    public function test_an_edit_grant_alone_lets_you_edit_even_when_the_wiki_edit_gate_says_no(): void
    {
        Gate::define('wiki-edit', fn () => false);
        $page = Wiki::create('Payroll', 'x', space: 'hr');
        $ada = $this->user('Ada');
        Wiki::grant($page, 'edit', user: $ada);

        $this->actingAs($ada)->put('/wiki/payroll', ['title' => 'Payroll', 'body' => 'y', 'space' => 'hr', 'base' => $page->currentRevisionId()])->assertRedirect('/wiki/payroll');
        $this->assertSame('y', $page->fresh()->body);

        // ...but not elsewhere.
        Wiki::create('Ops', 'x');
        $this->actingAs($ada)->get('/wiki/ops/edit')->assertForbidden();
    }

    public function test_moving_a_page_needs_edit_rights_on_the_target_space(): void
    {
        $page = Wiki::create('Ops', 'x');
        $ada = $this->user('Ada');

        $this->actingAs($ada)->put('/wiki/ops', ['title' => 'Ops', 'body' => 'x', 'space' => 'hr'])->assertSessionHasErrors('space');
        $this->assertSame('general', $page->fresh()->space->slug);

        Wiki::grant($this->hr, 'edit', user: $ada);
        $this->actingAs($ada)->put('/wiki/ops', ['title' => 'Ops', 'body' => 'x', 'space' => 'hr'])->assertRedirect('/wiki/ops');
        $this->assertSame('hr', $page->fresh()->space->slug);
    }

    public function test_space_and_page_admins_manage_access_in_the_ui(): void
    {
        $page = Wiki::create('Salaries', 'x', space: 'hr');
        $ada = $this->user('Ada');
        $bob = $this->user('Bob');

        $this->actingAs($ada)->get('/wiki/_/spaces/hr/access')->assertNotFound();

        Wiki::grant($this->hr, 'admin', user: $ada);
        $this->actingAs($ada)->get('/wiki/_/spaces/hr/access')->assertOk()->assertSee('Ada (#'.$ada->id.')');

        $this->actingAs($ada)->put('/wiki/_/spaces/hr/access', [
            'visibility' => 'members',
            'grantee_type' => 'user',
            'grantee' => 'bob@example.com',
            'ability' => 'edit',
        ])->assertRedirect('/wiki/_/spaces/hr/access');

        $this->assertSame('members', $this->hr->fresh()->visibility);
        $this->assertTrue(Wiki::can($bob, 'edit', $page));

        $grant = Grant::query()->where('grantee_id', (string) $bob->id)->firstOrFail();
        $this->actingAs($ada)->put('/wiki/_/spaces/hr/access', ['remove' => [$grant->id]]);
        $this->assertFalse(Grant::query()->whereKey($grant->id)->exists());

        // Page access: stricter visibility and a role grant.
        $this->actingAs($ada)->get('/wiki/salaries')->assertSee('Access');
        $this->actingAs($ada)->put('/wiki/salaries/access', ['visibility' => 'private', 'grantee_type' => 'role', 'grantee' => 'finance', 'ability' => 'view'])
            ->assertRedirect('/wiki/salaries/access');
        $this->assertSame('private', $page->fresh()->visibility);
        $this->assertTrue(Wiki::can($this->withRoles($bob, 'finance'), 'view', $page->fresh()));

        // Bob isn't an admin of either.
        $this->actingAs($bob)->get('/wiki/salaries/access')->assertForbidden();
        $this->actingAs($bob)->put('/wiki/salaries/access', ['visibility' => 'inherit'])->assertForbidden();
    }

    public function test_only_wiki_admins_create_spaces_in_the_ui(): void
    {
        $this->actingAs($this->user('Ada'))->post('/wiki/_/spaces', ['name' => 'Legal', 'visibility' => 'private'])->assertForbidden();

        Gate::define('wiki-admin', fn ($user) => $user->name === 'Root');
        $this->actingAs($this->user('Root'))->post('/wiki/_/spaces', ['name' => 'Legal', 'visibility' => 'private'])
            ->assertRedirect('/wiki/_/spaces/legal/access');
        $this->assertSame(Space::PRIVATE, Space::query()->where('slug', 'legal')->value('visibility'));
    }

    public function test_the_wiki_gates_are_defined_for_apps_to_use(): void
    {
        $page = Wiki::create('Salaries', 'x', space: 'hr');
        $ada = $this->user('Ada');

        $this->assertFalse($ada->can('wiki.view', $page));
        Wiki::grant($page, 'edit', user: $ada);
        app(Access::class)->flush();
        $this->assertTrue($ada->can('wiki.view', $page));
        $this->assertTrue($ada->can('wiki.edit', $page));
        $this->assertFalse($ada->can('wiki.admin', $page));
        $this->assertTrue(Gate::forUser(null)->denies('wiki.view', $page));
    }

    public function test_the_page_query_scope_paginates_only_visible_pages(): void
    {
        Wiki::create('Salaries', 'x', space: 'hr');
        Wiki::create('Ops', 'x');

        $this->assertSame(['ops'], Page::query()->visibleTo(null)->pluck('slug')->all());
        $this->assertSame(2, Page::query()->count());
        $this->assertNull(Wiki::findFor('Salaries', null));
    }

    public function test_deleting_a_page_removes_its_grants(): void
    {
        $page = Wiki::create('Salaries', 'x', space: 'hr');
        Wiki::grant($page, 'view', role: 'finance');

        $page->delete();

        $this->assertSame(0, Grant::query()->count());
    }
}

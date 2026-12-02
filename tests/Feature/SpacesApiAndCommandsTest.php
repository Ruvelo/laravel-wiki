<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Tests\Feature;

use Illuminate\Support\Facades\File;
use Ruvelo\Wiki\Models\Grant;
use Ruvelo\Wiki\Models\Space;
use Ruvelo\Wiki\Tests\TestCase;
use Ruvelo\Wiki\Wiki;

class SpacesApiAndCommandsTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('wiki.api.enabled', true);
        $app['config']->set('wiki.api.middleware', ['api']);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Space::query()->create(['name' => 'HR', 'slug' => 'hr', 'visibility' => Space::PRIVATE]);
        Wiki::create('Salaries', 'Ada earns a lot. See [[Ops]].', space: 'hr');
        Wiki::create('Ops', 'Runbooks.');
    }

    public function test_the_api_hides_private_pages_and_their_revisions(): void
    {
        $this->getJson('/api/wiki/pages')->assertOk()->assertJsonPath('data.*.slug', ['ops'])->assertJsonPath('data.0.space', 'general');
        $this->getJson('/api/wiki/pages?q=earns')->assertJsonCount(0, 'data');
        $this->getJson('/api/wiki/pages/salaries')->assertNotFound();
        $this->getJson('/api/wiki/pages/salaries/revisions')->assertNotFound();
        $this->getJson('/api/wiki/pages/ops')->assertOk()->assertJsonPath('data.backlinks', []);

        $ada = $this->user('Ada');
        Wiki::grant(Space::findByReference('hr'), 'view', user: $ada);

        $this->actingAs($ada)->getJson('/api/wiki/pages?space=hr')->assertJsonPath('data.*.slug', ['salaries']);
        $this->actingAs($ada)->getJson('/api/wiki/pages/ops')->assertJsonPath('data.backlinks', ['salaries']);
        $this->actingAs($ada)->patchJson('/api/wiki/pages/salaries', ['body' => 'x'])->assertForbidden();
        $this->actingAs($ada)->postJson('/api/wiki/pages', ['title' => 'Payroll', 'space' => 'hr'])->assertUnprocessable();
        $this->actingAs($ada)->postJson('/api/wiki/pages', ['title' => 'Payroll'])->assertCreated()->assertJsonPath('data.space', 'general');
    }

    public function test_space_command_creates_lists_updates_and_deletes(): void
    {
        $this->artisan('wiki:space', ['action' => 'create', 'space' => 'Legal', '--visibility' => 'members'])->assertSuccessful();
        $this->assertSame('members', Space::findByReference('legal')->visibility);

        $this->artisan('wiki:space', ['action' => 'update', 'space' => 'legal', '--visibility' => 'private'])->assertSuccessful();
        $this->assertSame('private', Space::findByReference('legal')->visibility);

        $this->artisan('wiki:space')->expectsOutputToContain('general (default)')->assertSuccessful();
        $this->artisan('wiki:space', ['action' => 'create', 'space' => 'Oops', '--visibility' => 'secret'])->assertFailed();
        $this->artisan('wiki:space', ['action' => 'delete', 'space' => 'hr'])->assertFailed();
        $this->artisan('wiki:space', ['action' => 'delete', 'space' => 'general'])->assertFailed();
        $this->artisan('wiki:space', ['action' => 'delete', 'space' => 'legal'])->assertSuccessful();
        $this->assertNull(Space::findByReference('legal'));
    }

    public function test_grant_command_gives_and_revokes(): void
    {
        $ada = $this->user('Ada');

        $this->artisan('wiki:grant', ['target' => 'hr', 'ability' => 'edit', '--user' => ['ada@example.com'], '--role' => ['hr-team']])->assertSuccessful();
        $this->assertTrue(Wiki::can($ada, 'edit', Wiki::find('Salaries')));
        $this->assertSame(2, Grant::query()->count());

        $this->artisan('wiki:grant', ['target' => 'page:Salaries', 'ability' => 'admin', '--user' => [(string) $ada->id]])->assertSuccessful();
        $this->assertTrue(Wiki::can($ada, 'admin', Wiki::find('Salaries')));

        $this->artisan('wiki:grant', ['target' => 'hr', '--revoke' => true, '--role' => ['hr-team']])->assertSuccessful();
        $this->assertSame(2, Grant::query()->count());

        $this->artisan('wiki:grant', ['target' => 'hr', 'ability' => 'own', '--role' => ['x']])->assertFailed();
        $this->artisan('wiki:grant', ['target' => 'nowhere', 'ability' => 'view', '--role' => ['x']])->assertFailed();
        $this->artisan('wiki:grant', ['target' => 'hr', 'ability' => 'view', '--user' => ['nobody@example.com']])->assertFailed();
    }

    public function test_move_command_moves_pages_and_sets_visibility(): void
    {
        $this->artisan('wiki:move', ['space' => 'hr', 'page' => ['Ops'], '--visibility' => 'private'])->assertSuccessful();

        $ops = Wiki::find('Ops');
        $this->assertSame('hr', $ops->space->slug);
        $this->assertSame('private', $ops->visibility);
        $this->artisan('wiki:move', ['space' => 'nowhere', 'page' => ['Ops']])->assertFailed();
    }

    public function test_export_can_be_limited_to_what_a_user_may_see(): void
    {
        $dir = sys_get_temp_dir().'/wiki-export-'.uniqid();
        $this->user('Ada');

        try {
            $this->artisan('wiki:export', ['path' => $dir, '--as' => 'ada@example.com'])->assertSuccessful();
            $this->assertFileExists("{$dir}/ops.md");
            $this->assertFileDoesNotExist("{$dir}/salaries.md");
            $this->assertStringContainsString('space: general', (string) file_get_contents("{$dir}/ops.md"));

            $this->artisan('wiki:export', ['path' => $dir, '--space' => 'hr'])->assertSuccessful();
            $this->assertFileExists("{$dir}/salaries.md");

            // The space survives a round trip through import.
            Wiki::find('Salaries')->delete();
            $this->artisan('wiki:import', ['path' => $dir])->assertSuccessful();
            $this->assertSame('hr', Wiki::find('Salaries')->space->slug);
        } finally {
            File::deleteDirectory($dir);
        }
    }
}

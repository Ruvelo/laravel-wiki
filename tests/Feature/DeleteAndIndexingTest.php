<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Tests\Feature;

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Ruvelo\Wiki\Ai\IndexPageEmbeddings;
use Ruvelo\Wiki\Tests\TestCase;
use Ruvelo\Wiki\Wiki;

class DeleteAndIndexingTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('wiki.api.enabled', true);
        $app['config']->set('wiki.api.middleware', ['api']);
    }

    public function test_editors_delete_pages_by_default(): void
    {
        Wiki::create('Ops');
        $ada = $this->user();

        $this->assertTrue(Wiki::canDelete($ada, Wiki::find('Ops')));
        $this->actingAs($ada)->get('/wiki/ops/edit')->assertOk()->assertSee('Delete page');
        $this->actingAs($ada)->delete('/wiki/ops')->assertRedirect('/wiki/_/pages');
        $this->assertNull(Wiki::find('Ops'));
    }

    public function test_deleting_can_require_an_admin(): void
    {
        config(['wiki.delete_requires_admin' => true]);
        Gate::define('wiki-admin', fn ($user) => $user->name === 'Root');
        Wiki::create('Ops');
        Wiki::create('Billing');
        $ada = $this->user();

        $this->actingAs($ada)->get('/wiki/ops/edit')->assertOk()->assertDontSee('Delete page');
        $this->actingAs($ada)->delete('/wiki/ops')->assertForbidden();
        $this->actingAs($ada)->deleteJson('/api/wiki/pages/ops')->assertForbidden();
        $this->assertNotNull(Wiki::find('Ops'));

        // Editing still works.
        $this->actingAs($ada)->from('/wiki/ops/edit')->put('/wiki/ops', ['title' => 'Ops', 'body' => 'Updated', 'base' => Wiki::find('Ops')?->currentRevisionId()])->assertRedirect('/wiki/ops');

        $root = $this->user('Root');
        $this->actingAs($root)->delete('/wiki/ops')->assertRedirect('/wiki/_/pages');
        $this->assertNull(Wiki::find('Ops'));

        // An admin grant on the page is enough too.
        Wiki::grant(Wiki::find('Billing'), 'admin', $ada);
        $this->actingAs($ada)->deleteJson('/api/wiki/pages/billing')->assertNoContent();
    }

    public function test_saving_through_the_web_reindexes_after_the_response(): void
    {
        $this->embeddings();
        Bus::fake();
        // As when serving a request rather than running a command.
        (new \ReflectionProperty($this->app, 'isRunningInConsole'))->setValue($this->app, false);

        Wiki::write('Shipping', 'Parcels ship on Tuesdays.');

        Bus::assertDispatchedAfterResponse(IndexPageEmbeddings::class);
        Http::assertNothingSent();
    }

    public function test_reindexing_can_go_to_the_queue(): void
    {
        $this->embeddings(['embeddings.queue' => 'embeddings']);
        Bus::fake();

        Wiki::write('Shipping', 'Parcels ship on Tuesdays.');

        Bus::assertDispatched(IndexPageEmbeddings::class, fn (IndexPageEmbeddings $job): bool => $job->queue === 'embeddings' && $job->pageId === Wiki::find('Shipping')?->id);
        Http::assertNothingSent();
    }

    public function test_in_the_console_reindexing_runs_straight_away(): void
    {
        $this->embeddings();
        Bus::fake();

        Wiki::write('Shipping', 'Parcels ship on Tuesdays.');

        Bus::assertNotDispatched(IndexPageEmbeddings::class);
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'embed.example.test'));
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function embeddings(array $config = []): void
    {
        config(['wiki.ai.api_key' => 'test-key', 'wiki.ai.embeddings.enabled' => true, 'wiki.ai.embeddings.model' => 'm', 'wiki.ai.embeddings.base_url' => 'https://embed.example.test/v1']
            + collect($config)->mapWithKeys(fn ($v, $k) => ["wiki.ai.{$k}" => $v])->all());

        Http::fake(['embed.example.test/*' => Http::response(['data' => [['index' => 0, 'embedding' => [1.0, 0.0]]]])]);
    }
}

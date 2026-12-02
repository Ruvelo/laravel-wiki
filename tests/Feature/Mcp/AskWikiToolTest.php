<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Tests\Feature\Mcp;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\Fluent\AssertableJson;
use Ruvelo\Wiki\Mcp\Tools\AskWiki;
use Ruvelo\Wiki\Mcp\WikiServer;
use Ruvelo\Wiki\Models\Space;
use Ruvelo\Wiki\Wiki;

class AskWikiToolTest extends McpTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Space::query()->create(['name' => 'HR', 'slug' => 'hr', 'visibility' => Space::PRIVATE]);
        Wiki::create('Refund policy', 'Customers get a refund within 30 days.');
        Wiki::create('Refund approvals', 'SECRET-HR: refunds over 500 euros need the CFO.', space: 'hr');
    }

    public function test_the_tool_is_only_offered_with_an_api_key(): void
    {
        WikiServer::tools()->assertNotRegistered(AskWiki::class);

        config(['wiki.ai.api_key' => 'test-key']);
        WikiServer::tools()->assertRegistered(AskWiki::class);
    }

    public function test_it_answers_from_pages_the_user_may_view_only(): void
    {
        config(['wiki.ai.api_key' => 'test-key']);
        Http::fake(['api.anthropic.com/*' => fn () => Http::response([
            'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
            'content' => [['type' => 'text', 'text' => 'Within 30 days [1].']],
            'stop_reason' => 'end_turn', 'stop_sequence' => null, 'usage' => ['input_tokens' => 1, 'output_tokens' => 1],
        ])]);

        WikiServer::actingAs($this->user('Bob'))->tool(AskWiki::class, ['question' => 'Who approves refunds?'])
            ->assertHasNoErrors()
            ->assertStructuredContent(fn (AssertableJson $json) => $json
                ->where('answer', 'Within 30 days [1].')
                ->where('citations.0.slug', 'refund-policy')
                ->where('sources', fn ($sources) => collect($sources)->pluck('slug')->all() === ['refund-policy'])
                ->etc());

        Http::assertSent(fn (Request $request): bool => ! str_contains((string) json_encode($request->data()), 'SECRET-HR'));
    }

    public function test_guests_cannot_ask_by_default(): void
    {
        config(['wiki.ai.api_key' => 'test-key']);
        Http::fake();

        WikiServer::tool(AskWiki::class, ['question' => 'refunds?'])->assertHasErrors(['needs a signed-in user']);
        Http::assertNothingSent();
    }
}

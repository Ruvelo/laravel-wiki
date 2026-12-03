<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Tests\Feature;

use Anthropic\Client;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Ruvelo\Wiki\Ai\AiException;
use Ruvelo\Wiki\Ai\AskWiki;
use Ruvelo\Wiki\Ai\Clients\AnthropicClient;
use Ruvelo\Wiki\Ai\Contracts\LanguageModel;
use Ruvelo\Wiki\Models\Chunk;
use Ruvelo\Wiki\Models\Space;
use Ruvelo\Wiki\Tests\TestCase;
use Ruvelo\Wiki\Wiki;

class AskWikiTest extends TestCase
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

        // Never reach a real API from the tests.
        Http::preventStrayRequests();

        Space::query()->create(['name' => 'HR', 'slug' => 'hr', 'visibility' => Space::PRIVATE]);
        Wiki::create('Refund policy', "# Refunds\n\nCustomers get a refund within 30 days of purchase.\n\n## Exceptions\n\nGift cards are never refunded.");
        Wiki::create('Shipping', 'Parcels ship on Mondays. Refunds for lost parcels go through the carrier.');
        Wiki::create('Refund approvals', 'SECRET-HR: refunds over 500 euros need the CFO, codename BLUEBIRD.', space: 'hr');
    }

    private function enable(array $config = []): void
    {
        config(['wiki.ai.api_key' => 'test-key'] + collect($config)->mapWithKeys(fn ($v, $k) => ["wiki.ai.{$k}" => $v])->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function claudeReply(string $text, string $stopReason = 'end_turn'): array
    {
        return [
            'id' => 'msg_test',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-opus-5-5',
            'content' => [['type' => 'text', 'text' => $text]],
            'stop_reason' => $stopReason,
            'stop_sequence' => null,
            'usage' => ['input_tokens' => 100, 'output_tokens' => 20],
        ];
    }

    private function promptOf(Request $request): string
    {
        return json_encode($request->data(), JSON_UNESCAPED_UNICODE) ?: '';
    }

    public function test_it_is_disabled_without_an_api_key(): void
    {
        Http::fake();
        $user = $this->user();

        $this->assertFalse(Wiki::aiEnabled());

        try {
            Wiki::ask('How do refunds work?', $user);
            $this->fail('Asking without a key should fail.');
        } catch (AiException $e) {
            $this->assertStringContainsString('WIKI_AI_KEY', $e->getMessage());
        }

        $this->actingAs($user)->get('/wiki/_/ask')->assertOk()->assertSee('isn’t set up', false);
        $this->actingAs($user)->post('/wiki/_/ask', ['question' => 'Refunds?'])->assertStatus(503);
        $this->actingAs($user)->postJson('/api/wiki/ask', ['question' => 'Refunds?'])->assertStatus(503);
        $this->actingAs($user)->get('/wiki/refund-policy')->assertDontSee(route('wiki.ask'));

        config(['wiki.ai.api_key' => 'test-key', 'wiki.ai.enabled' => false]);
        $this->assertFalse(Wiki::aiEnabled());

        Http::assertNothingSent();
    }

    public function test_anthropic_answers_with_citations_through_the_official_sdk(): void
    {
        $this->assertTrue(AnthropicClient::sdkInstalled(), 'The dev dependencies include anthropic-ai/sdk.');
        $this->enable();
        Http::fake(['api.anthropic.com/*' => Http::response($this->claudeReply('You have 30 days [1], except gift cards [1]. Lost parcels: ask the carrier [2].'))]);

        $answer = Wiki::ask('How many days do customers have for a refund?', $this->user());

        $this->assertSame('You have 30 days [1], except gift cards [1]. Lost parcels: ask the carrier [2].', $answer->text);
        $this->assertTrue($answer->answered);
        $this->assertSame(['refund-policy', 'shipping'], array_column($answer->citations, 'slug'));
        $this->assertSame(route('wiki.show', 'refund-policy'), $answer->citations[0]['url']);
        $this->assertSame(1, $answer->citations[0]['n']);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $body = $request->data();

            return $request->url() === 'https://api.anthropic.com/v1/messages'
                && $request->hasHeader('Authorization', 'Bearer test-key')
                && $request->hasHeader('anthropic-version', '2026-10-21')
                && str_contains($request->header('anthropic-beta')[0] ?? '', 'server-side-fallback-2026-07-01')
                && str_contains($request->header('User-Agent')[0] ?? '', 'anthropic/PHP')
                && $body['model'] === 'claude-opus-5-5'
                && $body['fallbacks'] === 'default'
                && $body['output_config'] === ['effort' => 'medium']
                && $body['system'] === AskWiki::SYSTEM_PROMPT
                && str_contains($body['messages'][0]['content'], '<source n="1" title="Refund policy">')
                && str_contains($body['messages'][0]['content'], 'within 30 days')
                && str_contains($body['messages'][0]['content'], 'Question: How many days do customers have for a refund?');
        });
    }

    public function test_private_pages_never_reach_the_prompt(): void
    {
        $this->enable();
        Http::fakeSequence('api.anthropic.com/*')
            ->push($this->claudeReply('Refunds take 30 days [1].'))
            ->push($this->claudeReply('The CFO approves them [1].'));

        $bob = $this->user('Bob');
        $answer = Wiki::ask('Who must approve refunds over 500 euros? Is it BLUEBIRD?', $bob);

        $this->assertNotContains('refund-approvals', array_column($answer->sources, 'slug'));
        Http::assertSent(fn (Request $request): bool => ! str_contains($this->promptOf($request), 'SECRET-HR')
            && ! str_contains($this->promptOf($request), 'Refund approvals'));

        // Someone with access gets it in the prompt.
        $ada = $this->user('Ada');
        Wiki::grant(Space::findByReference('hr'), 'view', user: $ada);

        $answer = Wiki::ask('Who must approve refunds over 500 euros?', $ada);

        $this->assertSame(['refund-approvals'], array_column($answer->citations, 'slug'));
        Http::assertSent(fn (Request $request): bool => str_contains($this->promptOf($request), 'SECRET-HR'));
    }

    public function test_guests_see_only_public_pages_when_guests_may_ask(): void
    {
        $this->enable(['allow_guests' => true]);
        Space::query()->create(['name' => 'Staff', 'slug' => 'staff', 'visibility' => Space::MEMBERS]);
        Wiki::create('Refund tricks', 'MEMBERS-ONLY refund tricks.', space: 'staff');
        Http::fake(['api.anthropic.com/*' => Http::response($this->claudeReply('30 days [1].'))]);

        $this->post('/wiki/_/ask', ['question' => 'refund tricks?'])->assertOk()->assertSee('30 days');

        Http::assertSent(fn (Request $request): bool => ! str_contains($this->promptOf($request), 'MEMBERS-ONLY'));
    }

    public function test_nothing_is_sent_when_no_visible_page_matches(): void
    {
        $this->enable();
        Http::fake();

        $answer = Wiki::ask('What is BLUEBIRD?', $this->user());

        $this->assertFalse($answer->answered);
        $this->assertSame([], $answer->citations);
        Http::assertNothingSent();
    }

    public function test_the_plain_http_client_sends_the_same_request(): void
    {
        $this->enable();
        Http::fake(['api.anthropic.com/*' => Http::response($this->claudeReply('30 days [1].'))]);
        app()->instance(LanguageModel::class, new AnthropicClient('test-key', effort: 'low', fallbacks: false, useSdk: false));

        $answer = Wiki::ask('refund days', $this->user());

        $this->assertSame(['refund-policy'], array_column($answer->citations, 'slug'));
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.anthropic.com/v1/messages'
            && $request->method() === 'POST'
            && $request->header('x-api-key') === ['test-key']
            && $request->header('anthropic-version') === ['2026-10-21']
            && $request->header('Content-Type') === ['application/json']
            && ! $request->hasHeader('Authorization')
            && ! $request->hasHeader('anthropic-beta')
            && $request['model'] === 'claude-opus-5-5'
            && $request['output_config'] === ['effort' => 'low']
            && ! isset($request['fallbacks']));
    }

    public function test_the_plain_http_client_authenticates_with_x_api_key(): void
    {
        $this->enable();
        Http::fake(['api.anthropic.com/*' => Http::response($this->claudeReply('30 days [1].'))]);
        app()->instance(LanguageModel::class, new AnthropicClient('sk-ant-test', useSdk: false));

        Wiki::ask('refund days', $this->user());

        Http::assertSent(function (Request $request): bool {
            $headers = array_change_key_case(array_map(fn (array $values): string => implode(',', $values), $request->headers()));

            return $request->url() === 'https://api.anthropic.com/v1/messages'
                && $request->method() === 'POST'
                && ($headers['x-api-key'] ?? null) === 'sk-ant-test'
                && ($headers['anthropic-version'] ?? null) === AnthropicClient::API_VERSION
                && ($headers['content-type'] ?? null) === 'application/json'
                && ($headers['anthropic-beta'] ?? null) === 'server-side-fallback-2026-07-01'
                && ! isset($headers['authorization']);
        });
        $this->assertSame('2026-10-21', Client::ANTHROPIC_API_VERSION, 'The plain HTTP path sends the version the SDK sends.');
    }

    public function test_it_falls_back_to_plain_http_when_the_sdk_cannot_start(): void
    {
        $this->enable();
        Http::fake(['api.anthropic.com/*' => Http::response($this->claudeReply('30 days [1].'))]);
        $usable = new \ReflectionProperty(AnthropicClient::class, 'sdkUsable');
        $usable->setValue(null, false); // as with guzzlehttp/psr7 1.x, which has no PSR-17 factories

        try {
            Wiki::ask('refund days', $this->user());
        } finally {
            $usable->setValue(null, null);
        }

        Http::assertSent(fn (Request $request): bool => $request->header('x-api-key') === ['test-key']
            && ! $request->hasHeader('X-Stainless-Lang'));
    }

    public function test_oauth_tokens_are_an_explicit_opt_in(): void
    {
        $this->enable(['token_type' => 'oauth']);
        Http::fake(['api.anthropic.com/*' => Http::response($this->claudeReply('30 days [1].'))]);
        app()->instance(LanguageModel::class, new AnthropicClient('oauth-token', fallbacks: false, useSdk: false, tokenType: AnthropicClient::OAUTH));

        Wiki::ask('refund days', $this->user());

        Http::assertSent(fn (Request $request): bool => $request->header('Authorization') === ['Bearer oauth-token']
            && $request->header('anthropic-beta') === ['oauth-2025-04-20']
            && ! $request->hasHeader('x-api-key'));

        $this->assertSame(AnthropicClient::OAUTH, (fn () => $this->tokenType)->call(AnthropicClient::fromConfig()));
    }

    public function test_the_sdk_gets_the_key_as_an_api_key_not_an_auth_token(): void
    {
        $client = (new AnthropicClient('sk-ant-test'))->sdkClient();

        $this->assertSame('sk-ant-test', $client->apiKey);
        $this->assertSame('', $client->authToken);

        $oauth = (new AnthropicClient('oauth-token', tokenType: AnthropicClient::OAUTH))->sdkClient();
        $this->assertSame('', $oauth->apiKey);
        $this->assertSame('oauth-token', $oauth->authToken);
    }

    public function test_a_configured_model_and_url_are_used(): void
    {
        $this->enable(['model' => 'claude-sonnet-5-5', 'base_url' => 'https://claude.example.test', 'effort' => null]);
        Http::fake(['claude.example.test/*' => Http::response($this->claudeReply('Yes [1].'))]);

        Wiki::ask('refund days', $this->user());

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://claude.example.test/v1/messages'
            && $request['model'] === 'claude-sonnet-5-5'
            && ! isset($request['output_config']));
    }

    public function test_refusals_and_api_errors_become_readable_errors(): void
    {
        $this->enable();
        $user = $this->user();

        Http::fakeSequence('api.anthropic.com/*')
            ->push($this->claudeReply('', 'refusal'))
            ->push(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']], 401);

        $this->actingAs($user)->post('/wiki/_/ask', ['question' => 'refund days'])->assertStatus(503)->assertSee('declined');
        $this->actingAs($user)->postJson('/api/wiki/ask', ['question' => 'refund days'])->assertStatus(502)->assertJsonPath('message', fn (string $m) => str_contains($m, 'anthropic'));
    }

    public function test_openai_compatible_provider(): void
    {
        $this->enable(['provider' => 'openai', 'model' => 'local-model', 'base_url' => 'http://localhost:11434/v1']);
        Http::fake(['localhost:11434/*' => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => 'Thirty days [1].']]]])]);

        $answer = Wiki::ask('refund days', $this->user());

        $this->assertSame('Thirty days [1].', $answer->text);
        $this->assertSame(['refund-policy'], array_column($answer->citations, 'slug'));
        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://localhost:11434/v1/chat/completions'
            && $request->hasHeader('Authorization', 'Bearer test-key')
            && $request['model'] === 'local-model'
            && $request['messages'][0]['role'] === 'system'
            && str_contains($request['messages'][1]['content'], 'within 30 days'));
    }

    public function test_openai_compatible_provider_needs_a_model(): void
    {
        $this->enable(['provider' => 'openai']);
        Http::fake();

        $this->expectException(AiException::class);
        Wiki::ask('refund days', $this->user());
    }

    public function test_the_ask_page_shows_the_answer_with_linked_citations(): void
    {
        $this->enable();
        Http::fake(['api.anthropic.com/*' => Http::response($this->claudeReply("You get **30 days** [1].\n\n<script>alert(1)</script>"))]);
        $user = $this->user();

        $this->actingAs($user)->get('/wiki/refund-policy')->assertSee(route('wiki.ask'));
        $this->actingAs($user)->get('/wiki/_/ask')->assertOk()->assertSee('Your question');

        $html = $this->actingAs($user)->post('/wiki/_/ask', ['question' => 'refund days'])->assertOk()->getContent();

        $this->assertStringContainsString('<strong>30 days</strong>', $html);
        $this->assertStringContainsString('<a class="wiki-cite" href="'.route('wiki.show', 'refund-policy').'"', $html);
        $this->assertStringContainsString('[1] Refund policy', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function test_guests_cannot_ask_by_default(): void
    {
        $this->enable();
        Http::fake();

        $this->post('/wiki/_/ask', ['question' => 'refund days'])->assertForbidden();
        $this->postJson('/api/wiki/ask', ['question' => 'refund days'])->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_the_json_api_answers(): void
    {
        $this->enable();
        Http::fake(['api.anthropic.com/*' => Http::response($this->claudeReply('30 days [1].'))]);

        $this->actingAs($this->user())->postJson('/api/wiki/ask', ['question' => 'refund days'])
            ->assertOk()
            ->assertJsonPath('answer', '30 days [1].')
            ->assertJsonPath('citations.0.slug', 'refund-policy')
            ->assertJsonPath('answered', true);
    }

    public function test_embeddings_add_passages_found_by_meaning_only_from_visible_pages(): void
    {
        $this->enable(['embeddings.enabled' => true, 'embeddings.model' => 'embed-test', 'embeddings.base_url' => 'https://embed.example.test/v1']);

        // A toy embedding: [mentions money back, mentions parcels, mentions BLUEBIRD].
        Http::fake([
            'embed.example.test/*' => function (Request $request) {
                $vectors = array_map(fn (string $text): array => [
                    (float) (str_contains(strtolower($text), 'refund') || str_contains(strtolower($text), 'money back')),
                    (float) str_contains(strtolower($text), 'parcel'),
                    (float) str_contains($text, 'BLUEBIRD'),
                ], (array) $request['input']);

                return Http::response(['data' => array_map(fn (array $v, int $i): array => ['index' => $i, 'embedding' => $v], $vectors, array_keys($vectors))]);
            },
            'api.anthropic.com/*' => Http::response($this->claudeReply('30 days [1].')),
        ]);

        $this->artisan('wiki:embed')->assertSuccessful();
        $this->assertGreaterThan(0, Chunk::query()->whereNotNull('embedding')->count());

        // No word in common with any page: only embeddings can find it.
        $answer = Wiki::ask('Can I get my money back?', $this->user('Bob'));

        $this->assertContains('refund-policy', array_column($answer->sources, 'slug'));
        $this->assertNotContains('refund-approvals', array_column($answer->sources, 'slug'));
        Http::assertSent(fn (Request $request): bool => ! str_contains($request->url(), 'anthropic') || ! str_contains($this->promptOf($request), 'SECRET-HR'));

        // Saving a page re-indexes it.
        Wiki::write('Shipping', 'Parcels ship on Tuesdays now.');
        $this->assertSame('Parcels ship on Tuesdays now.', Chunk::query()->where('page_id', Wiki::find('Shipping')->id)->value('text'));
    }

    public function test_citation_parsing_ignores_numbers_that_are_not_sources(): void
    {
        $sources = [
            ['n' => 1, 'title' => 'A', 'slug' => 'a', 'url' => null],
            ['n' => 2, 'title' => 'B', 'slug' => 'b', 'url' => null],
        ];

        $this->assertSame(['b', 'a'], array_column(AskWiki::cited('First [2], then [1, 2] and [7].', $sources), 'slug'));
        $this->assertSame([], AskWiki::cited('No citations.', $sources));
    }
}

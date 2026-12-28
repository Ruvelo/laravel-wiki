<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Tests\Feature;

use Illuminate\Support\Facades\Vite;
use Ruvelo\Wiki\Tests\TestCase;
use Ruvelo\Wiki\Wiki;

final class YourLayoutTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['view']->addLocation(__DIR__.'/../Fixtures/views');
    }

    public function test_without_a_layout_the_wiki_is_a_page_of_its_own(): void
    {
        Wiki::write('Home', 'Welcome **in**.');

        $this->get('/wiki')->assertOk()
            ->assertSee('<body class="ruvelo-wiki">', false)
            ->assertSee('<strong>in</strong>', false)
            ->assertSee(':root {', false)
            ->assertDontSee('ruvelo-wiki--embedded');
    }

    public function test_inside_your_layout_between_your_header_and_footer(): void
    {
        config(['wiki.layout.view' => 'site']);
        Wiki::write('Home', 'Welcome **in**.');

        $html = $this->get('/wiki')->assertOk()
            ->assertSeeInOrder(["The site's header", 'ruvelo-wiki--embedded', 'wiki-bar', '<strong>in</strong>', "The site's footer"], false)
            ->assertSee('<title>Home · Site</title>', false)
            ->assertSee('var(--ruvelo-accent', false)
            ->getContent();

        // It leaves your page alone: no colours on :root, no colour scheme, no OS dark mode.
        $this->assertStringNotContainsString(':root {', $html);
        $this->assertStringNotContainsString('prefers-color-scheme', $html);
        $this->assertSame(1, substr_count($html, '<strong>in</strong>'));
    }

    public function test_styles_go_in_your_head_section_when_you_name_one(): void
    {
        config(['wiki.layout.view' => 'site', 'wiki.layout.head_section' => 'head']);
        Wiki::write('Home', 'Hi');

        $this->get('/wiki')->assertOk()
            ->assertSeeInOrder(['<head>', '<style', '</head>', "The site's header", 'ruvelo-wiki--embedded'], false);
    }

    public function test_any_section_name_works(): void
    {
        Wiki::write('Home', 'Welcome **in**.');

        file_put_contents($path = sys_get_temp_dir().'/wiki-other-'.getmypid().'.blade.php', '<main>@yield(\'main\')</main>');
        $this->app['view']->getFinder()->addLocation(dirname($path));
        config(['wiki.layout.view' => basename($path, '.blade.php'), 'wiki.layout.section' => 'main']);

        try {
            $this->get('/wiki')->assertOk()->assertSeeInOrder(['<main>', 'ruvelo-wiki--embedded', '<strong>in</strong>', '</main>'], false);
        } finally {
            unlink($path);
        }
    }

    public function test_the_style_tag_carries_the_csp_nonce_inside_your_layout(): void
    {
        config(['wiki.layout.view' => 'site']);
        Vite::useCspNonce('n0nce');
        Wiki::write('Home', 'Hi');

        $html = $this->get('/wiki')->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'nonce="n0nce"')); // the style and the script
    }
}

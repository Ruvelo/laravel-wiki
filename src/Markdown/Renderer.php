<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Markdown;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\ExtensionInterface;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\Extension\TableOfContents\TableOfContentsExtension;
use League\CommonMark\MarkdownConverter;
use Ruvelo\Wiki\Models\Page;
use Ruvelo\Wiki\Support\WikiLinks;
use Ruvelo\Wiki\Wiki;

/**
 * Markdown to HTML. Raw HTML in the source is escaped and javascript:-style
 * links are dropped, so any editor's text is safe to display.
 *
 * The CommonMark pipeline is built once and reused; each render runs two
 * queries, to learn which linked pages exist and which the reader may see.
 * A link to a page the reader may not see renders like a link to a page
 * that doesn't exist (minus the "create" link), so it leaks no title.
 */
class Renderer
{
    private ?MarkdownConverter $converter = null;

    /**
     * Linked slugs that exist: true if the reader may view the page, false
     * if it exists but is hidden from them.
     *
     * @var array<string, bool>
     */
    private array $existing = [];

    public function render(string $markdown): string
    {
        $slugs = WikiLinks::targets($markdown);

        if ($slugs === []) {
            $this->existing = [];
        } else {
            $all = Page::query()->whereIn('slug', $slugs)->pluck('slug')->all();
            $visible = Page::query()->visibleTo(auth()->user())->whereIn('slug', $slugs)->pluck('slug')->all();
            $this->existing = array_fill_keys($all, false);
            foreach ($visible as $slug) {
                $this->existing[$slug] = true;
            }
        }

        return (string) $this->converter()->convert($markdown);
    }

    /**
     * Rebuild the pipeline on next use, e.g. after adding an extension.
     */
    public function reset(): void
    {
        $this->converter = null;
    }

    private function converter(): MarkdownConverter
    {
        return $this->converter ??= $this->build();
    }

    private function build(): MarkdownConverter
    {
        $environment = new Environment(array_replace_recursive([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'heading_permalink' => [
                'symbol' => '#',
                'insert' => 'after',
                'title' => __('wiki::wiki.markdown.permalink'),
            ],
            'table_of_contents' => [
                'position' => 'placeholder',
                'placeholder' => '[TOC]',
                'html_class' => 'wiki-toc',
            ],
        ], config('wiki.markdown.options', [])));

        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new GithubFlavoredMarkdownExtension);
        $environment->addExtension(new HeadingPermalinkExtension);
        $environment->addExtension(new TableOfContentsExtension);

        foreach (config('wiki.markdown.extensions', []) as $extension) {
            /** @var ExtensionInterface $extension */
            $extension = is_string($extension) ? app($extension) : $extension;
            $environment->addExtension($extension);
        }

        $environment->addInlineParser(new WikiLinkParser(
            fn (string $slug): bool => $this->existing[$slug] ?? false,
            fn (string $slug): bool => ($this->existing[$slug] ?? null) === false,
        ), 100);

        foreach (Wiki::markdownExtenders() as $extend) {
            $extend($environment);
        }

        return new MarkdownConverter($environment);
    }
}

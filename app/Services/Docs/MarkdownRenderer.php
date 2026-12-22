<?php

declare(strict_types = 1);

namespace App\Services\Docs;

use App\DTO\Docs\RenderedDocsPage;
use App\Services\Docs\Markdown\CalloutProcessor;
use App\Services\Docs\Markdown\CodeBlockRenderer;
use App\Services\Docs\Markdown\DarkImageProcessor;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalink;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\Node\Block\Document;
use League\CommonMark\Node\Node;
use League\CommonMark\Node\StringContainerHelper;
use League\CommonMark\Parser\MarkdownParser;
use League\CommonMark\Renderer\HtmlRenderer;
use League\CommonMark\Util\HtmlFilter;

class MarkdownRenderer
{
    public function render(string $markdown): RenderedDocsPage
    {
        $environment = new Environment([
            'html_input'         => HtmlFilter::STRIP,
            'allow_unsafe_links' => false,
            'heading_permalink'  => [
                'html_class'          => 'docs-anchor',
                'id_prefix'           => '',
                'fragment_prefix'     => '',
                'apply_id_to_heading' => true,
                'insert'              => 'after',
                'symbol'              => '#',
                'aria_hidden'         => true,
                'min_heading_level'   => 2,
                'max_heading_level'   => 3,
            ],
        ]);

        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new GithubFlavoredMarkdownExtension());
        $environment->addExtension(new HeadingPermalinkExtension());
        $environment->addEventListener(DocumentParsedEvent::class, new CalloutProcessor(), -100);
        $environment->addEventListener(DocumentParsedEvent::class, new DarkImageProcessor(), -100);
        $environment->addRenderer(FencedCode::class, new CodeBlockRenderer(), 10);

        $document = (new MarkdownParser($environment))->parse($markdown);

        return new RenderedDocsPage(
            html: (string) (new HtmlRenderer($environment))->renderDocument($document),
            headings: $this->headings($document),
        );
    }

    /**
     * @return list<array{id: string, text: string, level: int}>
     */
    private function headings(Document $document): array
    {
        $headings = [];

        foreach ($document->iterator() as $node) {
            if (!$node instanceof Heading || $node->getLevel() < 2 || $node->getLevel() > 3) {
                continue;
            }

            $permalink = collect($node->children())->first(fn(Node $child): bool => $child instanceof HeadingPermalink);

            if ($permalink instanceof HeadingPermalink) {
                $headings[] = ['id' => $permalink->getSlug(), 'text' => StringContainerHelper::getChildText($node), 'level' => $node->getLevel()];
            }
        }

        return $headings;
    }
}

<?php

declare(strict_types = 1);

namespace App\Services\ApiDocs\Markdown;

use InvalidArgumentException;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Renderer\Block\FencedCodeRenderer;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;
use League\CommonMark\Util\Xml;
use League\CommonMark\Xml\XmlNodeRendererInterface;
use Stringable;

/**
 * Wraps fenced code blocks with a language label and a copy button.
 * The button is wired up on the client through the `data-copy-code` attribute.
 */
class CodeBlockRenderer implements NodeRendererInterface, XmlNodeRendererInterface
{
    private readonly FencedCodeRenderer $inner;

    public function __construct()
    {
        $this->inner = new FencedCodeRenderer();
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): Stringable
    {
        throw_unless($node instanceof FencedCode, InvalidArgumentException::class, 'Incompatible node type: ' . $node::class);

        $language = $node->getInfoWords()[0] ?? '';

        $header = new HtmlElement('div', ['class' => 'docs-code-header'], [
            new HtmlElement('span', ['class' => 'docs-code-language'], Xml::escape($language)),
            new HtmlElement('button', ['type' => 'button', 'class' => 'docs-copy-button', 'data-copy-code' => true], 'Copy'),
        ]);

        return new HtmlElement('div', ['class' => 'docs-code', 'data-language' => $language], [
            $header,
            $this->inner->render($node, $childRenderer),
        ]);
    }

    public function getXmlTagName(Node $node): string
    {
        return $this->inner->getXmlTagName($node);
    }

    /**
     * @return array<string, scalar>
     */
    public function getXmlAttributes(Node $node): array
    {
        throw_unless($node instanceof FencedCode, InvalidArgumentException::class, 'Incompatible node type: ' . $node::class);

        return $this->inner->getXmlAttributes($node);
    }
}

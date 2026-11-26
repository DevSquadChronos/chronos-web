<?php

declare(strict_types = 1);

namespace App\Services\ApiDocs\Markdown;

use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Inline\Text;

/**
 * Turns GitHub-style alert blockquotes (`> [!NOTE]`, `> [!TIP]`, `> [!WARNING]`) into callouts
 * by tagging the blockquote with `data-callout` and removing the marker.
 */
class CalloutProcessor
{
    private const string MARKER_PATTERN = '/^\[!(NOTE|TIP|WARNING)\][ \t]*/i';

    public function __invoke(DocumentParsedEvent $event): void
    {
        foreach ($event->getDocument()->iterator() as $node) {
            if (!$node instanceof BlockQuote) {
                continue;
            }

            $paragraph = $node->firstChild();
            $text      = $paragraph instanceof Paragraph ? $paragraph->firstChild() : null;

            if (!$text instanceof Text || preg_match(self::MARKER_PATTERN, $text->getLiteral(), $match) !== 1) {
                continue;
            }

            $text->setLiteral(substr($text->getLiteral(), strlen($match[0])));
            $node->data->set('attributes/data-callout', strtolower($match[1]));

            $this->dropLeadingLineBreak($text);
        }
    }

    private function dropLeadingLineBreak(Text $text): void
    {
        if ($text->getLiteral() === '') {
            $next = $text->next();
            $text->detach();

            if ($next instanceof Newline) {
                $next->detach();
            }
        }
    }
}

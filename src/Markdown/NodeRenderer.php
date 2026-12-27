<?php

namespace NeraStatic\LaravelContent\Markdown;

use League\CommonMark\Extension\CommonMark\Node\Block\ThematicBreak;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Node;
use League\CommonMark\Node\NodeIterator;
use League\CommonMark\Node\StringContainerInterface;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\Xml;

/**
 * Renders the nodes where the package differs from `league/commonmark`:
 * void elements as markdown-it writes them (`<br>`, not `<br />`), and links
 * and images without an address that is not allowed.
 *
 * @internal
 */
final class NodeRenderer implements NodeRendererInterface
{
    public const NODES = [Link::class, Image::class, Newline::class, ThematicBreak::class];

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): ?string
    {
        if ($node instanceof ThematicBreak) {
            return '<hr>';
        }

        if ($node instanceof Newline) {
            return $node->getType() === Newline::HARDBREAK ? "<br>\n" : "\n";
        }

        if ($node instanceof Link) {
            return '<a'.self::attributes([
                'href' => Address::allowed($node->getUrl(), Address::LINK) ? $node->getUrl() : null,
                'title' => $node->getTitle(),
            ]).'>'.$childRenderer->renderNodes($node->children()).'</a>';
        }

        if ($node instanceof Image) {
            return '<img'.self::attributes([
                'src' => Address::allowed($node->getUrl(), Address::MEDIA) ? $node->getUrl() : null,
                'alt' => self::text($node),
                'title' => $node->getTitle(),
            ]).'>';
        }

        return null;
    }

    /**
     * @param  array<string, ?string>  $attributes
     */
    private static function attributes(array $attributes): string
    {
        $html = '';

        foreach ($attributes as $name => $value) {
            if ($value !== null && ($value !== '' || $name === 'alt' || $name === 'src' || $name === 'href')) {
                $html .= ' '.$name.'="'.Xml::escape($value).'"';
            }
        }

        return $html;
    }

    private static function text(Node $node): string
    {
        $text = '';

        foreach (new NodeIterator($node) as $child) {
            if ($child instanceof StringContainerInterface) {
                $text .= $child->getLiteral();
            } elseif ($child instanceof Newline) {
                $text .= "\n";
            }
        }

        return $text;
    }
}

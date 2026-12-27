<?php

namespace NeraStatic\LaravelContent\Markdown;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * The fixed renderer of the package: its own CommonMark environment, the
 * same in every app, writing what markdown-it writes for Nera.
 *
 * @internal
 */
final class Renderer
{
    /** @var list<string> */
    private readonly array $listed;

    private ?MarkdownConverter $converter = null;

    private ?HtmlSanitizer $sanitizer = null;

    /**
     * @param  array<mixed>|false  $html  the value of `nera.html`
     */
    public function __construct(array|false $html = [])
    {
        $this->listed = Elements::listed($html);
    }

    /**
     * Markdown without frontmatter in, HTML out. No images step, no cache.
     */
    public function render(string $markdown): string
    {
        $html = $this->converter()->convert($markdown)->getContent();

        // Without a list the parser has removed all raw HTML, and what is
        // left is what the package wrote itself.
        return $this->listed === [] ? $html : $this->sanitizer()->sanitize($html);
    }

    private function converter(): MarkdownConverter
    {
        if ($this->converter !== null) {
            return $this->converter;
        }

        $environment = new Environment([
            'html_input' => $this->listed === [] ? 'strip' : 'allow',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 100,
            'table' => [
                'alignment_attributes' => [
                    'left' => ['style' => 'text-align:left'],
                    'center' => ['style' => 'text-align:center'],
                    'right' => ['style' => 'text-align:right'],
                ],
            ],
        ]);

        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new TableExtension);

        foreach (NodeRenderer::NODES as $node) {
            $environment->addRenderer($node, new NodeRenderer, 10);
        }

        if ($this->listed === []) {
            // `html_input: strip` renders raw HTML as nothing but leaves an
            // empty line where a block was; markdown-it leaves no trace.
            $environment->addEventListener(DocumentParsedEvent::class, function (DocumentParsedEvent $event): void {
                $raw = [];

                foreach ($event->getDocument()->iterator() as $node) {
                    if ($node instanceof HtmlBlock || $node instanceof HtmlInline) {
                        $raw[] = $node;
                    }
                }

                foreach ($raw as $node) {
                    $node->detach();
                }
            });
        }

        return $this->converter = new MarkdownConverter($environment);
    }

    private function sanitizer(): HtmlSanitizer
    {
        if ($this->sanitizer !== null) {
            return $this->sanitizer;
        }

        $config = (new HtmlSanitizerConfig)
            ->defaultAction(HtmlSanitizerAction::Block)
            ->allowLinkSchemes(Address::LINK)
            ->allowRelativeLinks()
            ->allowMediaSchemes(Address::MEDIA)
            ->allowRelativeMedias()
            ->withAttributeSanitizer(new ValueRules(in_array('code', $this->listed, true)))
            // Without this the sanitizer cuts a page off after 20 000 characters.
            ->withMaxInputLength(-1);

        foreach (Elements::DROPPED as $element) {
            $config = $config->dropElement($element);
        }

        foreach (Elements::allowed($this->listed) as $element => $attributes) {
            $config = $config->allowElement($element, $attributes);
        }

        return $this->sanitizer = new HtmlSanitizer($config);
    }
}

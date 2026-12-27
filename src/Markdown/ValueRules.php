<?php

namespace NeraStatic\LaravelContent\Markdown;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * The three attributes that are allowed with certain values only: `style` on
 * a table cell (an alignment), `class` on `code` (a language) and `srcset`
 * (addresses that are allowed).
 *
 * @internal
 */
final class ValueRules implements AttributeSanitizerInterface
{
    public function __construct(
        /** Whether `code` is named in `nera.html` and so keeps any class. */
        private readonly bool $codeListed,
    ) {}

    public function getSupportedElements(): ?array
    {
        return null;
    }

    public function getSupportedAttributes(): array
    {
        return ['style', 'class', 'srcset'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        return match ($attribute) {
            'style' => preg_match('/^text-align:(left|center|right)$/D', $value) === 1 ? $value : null,
            'class' => $element !== 'code' || $this->codeListed || preg_match('/^language-\S+$/D', $value) === 1 ? $value : null,
            'srcset' => Address::allowedInSrcset($value) ? $value : null,
            default => $value,
        };
    }
}

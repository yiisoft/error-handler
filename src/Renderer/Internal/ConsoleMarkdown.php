<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler\Renderer\Internal;

use Parsedown;

use function array_map;
use function implode;
use function str_replace;
use function trim;

/**
 * Render Parsedown elements directly as terminal text.
 *
 * @internal
 */
final class ConsoleMarkdown extends Parsedown
{
    public function __construct()
    {
        $this->setSafeMode(true);
    }

    public function render(string $markdown): string
    {
        /** @var list<array> $blocks */
        $blocks = $this->textElements($markdown);
        return implode("\n\n", array_map($this->renderNode(...), $blocks));
    }

    private function renderNode(array $element): string
    {
        /**
         * @var array{
         *     name?: string, elements?: list<array>, element?: array, text?: string, rawHtml?: string,
         *     attributes?: array<string, string>
         * } $node
         */
        $node = $this->handle($element);
        $name = $node['name'] ?? '';
        $attributes = $node['attributes'] ?? [];
        $children = array_map($this->renderNode(...), $node['elements'] ?? []);
        if ($name === 'ol' || $name === 'ul') {
            $number = (int) ($attributes['start'] ?? 1);
            $items = [];
            foreach ($children as $item) {
                $items[] = ($name === 'ol' ? $number++ . '. ' : '- ') . str_replace("\n", "\n  ", $item);
            }
            return implode("\n", $items);
        }

        $text = match (true) {
            isset($node['element']) => $this->renderNode($node['element']),
            isset($node['elements']) => implode(match ($name) {
                'tr' => ' | ',
                'table', 'thead', 'tbody', 'li', 'blockquote' => "\n",
                default => '',
            }, $children),
            default => $node['text'] ?? $node['rawHtml'] ?? '',
        };

        $url = $attributes['href'] ?? '';
        return match ($name) {
            'a' => $text === $url ? $text : $text . ' (' . $url . ')',
            'img' => $attributes['alt'] ?? '',
            'pre' => '    ' . str_replace("\n", "\n    ", trim($text, "\n")),
            'blockquote' => '> ' . str_replace("\n", "\n> ", $text),
            // Parsedown supplies the newline in the text node immediately after a hard break.
            'br' => '',
            'hr' => '---',
            default => $text,
        };
    }
}

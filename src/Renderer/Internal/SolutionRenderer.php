<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler\Renderer\Internal;

use Stringable;
use Throwable;

use function trim;

/**
 * @internal
 */
final class SolutionRenderer
{
    /**
     * @param array<callable(Throwable): (string|Stringable|null)> $providers
     * @param callable(string): string $renderMarkdown
     * @return list<string> Additional solutions in provider order.
     */
    public static function render(Throwable $throwable, array $providers, callable $renderMarkdown): array
    {
        $solutions = [];
        foreach ($providers as $provider) {
            try {
                $markdown = (string) $provider($throwable);
                if (trim($markdown) === '') {
                    continue;
                }

                $solution = $renderMarkdown($markdown);
                if (trim($solution) !== '') {
                    $solutions[] = $solution;
                }
            } catch (Throwable) {
                // A failed suggestion must not hide the original error or prevent other suggestions.
                continue;
            }
        }
        return $solutions;
    }
}

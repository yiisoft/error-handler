<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler\Renderer\Internal;

use ReflectionObject;
use Throwable;
use Yiisoft\FriendlyException\FriendlyExceptionInterface;

use function implode;
use function preg_match;
use function preg_replace;
use function preg_replace_callback;
use function preg_split;
use function str_starts_with;
use function trim;

/**
 * Selects the friendly exception's solution or extracts Markdown from the exception class's PHPDoc.
 *
 * @internal
 */
final class ThrowableDescription
{
    /**
     * Returns the friendly solution or the class PHPDoc description as Markdown.
     */
    public static function get(Throwable $throwable): ?string
    {
        if ($throwable instanceof FriendlyExceptionInterface) {
            try {
                return $throwable->getSolution();
            } catch (Throwable) {
                // Preserve the original exception and let additional providers offer a solution.
                return null;
            }
        }

        $docComment = (new ReflectionObject($throwable))->getDocComment();
        if ($docComment === false) {
            return null;
        }

        $descriptionLines = [];
        foreach (preg_split('/\R/', $docComment) ?: [] as $line) {
            $line = trim($line);
            $line = preg_replace(
                ['/^\/\*\*?/', '/\*\/$/', '/^\*\s?/'],
                '',
                $line,
            ) ?? $line;
            $line = trim($line);

            if ($line !== '' && str_starts_with($line, '@')) {
                break;
            }

            $descriptionLines[] = $line;
        }

        $description = trim(implode("\n", $descriptionLines));
        if ($description === '') {
            return null;
        }

        return preg_replace_callback(
            '/\{@(?:see|link)\s+(?<target>[^\s}]+)(?:\s+(?<label>[^}]+))?}/i',
            static function (array $matches): string {
                $target = $matches['target'];
                $label = trim($matches['label'] ?? '');

                if (preg_match('/^https?:\/\//i', $target) === 1) {
                    $text = $label !== '' ? $label : $target;
                    return '[' . $text . '](' . $target . ')';
                }

                if ($label !== '') {
                    return $label . ' (`' . $target . '`)';
                }

                return '`' . $target . '`';
            },
            $description,
        ) ?? $description;
    }
}

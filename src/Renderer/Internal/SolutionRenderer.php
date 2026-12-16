<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler\Renderer\Internal;

use Throwable;
use Yiisoft\ErrorHandler\SolutionProviderInterface;

use function array_values;
use function trim;

/**
 * Renders additional solutions in provider order for HTML and console output.
 *
 * Skips empty results and continues with the next provider if a suggestion fails to render.
 *
 * @internal
 */
final class SolutionRenderer
{
    /** @var list<SolutionProviderInterface> */
    private readonly array $providers;

    /** @no-named-arguments */
    private function __construct(SolutionProviderInterface ...$providers)
    {
        $this->providers = $providers;
    }

    /**
     * @param SolutionProviderInterface[] $providers
     */
    public static function fromProviders(array $providers): self
    {
        return new self(...array_values($providers));
    }

    /**
     * @param callable(string): string $renderMarkdown
     * @return list<string> Additional solutions in provider order.
     */
    public function render(Throwable $throwable, callable $renderMarkdown): array
    {
        $solutions = [];
        foreach ($this->providers as $provider) {
            try {
                $markdown = (string) $provider->getSolution($throwable);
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

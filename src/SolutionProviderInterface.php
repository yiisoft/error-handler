<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler;

use Stringable;
use Throwable;

/**
 * Suggests a fix for the exception displayed in verbose HTML and console output.
 */
interface SolutionProviderInterface
{
    /**
     * Return Markdown describing the solution, or null if the provider has no suggestion for this throwable.
     */
    public function getSolution(Throwable $throwable): string|Stringable|null;
}

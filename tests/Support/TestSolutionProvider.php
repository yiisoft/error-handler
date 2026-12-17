<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler\Tests\Support;

use Stringable;
use Throwable;
use Yiisoft\ErrorHandler\SolutionProviderInterface;

final class TestSolutionProvider implements SolutionProviderInterface
{
    public function __construct(
        private readonly string|Stringable|null $solution,
        private readonly ?Throwable $expected = null,
    ) {}

    public function getSolution(Throwable $throwable): string|Stringable|null
    {
        return $this->expected === null || $throwable === $this->expected ? $this->solution : null;
    }
}

<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler\Tests\Support;

use RuntimeException;
use Yiisoft\FriendlyException\FriendlyExceptionInterface;

/**
 * Simulates a friendly exception whose solution cannot be generated.
 */
final class FailingSolutionException extends RuntimeException implements FriendlyExceptionInterface
{
    public function getName(): string
    {
        return 'Configuration error';
    }

    public function getSolution(): ?string
    {
        throw new RuntimeException('Solution unavailable');
    }
}

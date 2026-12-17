<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler\Tests\Support;

use RuntimeException;
use Yiisoft\FriendlyException\FriendlyExceptionInterface;

/**
 * Simulates a friendly exception whose name cannot be generated.
 */
final class FailingNameException extends RuntimeException implements FriendlyExceptionInterface
{
    public function getName(): string
    {
        throw new RuntimeException('Name unavailable');
    }

    public function getSolution(): ?string
    {
        return 'Set the database host.';
    }
}

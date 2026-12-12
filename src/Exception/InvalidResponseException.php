<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler\Exception;

use Psr\Http\Message\ResponseInterface;
use Throwable;
use UnexpectedValueException;
use Yiisoft\FriendlyException\FriendlyExceptionInterface;

final class InvalidResponseException extends UnexpectedValueException implements FriendlyExceptionInterface
{
    public function __construct(string $exceptionType, string $returnType, Throwable $previous)
    {
        parent::__construct(
            "The response handler for $exceptionType must return " . ResponseInterface::class . ", got $returnType.",
            previous: $previous,
        );
    }

    public function getName(): string
    {
        return 'Invalid response from exception handler';
    }

    public function getSolution(): string
    {
        return 'Return a `ResponseInterface` instance from the callable. '
            . 'If you only need to set the HTTP status, map the exception class to the status code directly.';
    }
}

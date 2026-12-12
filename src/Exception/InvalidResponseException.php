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
        return <<<'MD'
            Find the matching entry in the `$exceptionMap` passed to `ExceptionResponder`.

            If you only need an HTTP status code, replace the callable with the code itself.

            ```php
            [\DomainException::class => 400]
            ```

            For a custom response, make sure every path through the callable returns a
            `Psr\Http\Message\ResponseInterface` instance. For example, use the injected response factory
            to create a response and add a header.

            ```php
            [
                \DomainException::class => static function (\Psr\Http\Message\ResponseFactoryInterface $factory) {
                    return $factory->createResponse(400)->withHeader('Cache-Control', 'no-store');
                },
            ]
            ```
            MD;
    }
}

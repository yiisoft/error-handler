<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler\Tests;

use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use Yiisoft\ErrorHandler\ErrorHandler;
use Yiisoft\ErrorHandler\Exception\ErrorException;
use Yiisoft\ErrorHandler\ThrowableRendererInterface;

final class ErrorHandlerTest extends TestCase
{
    private ErrorHandler $errorHandler;
    private LoggerInterface $loggerMock;
    private ThrowableRendererInterface $throwableRendererMock;

    protected function setUp(): void
    {
        $this->loggerMock = $this->createMock(LoggerInterface::class);
        $this->throwableRendererMock = $this->createMock(ThrowableRendererInterface::class);
        $this->errorHandler = new ErrorHandler($this->throwableRendererMock, $this->loggerMock);
        $this->errorHandler->memoryReserveSize(0);
    }

    public function testHandleLogsThrowableWhenLoggerIsProvided(): void
    {
        $throwable = new RuntimeException('Something went wrong.');
        $this->loggerMock
            ->expects($this->once())
            ->method('error')
            ->with($throwable->getMessage(), ['throwable' => $throwable]);

        $this->errorHandler->handle($throwable);
    }

    public function testHandleThrowableCallsDefaultRendererWhenNonePassed(): void
    {
        $throwable = new RuntimeException();

        $this
            ->throwableRendererMock
            ->expects($this->once())
            ->method('render')
            ->with($throwable);


        $this->errorHandler->handle($throwable);
    }

    public function testHandleThrowableCallsPassedRenderer(): void
    {
        $throwable = new RuntimeException();
        $throwableRendererMock = $this->createMock(ThrowableRendererInterface::class);

        $this
            ->throwableRendererMock
            ->expects($this->never())
            ->method('render')
            ->with($throwable);

        $throwableRendererMock
            ->expects($this->once())
            ->method('render')
            ->with($throwable);

        $this->errorHandler->handle($throwable, $throwableRendererMock);
    }

    public function testHandleThrowableWithExposedDetailsCallsRenderVerbose(): void
    {
        $throwable = new RuntimeException();
        $this
            ->throwableRendererMock
            ->expects($this->once())
            ->method('renderVerbose')
            ->with($throwable);

        $this->errorHandler->debug();
        $this->errorHandler->handle($throwable);
    }

    public function testHandleThrowableWithoutExposedDetailsCallsRender(): void
    {
        $throwable = new RuntimeException();
        $this
            ->throwableRendererMock
            ->expects($this->once())
            ->method('render')
            ->with($throwable);

        $this->errorHandler->debug(false);
        $this->errorHandler->handle($throwable);
    }

    #[WithoutErrorHandler]
    public function testHandleError(): void
    {
        $array = [];
        $this->errorHandler->register();
        $this->expectException(ErrorException::class);
        $array['undefined'];
        $this->errorHandler->unregister();
    }

    #[WithoutErrorHandler]
    public function testHandleErrorWithCatching(): void
    {
        $this->errorHandler->register();
        $array = ['type' => 'undefined'];

        $exception = null;
        try {
            $array['undefined'];
        } catch (Throwable $exception) {
        }

        $this->assertInstanceOf(ErrorException::class, $exception);
        $this->assertFalse($exception::isFatalError($array));
        $this->assertNull($exception->getSolution());

        $backtrace = $exception->getBacktrace();
        $this->assertNotEmpty($backtrace);
        $this->assertArrayHasKey('class', $backtrace[0]);
        $this->assertSame(self::class, $backtrace[0]['class']);

        $this->errorHandler->unregister();
    }

    #[WithoutErrorHandler]
    public function testHandleTriggerErrorWithCatching(): void
    {
        $this->errorHandler->register();
        $array = ['type' => 'undefined'];

        $exception = null;
        try {
            trigger_error('test-error');
        } catch (Throwable $exception) {
        }

        $this->assertInstanceOf(ErrorException::class, $exception);
        $this->assertFalse($exception::isFatalError($array));
        $this->assertNull($exception->getSolution());

        $backtrace = $exception->getBacktrace();
        $this->assertNotEmpty($backtrace);
        $this->assertArrayHasKey('class', $backtrace[0]);
        $this->assertSame(self::class, $backtrace[0]['class']);

        $this->errorHandler->unregister();
    }
}

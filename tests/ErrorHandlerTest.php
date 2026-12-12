<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler\Tests;

use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use RuntimeException;
use Throwable;
use Yiisoft\ErrorHandler\ErrorHandler;
use Yiisoft\ErrorHandler\Exception\ErrorException;
use Yiisoft\ErrorHandler\ThrowableRendererInterface;
use Yiisoft\Test\Support\Log\SimpleLogger;

use function proc_close;
use function proc_open;
use function stream_get_contents;

use const PHP_BINARY;

final class ErrorHandlerTest extends TestCase
{
    private ErrorHandler $errorHandler;
    private ThrowableRendererInterface $throwableRendererMock;

    protected function setUp(): void
    {
        $this->throwableRendererMock = $this->createMock(ThrowableRendererInterface::class);
        $this->errorHandler = new ErrorHandler($this->throwableRendererMock);
        $this->errorHandler->memoryReserveSize(0);
    }

    public function testHandleLogsThrowableWhenLoggerIsProvided(): void
    {
        $logger = new SimpleLogger();
        $handler = new ErrorHandler($this->throwableRendererMock, $logger);
        $throwable = new RuntimeException('Something went wrong.');

        $handler->handle($throwable);

        $this->assertSame(
            [
                [
                    'level' => LogLevel::ERROR,
                    'message' => $throwable->getMessage(),
                    'context' => ['throwable' => $throwable],
                ],
            ],
            $logger->getMessages(),
        );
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

    public function testDispatchFailureIsLoggedAfterRendering(): void
    {
        $this->assertDispatchFailureOutput("error: Application failed.\nerror: Dispatch failed.\n");
    }

    public function testDispatchFailureDoesNotInterruptShutdownWhenLoggingFails(): void
    {
        $this->assertDispatchFailureOutput("error: Application failed.\n", 'fail-logging');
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

    private function assertDispatchFailureOutput(string $expectedLog, string ...$arguments): void
    {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/fixtures/dispatch-failure.php', ...$arguments],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        $this->assertIsResource($process);

        $output = stream_get_contents($pipes[1]);
        $log = stream_get_contents($pipes[2]);
        $exitCode = proc_close($process);

        $this->assertSame(1, $exitCode, $log);
        $this->assertSame(ThrowableRendererInterface::DEFAULT_ERROR_MESSAGE, $output);
        $this->assertSame($expectedLog, $log);
    }
}

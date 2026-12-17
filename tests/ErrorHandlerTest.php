<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler\Tests;

use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LogLevel;
use ReflectionMethod;
use RuntimeException;
use Throwable;
use Yiisoft\ErrorHandler\ErrorData;
use Yiisoft\ErrorHandler\ErrorHandler;
use Yiisoft\ErrorHandler\Exception\ErrorException;
use Yiisoft\ErrorHandler\Tests\Support\PhpSubprocess;
use Yiisoft\ErrorHandler\ThrowableRendererInterface;
use Yiisoft\Test\Support\Log\SimpleLogger;

use function file_get_contents;
use function http_response_code;
use function restore_error_handler;
use function restore_exception_handler;
use function set_exception_handler;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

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
                    'context' => ['exception' => $throwable],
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

    #[RunInSeparateProcess]
    public function testWebErrorSetsStatusBeforeRenderingAndOutputsResponse(): void
    {
        $status = null;
        $this->throwableRendererMock->expects($this->once())->method('render')->willReturnCallback(
            static function () use (&$status): ErrorData {
                $status = http_response_code();
                return new ErrorData('Error page');
            },
        );

        $this->expectOutputString('Error page');
        (new ReflectionMethod(ErrorHandler::class, 'renderError'))->invoke(
            $this->errorHandler,
            new RuntimeException(),
            false,
        );

        $this->assertSame(500, $status);
    }

    public function testClosedStderrFallsBackToPhpErrorLog(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'yii-error-');
        $this->assertNotFalse($file);

        try {
            [$exitCode, $output] = PhpSubprocess::run(
                __DIR__ . '/fixtures/closed-stderr.php',
                [],
                ["-derror_log=$file"],
            );

            $this->assertSame(1, $exitCode);
            $this->assertSame('', $output);
            $log = file_get_contents($file);
            $this->assertStringContainsString(ThrowableRendererInterface::DEFAULT_ERROR_MESSAGE, $log);
            $this->assertStringNotContainsString('Private exception message.', $log);
        } finally {
            unlink($file);
        }
    }

    #[RunInSeparateProcess]
    public function testDispatchFailureIsLoggedWithThrowableContext(): void
    {
        $logger = new SimpleLogger();
        $failure = new RuntimeException('Dispatch failed.');
        $dispatcher = $this->createStub(EventDispatcherInterface::class);
        $dispatcher->method('dispatch')->willThrowException($failure);
        $this->throwableRendererMock->expects($this->once())->method('render')->willReturn(new ErrorData(''));
        $handler = new ErrorHandler($this->throwableRendererMock, $logger, $dispatcher);
        $this->expectOutputString('');
        $handler->register();
        $callback = set_exception_handler(null);
        restore_exception_handler();

        $callback(new RuntimeException('Application failed.'));
        restore_exception_handler();
        restore_error_handler();

        $this->assertSame(
            [
                'level' => LogLevel::ERROR,
                'message' => 'Failed to dispatch ApplicationError.',
                'context' => ['exception' => $failure],
            ],
            $logger->getMessages()[1],
        );
    }

    public function testDispatchFailurePreservesOutputAndExitCode(): void
    {
        $this->assertDispatchFailureOutput("error: Failed to dispatch ApplicationError.\n");
    }

    public function testDispatchFailureFallsBackToPhpErrorLog(): void
    {
        $this->assertDispatchFailureOutput(
            "Failed to dispatch ApplicationError: Dispatch failed.\n",
            failLogging: true,
        );
    }

    public function testShutdownContinuesWhenPhpErrorLogIsDisabled(): void
    {
        $this->assertDispatchFailureOutput('', failLogging: true, disableErrorLog: true);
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

    private function assertDispatchFailureOutput(
        string $expectedDispatchLog,
        bool $failLogging = false,
        bool $disableErrorLog = false,
    ): void {
        $options = ['-derror_log=', '-ddisplay_errors=stderr', '-doutput_buffering=0'];
        if ($disableErrorLog) {
            $options[] = '-ddisable_functions=error_log';
        }

        [$exitCode, $output, $log] = PhpSubprocess::run(
            __DIR__ . '/fixtures/dispatch-failure.php',
            [$failLogging ? 'fail-logging' : 'log'],
            $options,
        );

        $this->assertSame(1, $exitCode, $log);
        $this->assertSame('{"ok":true}' . "\n", $output);
        $this->assertSame(
            "error: Application failed.\n" . ThrowableRendererInterface::DEFAULT_ERROR_MESSAGE . "\n" . $expectedDispatchLog,
            $log,
        );
    }
}

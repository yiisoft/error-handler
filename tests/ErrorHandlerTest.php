<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler\Tests;

use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use PHPUnit\Framework\TestCase;
use PHPUnit\Runner\CodeCoverage;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LogLevel;
use RuntimeException;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use Throwable;
use Yiisoft\ErrorHandler\ErrorHandler;
use Yiisoft\ErrorHandler\Exception\ErrorException;
use Yiisoft\ErrorHandler\Renderer\PlainTextRenderer;
use Yiisoft\ErrorHandler\ThrowableRendererInterface;
use Yiisoft\Test\Support\Log\SimpleLogger;

use function file_get_contents;
use function json_decode;
use function proc_close;
use function proc_open;
use function restore_error_handler;
use function restore_exception_handler;
use function set_exception_handler;
use function stream_get_contents;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

use const JSON_THROW_ON_ERROR;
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
    public function testDispatchFailureIsLoggedWithThrowableContext(): void
    {
        $logger = new SimpleLogger();
        $failure = new RuntimeException('Dispatch failed.');
        $dispatcher = $this->createStub(EventDispatcherInterface::class);
        $dispatcher->method('dispatch')->willThrowException($failure);
        $handler = new ErrorHandler(new PlainTextRenderer(), $logger, $dispatcher);
        $this->expectOutputString(ThrowableRendererInterface::DEFAULT_ERROR_MESSAGE);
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
        $this->assertDispatchFailureOutput("error: Application failed.\nerror: Failed to dispatch ApplicationError.\n");
    }

    public function testDispatchFailureFallsBackToPhpErrorLog(): void
    {
        $this->assertDispatchFailureOutput(
            "error: Application failed.\nFailed to dispatch ApplicationError: Dispatch failed.\n",
            failLogging: true,
        );
    }

    public function testShutdownContinuesWhenPhpErrorLogIsDisabled(): void
    {
        $this->assertDispatchFailureOutput("error: Application failed.\n", failLogging: true, disableErrorLog: true);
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
        string $expectedLog,
        bool $failLogging = false,
        bool $disableErrorLog = false,
    ): void {
        $command = [PHP_BINARY, '-d', 'error_log='];
        if ($disableErrorLog) {
            $command[] = '-ddisable_functions=error_log';
        }
        $coverage = CodeCoverage::instance();
        if ($coverage->isActive()) {
            $command[] = '-dpcov.enabled=1';
            $command[] = '-dxdebug.mode=coverage';
        }
        $command[] = __DIR__ . '/fixtures/dispatch-failure.php';
        $command[] = $failLogging ? 'fail-logging' : 'log';
        $coverageFile = null;
        if ($coverage->isActive()) {
            $coverageFile = tempnam(sys_get_temp_dir(), 'yii-coverage-');
            $this->assertIsString($coverageFile);
            $command[] = $coverageFile;
        }

        try {
            $process = proc_open(
                $command,
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
            );
            $this->assertIsResource($process);

            $output = stream_get_contents($pipes[1]);
            $log = stream_get_contents($pipes[2]);
            $exitCode = proc_close($process);

            if ($coverageFile !== null) {
                $lines = json_decode(file_get_contents($coverageFile), true, flags: JSON_THROW_ON_ERROR);
                $coverage->codeCoverage()->append(RawCodeCoverageData::fromXdebugWithoutPathCoverage($lines));
            }
        } finally {
            if ($coverageFile !== null) {
                unlink($coverageFile);
            }
        }

        $this->assertSame(1, $exitCode, $log);
        $this->assertSame(ThrowableRendererInterface::DEFAULT_ERROR_MESSAGE, $output);
        $this->assertSame($expectedLog, $log);
    }
}

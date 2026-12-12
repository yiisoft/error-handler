<?php

declare(strict_types=1);

use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\AbstractLogger;
use SebastianBergmann\CodeCoverage\Driver\Selector;
use SebastianBergmann\CodeCoverage\Filter;
use Yiisoft\ErrorHandler\ErrorHandler;
use Yiisoft\ErrorHandler\Renderer\PlainTextRenderer;

require \dirname(__DIR__, 2) . '/vendor/autoload.php';

$coverageFile = $_SERVER['argv'][2] ?? null;
if ($coverageFile !== null) {
    $filter = new Filter();
    $filter->includeFile(\dirname(__DIR__, 2) . '/src/ErrorHandler.php');
    $driver = (new Selector())->forLineCoverage($filter);
    $driver->start();
    register_shutdown_function(static function () use ($driver, $coverageFile): void {
        file_put_contents($coverageFile, json_encode($driver->stop()->lineCoverage(), \JSON_THROW_ON_ERROR));
    });
}

$dispatcher = new class implements EventDispatcherInterface {
    public function dispatch(object $event): object
    {
        throw new Error('Dispatch failed.');
    }
};

$logger = new class extends AbstractLogger {
    public function log($level, $message, array $context = []): void
    {
        if ($context['throwable'] instanceof Error && ($_SERVER['argv'][1] ?? null) === 'fail-logging') {
            throw new RuntimeException('Logging failed.');
        }
        fwrite(\STDERR, "$level: $message\n");
    }
};

$handler = new ErrorHandler(new PlainTextRenderer(), $logger, $dispatcher);
$handler->register();
throw new RuntimeException('Application failed.');

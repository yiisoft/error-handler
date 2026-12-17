<?php

declare(strict_types=1);

use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\AbstractLogger;
use Yiisoft\ErrorHandler\ErrorHandler;
use Yiisoft\ErrorHandler\Renderer\PlainTextRenderer;
use Yiisoft\ErrorHandler\Tests\Support\PhpSubprocess;

require \dirname(__DIR__, 2) . '/vendor/autoload.php';

PhpSubprocess::startCoverage($_SERVER['argv'][2] ?? null);

$dispatcher = new class implements EventDispatcherInterface {
    public function dispatch(object $event): object
    {
        throw new Error('Dispatch failed.');
    }
};

$logger = new class extends AbstractLogger {
    public function log($level, $message, array $context = []): void
    {
        if ($context['exception'] instanceof Error && ($_SERVER['argv'][1] ?? null) === 'fail-logging') {
            throw new RuntimeException('Logging failed.');
        }
        fwrite(\STDERR, "$level: $message\n");
    }
};

$handler = new ErrorHandler(new PlainTextRenderer(), $logger, $dispatcher);
$handler->register();
echo '{"ok":true}', "\n";
throw new RuntimeException('Application failed.');

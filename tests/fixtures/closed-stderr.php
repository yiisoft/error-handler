<?php

declare(strict_types=1);

use Yiisoft\ErrorHandler\ErrorHandler;
use Yiisoft\ErrorHandler\Renderer\PlainTextRenderer;
use Yiisoft\ErrorHandler\Tests\Support\PhpSubprocess;

require \dirname(__DIR__, 2) . '/vendor/autoload.php';

PhpSubprocess::startCoverage($_SERVER['argv'][1] ?? null);

$handler = new ErrorHandler(new PlainTextRenderer());
$handler->register();
fclose(\STDERR);
throw new RuntimeException('Private exception message.');

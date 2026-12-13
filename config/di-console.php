<?php

declare(strict_types=1);

use Yiisoft\ErrorHandler\Renderer\ConsoleRenderer;
use Yiisoft\ErrorHandler\ThrowableRendererInterface;

return [
    ThrowableRendererInterface::class => ConsoleRenderer::class,
];

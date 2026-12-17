<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler\Tests;

use PHPUnit\Framework\TestCase;
use Yiisoft\Di\Container;
use Yiisoft\Di\ContainerConfig;
use Yiisoft\ErrorHandler\ErrorHandler;
use Yiisoft\ErrorHandler\Renderer\ConsoleRenderer;
use Yiisoft\ErrorHandler\Renderer\HtmlRenderer;
use Yiisoft\ErrorHandler\ThrowableRendererInterface;

use function dirname;

final class ConfigTest extends TestCase
{
    public function testDiConsole(): void
    {
        $container = $this->createContainer('console');
        $this->assertInstanceOf(ConsoleRenderer::class, $container->get(ThrowableRendererInterface::class));
    }

    public function testDiWeb(): void
    {
        $container = $this->createContainer('web');

        $throwableRenderer = $container->get(ThrowableRendererInterface::class);

        $this->assertInstanceOf(HtmlRenderer::class, $throwableRenderer);
    }

    public function testWebContainerResolvesErrorHandlerWithoutLogger(): void
    {
        $container = $this->createContainer('web');

        $this->assertInstanceOf(ErrorHandler::class, $container->get(ErrorHandler::class));
    }

    private function createContainer(?string $postfix = null): Container
    {
        return new Container(
            ContainerConfig::create()->withDefinitions(
                $this->getDiConfig($postfix),
            ),
        );
    }

    private function getDiConfig(?string $postfix = null): array
    {
        return require dirname(__DIR__) . '/config/di' . ($postfix !== null ? '-' . $postfix : '') . '.php';
    }
}

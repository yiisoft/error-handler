<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler\Tests\Exception;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

use function dirname;
use function fclose;
use function getenv;
use function proc_close;
use function proc_open;
use function stream_get_contents;

use const PHP_BINARY;

final class ErrorExceptionTest extends TestCase
{
    public static function xdebugModes(): array
    {
        return [
            'develop disabled by environment' => ['develop', 'off', 'createException'],
            'develop enabled by environment' => ['off', 'develop', '__construct'],
            'without xdebug_info, environment enables develop' => ['off', 'coverage,develop', '__construct', true],
            'without xdebug_info, environment disables develop' => ['develop', 'off', 'createException', true],
            'without xdebug_info or override, use INI' => ['develop', '', '__construct', true],
        ];
    }

    #[RequiresPhpExtension('xdebug', '>= 3.1')]
    #[DataProvider('xdebugModes')]
    public function testXdebugModeOverride(
        string $iniMode,
        string $environmentMode,
        string $firstFrame,
        bool $disableInfo = false,
    ): void {
        // Xdebug reads XDEBUG_MODE only at PHP startup.
        $code = <<<'PHP'
            require 'vendor/autoload.php';

            function createException(): Throwable
            {
                return new Yiisoft\ErrorHandler\Exception\ErrorException('test', 0, E_WARNING, __FILE__, __LINE__, null, []);
            }

            echo createException()->getTrace()[0]['function'] ?? 'empty trace';
            PHP;

        $command = [PHP_BINARY, '-d', "xdebug.mode=$iniMode"];
        if ($disableInfo) {
            $command[] = '-d';
            $command[] = 'disable_functions=xdebug_info';
        }

        $process = proc_open(
            [...$command, '-r', $code],
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $pipes,
            dirname(__DIR__, 2),
            ['XDEBUG_MODE' => $environmentMode] + getenv(),
        );
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $this->assertSame(0, proc_close($process), $output);
        $this->assertSame($firstFrame, $output);
    }
}

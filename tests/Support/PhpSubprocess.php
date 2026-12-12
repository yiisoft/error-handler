<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler\Tests\Support;

use PHPUnit\Runner\CodeCoverage;
use RuntimeException;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\Driver\Selector;
use SebastianBergmann\CodeCoverage\Filter;

use function dirname;
use function file_get_contents;
use function file_put_contents;
use function json_decode;
use function json_encode;
use function proc_close;
use function proc_open;
use function register_shutdown_function;
use function stream_get_contents;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

use const JSON_THROW_ON_ERROR;
use const PHP_BINARY;

final class PhpSubprocess
{
    /**
     * When PHPUnit collects coverage, the fixture receives the coverage file as its last argument.
     *
     * @param list<string> $arguments
     * @param list<string> $options
     * @return array{int, string, string} Exit code, standard output and standard error.
     */
    public static function run(string $fixture, array $arguments, array $options): array
    {
        $coverage = CodeCoverage::instance();
        if (!$coverage->isActive()) {
            return self::execute([PHP_BINARY, ...$options, $fixture, ...$arguments]);
        }

        $file = tempnam(sys_get_temp_dir(), 'yii-coverage-');
        if ($file === false) {
            throw new RuntimeException('Could not create a coverage file.');
        }

        try {
            $result = self::execute([
                PHP_BINARY, ...$options, '-dpcov.enabled=1', '-dxdebug.mode=coverage', $fixture, ...$arguments, $file,
            ]);
            $lines = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            $coverage->codeCoverage()->append(RawCodeCoverageData::fromXdebugWithoutPathCoverage($lines));
            return $result;
        } finally {
            unlink($file);
        }
    }

    public static function startCoverage(?string $file): void
    {
        if ($file === null) {
            return;
        }

        $filter = new Filter();
        $filter->includeDirectory(dirname(__DIR__, 2) . '/src');
        $driver = (new Selector())->forLineCoverage($filter);
        $driver->start();
        register_shutdown_function(static function () use ($driver, $file): void {
            file_put_contents($file, json_encode($driver->stop()->lineCoverage(), JSON_THROW_ON_ERROR));
        });
    }

    /**
     * @param list<string> $command
     * @return array{int, string, string}
     */
    private static function execute(array $command): array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if ($process === false) {
            throw new RuntimeException('Could not start the PHP subprocess.');
        }

        $output = stream_get_contents($pipes[1]);
        $log = stream_get_contents($pipes[2]);
        return [proc_close($process), $output, $log];
    }
}

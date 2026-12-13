<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler\Renderer;

use Psr\Http\Message\ServerRequestInterface;
use Throwable;
use Yiisoft\ErrorHandler\CompositeException;
use Yiisoft\ErrorHandler\ErrorData;
use Yiisoft\ErrorHandler\Renderer\Internal\ConsoleMarkdown;
use Yiisoft\ErrorHandler\Renderer\Internal\ThrowableDescription;
use Yiisoft\ErrorHandler\ThrowableRendererInterface;
use Yiisoft\FriendlyException\FriendlyExceptionInterface;

use function defined;
use function function_exists;
use function getenv;
use function implode;
use function mb_scrub;
use function preg_replace;
use function sprintf;
use function stream_isatty;
use function trim;

use const STDOUT;

/**
 * Formats errors for a terminal or redirected console output.
 */
final class ConsoleRenderer implements ThrowableRendererInterface
{
    private readonly bool $colors;

    /**
     * @param bool|null $colors Enable ANSI colors. By default, detect an interactive standard output.
     */
    public function __construct(?bool $colors = null)
    {
        $this->colors = $colors ?? (
            defined('STDOUT') && function_exists('stream_isatty') && stream_isatty(STDOUT)
            && (string) getenv('NO_COLOR') === '' && getenv('TERM') !== 'dumb'
        );
    }

    public function render(Throwable $t, ?ServerRequestInterface $request = null): ErrorData
    {
        return new ErrorData($this->error(self::DEFAULT_ERROR_MESSAGE) . "\n");
    }

    public function renderVerbose(Throwable $t, ?ServerRequestInterface $request = null): ErrorData
    {
        $display = $t instanceof CompositeException ? $t->getFirstException() : $t;
        $name = $display::class;
        if ($display instanceof FriendlyExceptionInterface) {
            $name = $display->getName() . ' (' . $name . ')';
        }

        $lines = [
            self::clean($name . ' (Code #' . $display->getCode() . ')'),
            $this->error($display->getMessage()),
            self::clean(sprintf('In %s on line %d', $display->getFile(), $display->getLine())),
        ];

        $description = ThrowableDescription::get($display);
        if ($description !== null && trim($description) !== '') {
            $lines[] = '';
            $lines[] = $this->heading($display instanceof FriendlyExceptionInterface ? 'Solution' : 'Description');
            $lines[] = self::clean((new ConsoleMarkdown())->render($description));
        }

        $previous = [$display->getPrevious()];
        if ($t instanceof CompositeException) {
            $previous = [...$previous, ...$t->getPreviousExceptions()];
        }
        foreach ($previous as $exception) {
            for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
                $lines[] = '';
                $lines[] = $this->heading('Previous exception');
                $lines[] = self::clean($cause::class . ' — ' . $cause->getMessage());
                $lines[] = self::clean(sprintf('In %s on line %d', $cause->getFile(), $cause->getLine()));
            }
        }

        $lines[] = '';
        $lines[] = $this->heading('Stack trace');
        $lines[] = self::clean($display->getTraceAsString());

        return new ErrorData(implode("\n", $lines) . "\n");
    }

    private function error(string $message): string
    {
        $text = ' [ERROR] ' . self::clean($message) . ' ';
        return $this->colors ? "\033[37;41m$text\033[0m" : trim($text);
    }

    private function heading(string $text): string
    {
        return $this->colors ? "\033[1;33m$text\033[0m" : $text;
    }

    private static function clean(string $text): string
    {
        // Keep tabs and line breaks but discard terminal control sequences from exception data.
        return preg_replace('/[\x00-\x08\x0B-\x1F\x7F-\x{9F}]/u', '', mb_scrub($text, 'UTF-8')) ?? '';
    }
}

<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler\Renderer;

use Psr\Http\Message\ServerRequestInterface;
use Throwable;
use Yiisoft\ErrorHandler\CompositeException;
use Yiisoft\ErrorHandler\ErrorData;
use Yiisoft\ErrorHandler\Renderer\Internal\ConsoleMarkdown;
use Yiisoft\ErrorHandler\Renderer\Internal\SolutionRenderer;
use Yiisoft\ErrorHandler\Renderer\Internal\ThrowableDescription;
use Yiisoft\ErrorHandler\SolutionProviderInterface;
use Yiisoft\ErrorHandler\ThrowableRendererInterface;
use Yiisoft\FriendlyException\FriendlyExceptionInterface;

use function count;
use function defined;
use function function_exists;
use function getenv;
use function implode;
use function mb_scrub;
use function preg_replace;
use function spl_object_id;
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
    private readonly SolutionRenderer $solutionRenderer;

    /**
     * @param bool|null $colors Enable ANSI colors. By default, detect an interactive standard output.
     * @param SolutionProviderInterface[] $solutionProviders Additional solutions for verbose output, in display order.
     */
    public function __construct(
        ?bool $colors = null,
        array $solutionProviders = [],
    ) {
        $this->solutionRenderer = SolutionRenderer::fromProviders($solutionProviders);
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
            self::formatLocation($display),
        ];

        $solutions = [];
        $markdown = ThrowableDescription::get($display);
        $description = $markdown === null ? '' : self::renderMarkdown($markdown);
        if (trim($description) !== '') {
            if ($display instanceof FriendlyExceptionInterface) {
                $solutions[] = $description;
            } else {
                $lines[] = '';
                $lines[] = $this->heading('Description');
                $lines[] = $description;
            }
        }

        foreach ($this->solutionRenderer->render($display, self::renderMarkdown(...)) as $solution) {
            $solutions[] = $solution;
        }
        if ($solutions !== []) {
            $lines[] = '';
            $lines[] = $this->heading(count($solutions) === 1 ? 'Solution' : 'Solutions');
            $lines[] = implode("\n\n", $solutions);
        }

        $previous = [$display->getPrevious()];
        if ($t instanceof CompositeException) {
            $previous = [...$previous, ...$t->getPreviousExceptions()];
        }
        $seen = [spl_object_id($display) => true];
        foreach ($previous as $exception) {
            for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
                $id = spl_object_id($cause);
                if (isset($seen[$id])) {
                    break;
                }
                $seen[$id] = true;

                $lines[] = '';
                $lines[] = $this->heading('Previous exception');
                $lines[] = self::clean($cause::class . ' — ' . $cause->getMessage());
                $lines[] = self::formatLocation($cause);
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

    private static function formatLocation(Throwable $throwable): string
    {
        return self::clean(sprintf('In %s on line %d', $throwable->getFile(), $throwable->getLine()));
    }

    private static function renderMarkdown(string $markdown): string
    {
        return self::clean((new ConsoleMarkdown())->render($markdown));
    }

    private static function clean(string $text): string
    {
        // Keep tabs and line breaks but discard terminal control sequences from exception data.
        return preg_replace('/[\x00-\x08\x0B-\x1F\x7F-\x{9F}]/u', '', mb_scrub($text, 'UTF-8')) ?? '';
    }
}

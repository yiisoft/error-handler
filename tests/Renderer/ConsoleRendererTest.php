<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler\Tests\Renderer;

use HttpSoft\Message\Uri;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TypeError;
use Yiisoft\ErrorHandler\CompositeException;
use Yiisoft\ErrorHandler\Exception\InvalidResponseException;
use Yiisoft\ErrorHandler\Renderer\ConsoleRenderer;
use Yiisoft\ErrorHandler\SolutionProviderInterface;
use Yiisoft\ErrorHandler\Tests\Support\FailingNameException;
use Yiisoft\ErrorHandler\Tests\Support\FailingSolutionException;
use Yiisoft\ErrorHandler\Tests\Support\TestDocBlockException;
use Yiisoft\ErrorHandler\Tests\Support\TestSolutionProvider;
use Yiisoft\FriendlyException\FriendlyExceptionInterface;

final class ConsoleRendererTest extends TestCase
{
    public function testProductionHidesDetails(): void
    {
        $exception = new TestDocBlockException('private');
        $this->assertSame(
            "[ERROR] An internal server error occurred.\n",
            (string) (new ConsoleRenderer(false))->render($exception),
        );
    }

    public function testProductionSkipsSolutionProviders(): void
    {
        $provider = $this->createMock(SolutionProviderInterface::class);
        $provider->expects($this->never())->method('getSolution');

        $renderer = new ConsoleRenderer(solutionProviders: [$provider]);
        $renderer->render(new RuntimeException());
    }

    public function testRejectsCallableWithoutSolutionProviderInterface(): void
    {
        $this->expectException(TypeError::class);

        new ConsoleRenderer(solutionProviders: [static fn(): string => 'Legacy provider']);
    }

    public function testHardBreaksUseOneNewline(): void
    {
        $renderer = new ConsoleRenderer(false, [
            new TestSolutionProvider("First  \nSecond\n\nNext paragraph"),
        ]);

        $text = (string) $renderer->renderVerbose(new RuntimeException());

        $this->assertStringContainsString("Solution\nFirst\nSecond\n\nNext paragraph", $text);
    }

    public function testEmptyRenderedSolutionsHaveNoHeading(): void
    {
        $exception = new class extends RuntimeException implements FriendlyExceptionInterface {
            public function getName(): string
            {
                return 'Invalid setup';
            }

            public function getSolution(): string
            {
                return '[unused]: https://example.com';
            }
        };
        $renderer = new ConsoleRenderer(false, [
            new TestSolutionProvider('![](https://example.com/image.png)'),
            new TestSolutionProvider("\033"),
        ]);

        $this->assertStringNotContainsString("\nSolution", (string) $renderer->renderVerbose($exception));
    }

    public function testFailedFriendlyNamePreservesErrorAndSolutions(): void
    {
        $renderer = new ConsoleRenderer(solutionProviders: [new TestSolutionProvider('Check the configuration file.')]);
        $exception = new FailingNameException('Invalid configuration');

        $result = (string) $renderer->renderVerbose($exception);

        $this->assertStringStartsWith(FailingNameException::class . ' (Code #0)', $result);
        $this->assertStringContainsString('Invalid configuration', $result);
        $this->assertStringContainsString('Set the database host.', $result);
        $this->assertStringContainsString('Check the configuration file.', $result);
    }

    public function testFailedFriendlySolutionPreservesErrorAndProviderSuggestions(): void
    {
        $renderer = new ConsoleRenderer(solutionProviders: [new TestSolutionProvider('Check the configuration file.')]);

        $result = (string) $renderer->renderVerbose(new FailingSolutionException('Invalid configuration'));

        $this->assertStringContainsString('Invalid configuration', $result);
        $this->assertStringContainsString('Check the configuration file.', $result);
    }

    public function testCompositeShowsSharedCausesOnceByIdentity(): void
    {
        $shared = new RuntimeException('Same message');
        $first = new RuntimeException('First', previous: $shared);
        $exception = new CompositeException(
            $first,
            $shared,
            new RuntimeException('Second', previous: $shared),
            new RuntimeException('Same message'),
            $first,
        );

        $text = (string) (new ConsoleRenderer(false))->renderVerbose($exception);

        $this->assertSame(2, substr_count($text, 'RuntimeException — Same message'));
        $this->assertSame(1, substr_count($text, 'RuntimeException — Second'));
        $this->assertStringNotContainsString('RuntimeException — First', $text);
    }

    public function testAdditionalSolutionsUseTheDisplayedExceptionAndPreserveOrder(): void
    {
        $first = new TestDocBlockException('Invalid configuration');
        $failedProvider = $this->createStub(SolutionProviderInterface::class);
        $failedProvider->method('getSolution')->willThrowException(new RuntimeException('Provider failed'));
        $renderer = new ConsoleRenderer(colors: false, solutionProviders: [
            new TestSolutionProvider("**Check** `config.php`.\033", $first),
            new TestSolutionProvider(null),
            new TestSolutionProvider('  '),
            $failedProvider,
            new TestSolutionProvider(new Uri('https://example.com/help')),
        ]);

        $text = (string) $renderer->renderVerbose(new CompositeException($first, new RuntimeException()));

        $this->assertStringContainsString(
            "More details with Yii Framework (https://www.yiiframework.com).\n\n"
            . "Solutions\nCheck config.php.\n\nhttps://example.com/help\n\nPrevious exception",
            $text,
        );
        $this->assertStringNotContainsString("\033", $text);
    }

    public function testAdditionalSolutionFollowsFriendlySolution(): void
    {
        $exception = new InvalidResponseException(RuntimeException::class, 'int', new RuntimeException());
        $renderer = new ConsoleRenderer(false, solutionProviders: [
            new TestSolutionProvider('See [the guide](https://example.com).'),
        ]);

        $text = (string) $renderer->renderVerbose($exception);

        $this->assertStringContainsString("Solutions\nFind the matching entry", $text);
        $this->assertStringContainsString("\n\nSee the guide (https://example.com).\n\nPrevious exception", $text);
    }

    public function testVerboseFriendlyException(): void
    {
        $cause = new RuntimeException('Original failure');
        $exception = new InvalidResponseException(RuntimeException::class, 'int', $cause);
        $text = (string) (new ConsoleRenderer(false))->renderVerbose($exception);

        $this->assertStringContainsString($exception->getName(), $text);
        $this->assertStringContainsString(InvalidResponseException::class, $text);
        $this->assertStringContainsString('[ERROR] ' . $exception->getMessage(), $text);
        $this->assertStringContainsString("In {$exception->getFile()} on line {$exception->getLine()}", $text);
        $this->assertStringContainsString("Solution\nFind the matching entry", $text);
        $this->assertStringContainsString('    [\DomainException::class => 400]', $text);
        $this->assertStringContainsString("Previous exception\nRuntimeException — Original failure", $text);
        $this->assertStringContainsString("Stack trace\n" . $exception->getTraceAsString(), $text);
        $this->assertStringNotContainsString('```', $text);
        $this->assertStringNotContainsString("\033", $text);
    }

    public function testCompositeUsesFirstExceptionAndShowsRelatedErrors(): void
    {
        $cause = new RuntimeException('Underlying failure');
        $exception = new CompositeException(
            new TestDocBlockException('First', 42),
            new RuntimeException('Second', previous: $cause),
        );
        $text = (string) (new ConsoleRenderer(false))->renderVerbose($exception);

        $this->assertStringContainsString(TestDocBlockException::class . " (Code #42)\n[ERROR] First", $text);
        $this->assertStringContainsString("Description\nTest summary with RuntimeException.", $text);
        $this->assertStringContainsString('Yii Framework (https://www.yiiframework.com)', $text);
        $this->assertStringContainsString('RuntimeException — Second', $text);
        $this->assertStringContainsString('RuntimeException — Underlying failure', $text);
        $this->assertStringContainsString("In {$cause->getFile()} on line {$cause->getLine()}", $text);
    }

    public function testColorsAreAppliedOnlyByTheRenderer(): void
    {
        $exception = new RuntimeException("Oops\033[31m!\r\x07\u{009B}", 1);
        $plain = (string) (new ConsoleRenderer(false))->renderVerbose($exception);
        $colored = (string) (new ConsoleRenderer(true))->renderVerbose($exception);

        $this->assertStringContainsString("[ERROR] Oops[31m!\n", $plain);
        $this->assertStringContainsString("\033[37;41m [ERROR] Oops[31m! \033[0m", $colored);
        $this->assertStringContainsString("\033[1;33mStack trace\033[0m", $colored);
        $this->assertStringNotContainsString('Solution', $plain);
    }

    public function testMarkdownLayoutAndControlCharacters(): void
    {
        $exception = new class extends RuntimeException implements FriendlyExceptionInterface {
            public function getName(): string
            {
                return 'Invalid setup';
            }

            public function getSolution(): string
            {
                return "\033[2J" . <<<'MD'
                    **Try** `setup` or [read the docs](https://example.com).

                    - first
                    - second

                    1. one
                    2. two

                    > Save changes.

                    | Key | Value |
                    | --- | --- |
                    | active | yes |

                    ![Example](https://example.com/image.png)

                    ---

                    ```php
                    echo "<sample>";
                    ```
                    MD;
            }
        };
        $text = (string) (new ConsoleRenderer(false))->renderVerbose($exception);

        $this->assertStringNotContainsString("\033", $text);
        $this->assertStringContainsString('[2JTry setup or read the docs (https://example.com).', $text);
        $this->assertStringContainsString("- first\n- second\n\n1. one\n2. two", $text);
        $this->assertStringContainsString("> Save changes.\n\nKey | Value\nactive | yes", $text);
        $this->assertStringContainsString("Example\n\n---\n\n    echo \"<sample>\";", $text);
    }
}

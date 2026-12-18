<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler\Tests\Renderer;

use Exception;
use HttpSoft\Message\Uri;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use ReflectionClass;
use ReflectionObject;
use RuntimeException;
use TypeError;
use Yiisoft\ErrorHandler\CompositeException;
use Yiisoft\ErrorHandler\Exception\ErrorException;
use Yiisoft\ErrorHandler\Exception\InvalidResponseException;
use Yiisoft\ErrorHandler\Renderer\HtmlRenderer;
use Yiisoft\ErrorHandler\SolutionProviderInterface;
use Yiisoft\ErrorHandler\Tests\Support\FailingNameException;
use Yiisoft\ErrorHandler\Tests\Support\FailingSolutionException;
use Yiisoft\ErrorHandler\Tests\Support\TestDocBlockException;
use Yiisoft\ErrorHandler\Tests\Support\TestSolutionProvider;
use Yiisoft\ErrorHandler\Tests\Support\TestEmptyDescriptionDocBlockException;
use Yiisoft\ErrorHandler\Tests\Support\TestExceptionWithoutDocBlock;
use Yiisoft\ErrorHandler\Tests\Support\TestHelper;
use Yiisoft\ErrorHandler\Tests\Support\TestInlineCodeDocBlockException;
use Yiisoft\ErrorHandler\Tests\Support\TestLeadingMarkdownLinkDocBlockException;
use Yiisoft\ErrorHandler\Tests\Support\TestOwaspFilterEvasionDocBlockException;
use Yiisoft\ErrorHandler\Tests\Support\TestParenthesizedMarkdownDocBlockException;
use Yiisoft\ErrorHandler\Tests\Support\TestQueryStringDocBlockException;
use Yiisoft\ErrorHandler\Tests\Support\TestUnsafeDocBlockException;
use Yiisoft\ErrorHandler\Tests\Support\TestUnsafeMarkdownDocBlockException;

use function array_slice;
use function dirname;
use function explode;
use function file_exists;
use function file_put_contents;
use function fopen;
use function spl_autoload_register;
use function spl_autoload_unregister;
use function sprintf;
use function unlink;

use const DIRECTORY_SEPARATOR;
use const PHP_VERSION_ID;
use const E_WARNING;

final class HtmlRendererTest extends TestCase
{
    private const CUSTOM_SETTING = [
        'verboseTemplate' => __DIR__ . '/test-template-verbose.php',
        'template' => __DIR__ . '/test-template-non-verbose.php',
    ];

    protected function tearDown(): void
    {
        foreach (self::CUSTOM_SETTING as $template) {
            if (file_exists($template)) {
                unlink($template);
            }
        }
    }

    public function testNonVerboseOutput(): void
    {
        $renderer = new HtmlRenderer();
        $exceptionMessage = 'exception-test-message';
        $exception = new RuntimeException($exceptionMessage);
        $errorData = $renderer->render($exception, $this->createServerRequestMock());

        $this->assertStringContainsString('<html', (string) $errorData);
        $this->assertStringNotContainsString(RuntimeException::class, (string) $errorData);
        $this->assertStringNotContainsString($exceptionMessage, (string) $errorData);
    }

    public function testVerboseOutput(): void
    {
        $renderer = new HtmlRenderer();
        $exceptionMessage = 'exception-test-message';
        $exception = new RuntimeException($exceptionMessage);
        $errorData = $renderer->renderVerbose($exception, $this->createServerRequestMock());

        $this->assertStringContainsString('<html', (string) $errorData);
        $this->assertStringContainsString(RuntimeException::class, (string) $errorData);
        $this->assertStringContainsString($exceptionMessage, (string) $errorData);
        $this->assertStringContainsString('<div class="footer">', (string) $errorData);
    }

    public function testVerboseCssFollowsBuiltInStyles(): void
    {
        $renderer = new HtmlRenderer(verboseCssFile: __DIR__ . '/../Support/verbose.css');

        $html = (string) $renderer->renderVerbose(new RuntimeException());

        $this->assertMatchesRegularExpression(
            '~<style>.*--page-bg-color: #fff;.*--page-bg-color: ivory; \}\s*</style>~s',
            $html,
        );
        $this->assertStringContainsString('<div class="footer">', $html);
    }

    public function testVerboseFooterTemplateHasAccessToPageContext(): void
    {
        $renderer = new HtmlRenderer(verboseFooterTemplate: __DIR__ . '/../Support/footer.php');

        $html = (string) $renderer->renderVerbose(new RuntimeException('<error>'), $this->createServerRequestMock());

        $this->assertStringContainsString('<footer>GET &lt;error&gt;</footer>', $html);
        $this->assertStringNotContainsString('<div class="footer">', $html);
        $this->assertStringContainsString('hljs.highlightElement(codeBlocks[i]);', $html);
    }

    public function testMissingVerboseFilesKeepBuiltInPage(): void
    {
        $renderer = new HtmlRenderer(
            verboseCssFile: __DIR__ . '/missing.css',
            verboseFooterTemplate: __DIR__ . '/missing.php',
        );

        $html = (string) $renderer->renderVerbose(new RuntimeException('Original error'));

        $this->assertStringContainsString('Original error', $html);
        $this->assertStringContainsString('--page-bg-color: #fff;', $html);
        $this->assertStringContainsString('<div class="footer">', $html);
    }

    public function testVerboseFilesIgnoreStreamWrappers(): void
    {
        $renderer = new HtmlRenderer(
            verboseCssFile: 'file://' . __DIR__ . '/../Support/verbose.css',
            verboseFooterTemplate: 'file://' . __DIR__ . '/../Support/footer.php',
        );

        $html = (string) $renderer->renderVerbose(new RuntimeException());

        [$head] = explode('</head>', $html, 2);
        $this->assertStringNotContainsString('--page-bg-color: ivory;', $head);
        $this->assertStringContainsString('<div class="footer">', $html);
    }

    public function testFailingVerboseFooterDiscardsPartialOutput(): void
    {
        $path = self::CUSTOM_SETTING['verboseTemplate'];
        $this->createTestTemplate($path, '<footer>Incomplete<?php throw $throwable;');
        $renderer = new HtmlRenderer(
            verboseCssFile: __DIR__ . '/../Support/verbose.css',
            verboseFooterTemplate: $path,
        );

        $html = (string) $renderer->renderVerbose(new RuntimeException('Original error'));

        $this->assertStringContainsString('Original error', $html);
        $this->assertStringContainsString('--page-bg-color: ivory;', $html);
        $this->assertStringNotContainsString('<footer>Incomplete', $html);
        $this->assertStringContainsString('<div class="footer">', $html);
    }

    public function testProductionPageIgnoresVerboseCustomization(): void
    {
        $renderer = new HtmlRenderer(
            verboseCssFile: __DIR__ . '/../Support/verbose.css',
            verboseFooterTemplate: __DIR__ . '/../Support/footer.php',
        );

        $html = (string) $renderer->render(new RuntimeException());

        $this->assertStringNotContainsString('--page-bg-color: ivory;', $html);
        $this->assertStringNotContainsString('<footer>', $html);
        $this->assertStringContainsString('<div class="version">', $html);
    }

    public function testFailedFriendlyNamePreservesErrorAndSolutions(): void
    {
        $renderer = new HtmlRenderer(solutionProviders: [new TestSolutionProvider('Check the configuration file.')]);
        $exception = new FailingNameException('Invalid configuration');

        $result = (string) $renderer->renderVerbose($exception);

        $this->assertSame(FailingNameException::class, $renderer->getThrowableName($exception));
        $this->assertStringContainsString('<span>' . FailingNameException::class . '</span>', $result);
        $this->assertStringContainsString('Invalid configuration', $result);
        $this->assertStringContainsString('Set the database host.', $result);
        $this->assertStringContainsString('Check the configuration file.', $result);
    }

    public function testFailedFriendlySolutionPreservesErrorAndProviderSuggestions(): void
    {
        $renderer = new HtmlRenderer(solutionProviders: [new TestSolutionProvider('Check the configuration file.')]);

        $result = (string) $renderer->renderVerbose(new FailingSolutionException('Invalid configuration'));

        $this->assertStringContainsString('Invalid configuration', $result);
        $this->assertStringContainsString('Check the configuration file.', $result);
    }

    public function testEmptyImageDoesNotCreateAnEmptySolution(): void
    {
        $renderer = new HtmlRenderer(solutionProviders: [
            new TestSolutionProvider('![](https://example.com/image.png)'),
            new TestSolutionProvider('**0**'),
        ]);

        $html = (string) $renderer->renderVerbose(new RuntimeException());

        $this->assertSame(1, substr_count($html, '<div class="exception-description">'));
        $this->assertStringContainsString('<strong>0</strong>', $html);
    }

    public function testAdditionalSolutionsFollowTheFriendlySolutionInProviderOrder(): void
    {
        $exception = new InvalidResponseException(RuntimeException::class, 'int', new RuntimeException());
        $renderer = new HtmlRenderer(solutionProviders: [
            new TestSolutionProvider('Check **configuration**.', $exception),
            new TestSolutionProvider(null),
            new TestSolutionProvider('  '),
            new TestSolutionProvider('[unused]: https://example.com'),
            new TestSolutionProvider(new Uri('https://example.com/help')),
        ]);

        $result = (string) $renderer->renderVerbose(new CompositeException($exception, new RuntimeException()));

        $this->assertSame(3, substr_count($result, '<div class="exception-description">'));
        $this->assertMatchesRegularExpression(
            '~Find the matching entry.*Check <strong>configuration</strong>.*https://example.com/help~s',
            $result,
        );
    }

    public function testFailedProviderPreservesDescriptionAndLaterSolutions(): void
    {
        $failedProvider = $this->createStub(SolutionProviderInterface::class);
        $failedProvider->method('getSolution')->willThrowException(new RuntimeException('Provider failed'));
        $renderer = new HtmlRenderer(solutionProviders: [
            $failedProvider,
            new TestSolutionProvider('Try `composer install`.'),
        ]);

        $result = (string) $renderer->renderVerbose(new TestDocBlockException());

        $this->assertStringContainsString('Test summary with <code>RuntimeException</code>.', $result);
        $this->assertStringContainsString('Try <code>composer install</code>.', $result);
    }

    public function testNonVerboseOutputSkipsSolutionProviders(): void
    {
        $provider = $this->createMock(SolutionProviderInterface::class);
        $provider->expects($this->never())->method('getSolution');

        $renderer = new HtmlRenderer(solutionProviders: [$provider]);
        $renderer->render(new RuntimeException());
    }

    public function testRejectsCallableWithoutSolutionProviderInterface(): void
    {
        $this->expectException(TypeError::class);

        new HtmlRenderer(solutionProviders: [static fn(): string => 'Legacy provider']);
    }

    public function testVerboseOutputRendersThrowableDescriptionFromDocComment(): void
    {
        $renderer = new HtmlRenderer();
        $exception = new TestDocBlockException('exception-test-message');

        $errorData = $renderer->renderVerbose($exception, $this->createServerRequestMock());
        $result = (string) $errorData;

        $this->assertStringContainsString('<div class="exception-description">', $result);
        $this->assertStringContainsString('Test summary with <code>RuntimeException</code>.', $result);
        $this->assertStringContainsString(
            '<a href="https://www.yiiframework.com">Yii Framework</a>',
            $result,
        );
    }

    public function testVerboseOutputDoesNotRenderThrowableDescriptionWhenNoDocComment(): void
    {
        $renderer = new HtmlRenderer();
        $exception = new TestExceptionWithoutDocBlock('exception-test-message');

        $errorData = $renderer->renderVerbose($exception, $this->createServerRequestMock());

        $this->assertStringNotContainsString('<div class="exception-description">', (string) $errorData);
    }

    public function testVerboseOutputDoesNotRenderThrowableDescriptionWhenDocCommentHasNoDescription(): void
    {
        $renderer = new HtmlRenderer();
        $exception = new TestEmptyDescriptionDocBlockException('exception-test-message');

        $errorData = $renderer->renderVerbose($exception, $this->createServerRequestMock());

        $this->assertStringNotContainsString('<div class="exception-description">', (string) $errorData);
    }

    public function testVerboseOutputUsesFirstExceptionFromCompositeException(): void
    {
        $renderer = new HtmlRenderer();
        $first = new TestDocBlockException('first-message');
        $second = new RuntimeException('second-message');
        $exception = new CompositeException($first, $second);

        $errorData = $renderer->renderVerbose($exception, $this->createServerRequestMock());
        $result = (string) $errorData;

        $this->assertStringContainsString(TestDocBlockException::class, $result);
        $this->assertStringContainsString('first-message', $result);
        $this->assertStringContainsString('Test summary with <code>RuntimeException</code>.', $result);
    }

    public function testMarkdownEscapesRawHtmlAndRestrictsLinks(): void
    {
        $html = (new HtmlRenderer())->parseMarkdown(<<<'MD'
            **Check** [docs](https://example.com/?q=a&lang=en).

            <img src="example" onerror="bad()">
            <a href="https://example.com" onclick="bad()">link</a>

            [Unsafe](javascript:bad(1)) and [reference][ref].

            [ref]: data:text/html,example

            ![<b>Remote image</b> & text](https://example.com/image.png)

            ```php
            echo "<sample>";
            ```
            MD);

        $this->assertStringContainsString('<strong>Check</strong>', $html);
        $this->assertStringContainsString('<a href="https://example.com/?q=a&amp;lang=en">docs</a>', $html);
        $this->assertSame(1, substr_count($html, '<a '));
        $this->assertStringContainsString('&lt;img src="example" onerror="bad()"&gt;', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('Unsafe (<code>javascript:bad(1)</code>)', $html);
        $this->assertStringContainsString('reference (<code>data:text/html,example</code>)', $html);
        $this->assertStringContainsString('&lt;b&gt;Remote image&lt;/b&gt; &amp; text', $html);
        $this->assertStringContainsString('<code class="language-php">echo "&lt;sample&gt;";</code>', $html);
    }

    public function testVerboseOutputEscapesUnsafeThrowableDescriptionLinks(): void
    {
        $renderer = new HtmlRenderer();
        $exception = new TestUnsafeDocBlockException('exception-test-message');

        $errorData = $renderer->renderVerbose($exception, $this->createServerRequestMock());
        $result = (string) $errorData;
        preg_match('/<div class="exception-description">(.*?)<\/div>/s', $result, $matches);
        $description = $matches[1] ?? '';

        $this->assertStringNotContainsString('<a href="javascript:alert(1)"', $result);
        $this->assertNotSame('', $description);
        $this->assertStringNotContainsString('<img', $description);
        $this->assertStringContainsString(
            '&lt;img src="x" onerror="alert(1)"&gt;',
            $description,
        );
        $this->assertStringContainsString('Click me (<code>javascript:alert(1)</code>)', $result);
        $this->assertStringContainsString(
            '<a href="https://www.yiiframework.com">Safe link</a>',
            $result,
        );
    }

    public function testVerboseOutputEscapesUnsafeThrowableDescriptionMarkdownPayloads(): void
    {
        $renderer = new HtmlRenderer();
        $exception = new TestUnsafeMarkdownDocBlockException('exception-test-message');

        $errorData = $renderer->renderVerbose($exception, $this->createServerRequestMock());
        $result = (string) $errorData;
        preg_match('/<div class="exception-description">(.*?)<\/div>/s', $result, $matches);
        $description = $matches[1] ?? '';

        $this->assertNotSame('', $description);
        $this->assertStringNotContainsString('<a href="javascript:alert(document.domain)"', $description);
        $this->assertStringNotContainsString('<a href="javascript:alert(\'html-link\')"', $description);
        $this->assertStringNotContainsString('<img', $description);
        $this->assertStringNotContainsString('<svg', $description);
        $this->assertStringContainsString('Click me (<code>javascript:alert(document.domain)</code>)', $description);
        $this->assertStringContainsString('<p>Image payload</p>', $description);
        $this->assertStringContainsString(
            '&lt;a href="javascript:alert(\'html-link\')"&gt;Raw HTML link&lt;/a&gt;',
            $description,
        );
        $this->assertStringContainsString(
            '&lt;svg onload="alert(\'svg\')"&gt;&lt;/svg&gt;',
            $description,
        );
    }

    public function testVerboseOutputEscapesNonHttpSchemesInThrowableDescriptionMarkdownLinks(): void
    {
        $renderer = new HtmlRenderer();
        $exception = new TestUnsafeMarkdownDocBlockException('exception-test-message');

        $errorData = $renderer->renderVerbose($exception, $this->createServerRequestMock());
        $result = (string) $errorData;
        preg_match('/<div class="exception-description">(.*?)<\/div>/s', $result, $matches);
        $description = $matches[1] ?? '';

        $this->assertNotSame('', $description);
        $this->assertStringContainsString('Encoded payload (<code>JaVaScRiPt:alert(1)</code>)', $description);
        $this->assertStringContainsString(
            'Data URL (<code>data:text/html,&lt;script&gt;alert(1)&lt;/script&gt;</code>)',
            $description,
        );
        $this->assertStringContainsString(
            '<a href="https://www.yiiframework.com">Safe link</a>',
            $description,
        );
    }

    public function testVerboseOutputEscapesOwaspFilterEvasionThrowableDescriptionPayloads(): void
    {
        $renderer = new HtmlRenderer();
        $exception = new TestOwaspFilterEvasionDocBlockException('exception-test-message');

        $errorData = $renderer->renderVerbose($exception, $this->createServerRequestMock());
        $result = (string) $errorData;
        preg_match('/<div class="exception-description">(.*?)<\/div>/s', $result, $matches);
        $description = $matches[1] ?? '';

        $this->assertNotSame('', $description);
        $this->assertStringNotContainsString('<a href=', $description);
        $this->assertStringNotContainsString('<img', $description);
        $this->assertStringContainsString(
            '&lt;a href="&amp;#0000106&amp;#0000097&amp;#0000118',
            $description,
        );
        $this->assertStringContainsString(
            '&lt;a href="jav&amp;#x09;ascript:alert(\'XSS\');"&gt;Encoded tab payload&lt;/a&gt;',
            $description,
        );
        $this->assertStringContainsString(
            '&lt;img src= onmouseover="alert(\'xss\')"&gt;',
            $description,
        );
        $this->assertStringContainsString(
            '&lt;img onmouseover="alert(\'xss\')"&gt;',
            $description,
        );
        $this->assertStringContainsString(
            '&lt;img dynsrc="javascript:alert(\'XSS\')"&gt;',
            $description,
        );
        $this->assertStringContainsString(
            '&lt;img lowsrc="javascript:alert(\'XSS\')"&gt;',
            $description,
        );
    }

    public function testVerboseOutputRendersInlineCodeAndSeeTagWithoutLabel(): void
    {
        $renderer = new HtmlRenderer();
        $exception = new TestInlineCodeDocBlockException('exception-test-message');

        $errorData = $renderer->renderVerbose($exception, $this->createServerRequestMock());
        $result = (string) $errorData;

        $this->assertStringContainsString('<code>inline-code</code>', $result);
        $this->assertStringContainsString('<code>RuntimeException</code>', $result);
    }

    public function testVerboseOutputDoesNotDoubleEncodeSafeThrowableDescriptionLinks(): void
    {
        $renderer = new HtmlRenderer();
        $exception = new TestQueryStringDocBlockException('exception-test-message');

        $errorData = $renderer->renderVerbose($exception, $this->createServerRequestMock());
        $result = (string) $errorData;
        preg_match('/<div class="exception-description">(.*?)<\/div>/s', $result, $matches);
        $description = $matches[1] ?? '';

        $this->assertStringContainsString(
            '<a href="https://www.yiiframework.com/search?q=error&amp;lang=en">Yii Search</a>',
            $description,
        );
        $this->assertStringNotContainsString(
            'https://www.yiiframework.com/search?q=error&amp;amp;lang=en',
            $description,
        );
    }

    public function testVerboseOutputRendersThrowableDescriptionStartingWithMarkdownLink(): void
    {
        $renderer = new HtmlRenderer();
        $exception = new TestLeadingMarkdownLinkDocBlockException('exception-test-message');

        $errorData = $renderer->renderVerbose($exception, $this->createServerRequestMock());
        $result = (string) $errorData;
        preg_match('/<div class="exception-description">(.*?)<\/div>/s', $result, $matches);
        $description = $matches[1] ?? '';

        $this->assertNotSame('', $description);
        $this->assertStringContainsString(
            '<a href="https://www.yiiframework.com">Yii Framework</a> starts this description.',
            $description,
        );
    }

    public function testVerboseOutputRendersThrowableDescriptionLinksWithParentheses(): void
    {
        $renderer = new HtmlRenderer();
        $exception = new TestParenthesizedMarkdownDocBlockException('exception-test-message');

        $errorData = $renderer->renderVerbose($exception, $this->createServerRequestMock());
        $result = (string) $errorData;
        preg_match('/<div class="exception-description">(.*?)<\/div>/s', $result, $matches);
        $description = $matches[1] ?? '';

        $this->assertNotSame('', $description);
        $this->assertStringContainsString(
            '<a href="https://en.wikipedia.org/wiki/Function_(mathematics)">Wiki</a>',
            $description,
        );
        $this->assertStringContainsString(
            '<a href="https://en.wikipedia.org/wiki/Function_(mathematics)">Inline wiki</a>',
            $description,
        );
    }

    public function testNonVerboseOutputWithCustomTemplate(): void
    {
        $templateFileContents = '<html><?php echo $throwable->getMessage();?></html>';
        $this->createTestTemplate(self::CUSTOM_SETTING['template'], $templateFileContents);

        $renderer = new HtmlRenderer(self::CUSTOM_SETTING);
        $exceptionMessage = 'exception-test-message';
        $exception = new RuntimeException($exceptionMessage);

        $errorData = $renderer->render($exception, $this->createServerRequestMock());
        $this->assertStringContainsString("<html>$exceptionMessage</html>", (string) $errorData);
    }

    public function testVerboseOutputWithCustomTemplate(): void
    {
        $templateFileContents = '<html><?php echo $throwable->getMessage();?></html>';
        $this->createTestTemplate(self::CUSTOM_SETTING['verboseTemplate'], $templateFileContents);

        $renderer = new HtmlRenderer(self::CUSTOM_SETTING);
        $exceptionMessage = 'exception-test-message';
        $exception = new RuntimeException($exceptionMessage);

        $errorData = $renderer->renderVerbose($exception, $this->createServerRequestMock());
        $this->assertStringContainsString("<html>$exceptionMessage</html>", (string) $errorData);
    }

    public function testRenderTemplateThrowsExceptionWhenTemplateFileNotExists(): void
    {
        $renderer = new HtmlRenderer(['template' => '_not_found_.php']);
        $exception = new Exception();

        $this->expectException(RuntimeException::class);
        $renderer->render($exception, $this->createServerRequestMock());
    }

    public function testRenderTemplateThrowsExceptionWhenFailureInTemplate(): void
    {
        $this->createTestTemplate(self::CUSTOM_SETTING['verboseTemplate'], '<html><?php throw $throwable;?></html>');
        $renderer = new HtmlRenderer(self::CUSTOM_SETTING);
        $exceptionMessage = 'Template error.';
        $exception = new RuntimeException($exceptionMessage);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($exceptionMessage);
        $renderer->renderVerbose($exception, $this->createServerRequestMock());
    }

    public function testRenderPreviousExceptions(): void
    {
        $previousExceptionMessage = 'Test Previous Exception.';
        $exception = new RuntimeException('Some error.', 0, new Exception($previousExceptionMessage));
        $templateFileContents = '<?php echo $this->renderPreviousExceptions($throwable); ?>';
        $this->createTestTemplate(self::CUSTOM_SETTING['verboseTemplate'], $templateFileContents);
        $renderer = new HtmlRenderer(self::CUSTOM_SETTING);

        $errorData = $renderer->renderVerbose($exception, $this->createServerRequestMock());
        $this->assertStringContainsString($previousExceptionMessage, (string) $errorData);
    }

    public function testRenderCallStack(): void
    {
        $renderer = new HtmlRenderer(self::CUSTOM_SETTING);
        $this->setVendorPaths($renderer, [dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'vendor']);

        $this->assertStringContainsString(
            'new RuntimeException(&#039;Some error.&#039;)',
            $renderer->renderCallStack(new RuntimeException('Some error.')),
        );
    }

    #[WithoutErrorHandler]
    public function testRenderCallStackItemIfFileIsNotExistAndLineMoreZero(): void
    {
        $errorMessage = null;
        set_error_handler(
            static function (int $code, string $message) use (&$errorMessage) {
                $errorMessage = $message;
            },
        );
        $result = $this->invokeMethod(new HtmlRenderer(), 'renderCallStackItem', [
            'file' => 'not-exist',
            'line' => 1,
            'class' => null,
            'function' => null,
            'args' => [],
            'index' => 1,
            'isVendorFile' => false,
            'reflectionParameters' => [],
        ]);
        restore_error_handler();

        $this->assertSame('', $result);
        $this->assertSame(
            PHP_VERSION_ID >= 80600
                ? 'file(): Failed to open stream: No such file or directory'
                : 'file(not-exist): Failed to open stream: No such file or directory',
            $errorMessage,
        );
    }

    public function testRenderCallStackWithErrorException(): void
    {
        $renderer = new HtmlRenderer();

        $result = $renderer->renderCallStack(
            new ErrorException(
                'test-message',
                0,
                0,
                __FILE__,
                __LINE__,
                null,
                [],
            ),
            TestHelper::generateTrace([true, true, false, true]),
        );

        $this->assertStringContainsString('1. ', $result);
        $this->assertStringContainsString('2. ', $result);
        $this->assertStringContainsString('3. ', $result);
        $this->assertStringContainsString('4. ', $result);
        $this->assertStringContainsString('5. ', $result);
    }

    #[TestWith(['{closure}'])]
    #[TestWith(['App\\{closure}'])]
    #[TestWith(['{closure:App\\Service::handle():42}'])]
    #[TestWith(['{closure:{closure:App\\Service::handle():42}:50}'])]
    #[TestWith(['{closure:/app/index.php:12}'])]
    public function testRenderCallStackSkipsReflectionForClosureFrames(string $function): void
    {
        $renderer = new HtmlRenderer();
        $probeClass = 'Yiisoft\\ErrorHandler\\Tests\\NonExistentClosureProbeClass';
        $requestedClasses = [];
        $autoloader = static function (string $class) use (&$requestedClasses): void {
            $requestedClasses[] = $class;
        };

        spl_autoload_register($autoloader);
        try {
            $html = $renderer->renderCallStack(
                new RuntimeException('Test error'),
                [
                    [
                        'file' => __FILE__,
                        'line' => __LINE__,
                        'class' => $probeClass,
                        'function' => $function,
                        'args' => ['hello'],
                    ],
                ],
            );
        } finally {
            spl_autoload_unregister($autoloader);
        }

        $this->assertNotContains($probeClass, $requestedClasses);
        $this->assertStringContainsString(
            '<span class="function">' . $renderer->htmlEncode("$probeClass::$function") . '</span>',
            $html,
        );
    }

    public function testRenderCallStackSkipsReflectionForRuntimeClosureTrace(): void
    {
        $exception = (static function (): RuntimeException {
            return (static function (): RuntimeException {
                return new RuntimeException('From closure');
            })();
        })();

        $closureFrames = array_slice($exception->getTrace(), 0, 2);
        $probeClass = 'Yiisoft\\ErrorHandler\\Tests\\NonExistentRuntimeClosureProbeClass';
        foreach ($closureFrames as &$frame) {
            $frame['class'] = $probeClass;
        }
        unset($frame);

        $renderer = new HtmlRenderer();
        $requestedClasses = [];
        $autoloader = static function (string $class) use (&$requestedClasses): void {
            $requestedClasses[] = $class;
        };

        spl_autoload_register($autoloader);
        try {
            $html = $renderer->renderCallStack($exception, $closureFrames);
        } finally {
            spl_autoload_unregister($autoloader);
        }

        $this->assertNotContains($probeClass, $requestedClasses);
        $this->assertStringContainsString(
            '<span class="function">' . $renderer->htmlEncode("$probeClass::{$closureFrames[0]['function']}") . '</span>',
            $html,
        );
        $this->assertStringContainsString(
            '<span class="function">' . $renderer->htmlEncode("$probeClass::{$closureFrames[1]['function']}") . '</span>',
            $html,
        );
    }

    #[TestWith(['handle'])]
    #[TestWith(['closure'])]
    #[TestWith(['createClosure'])]
    public function testRenderCallStackAttemptsClassLookupForNonClosureFrames(string $function): void
    {
        $renderer = new HtmlRenderer();
        $probeClass = 'Yiisoft\\ErrorHandler\\Tests\\NonExistentRegularProbeClass';
        $requestedClasses = [];
        $autoloader = static function (string $class) use (&$requestedClasses): void {
            $requestedClasses[] = $class;
        };

        spl_autoload_register($autoloader);
        try {
            $renderer->renderCallStack(
                new RuntimeException('Test error'),
                [
                    [
                        'file' => __FILE__,
                        'line' => __LINE__,
                        'class' => $probeClass,
                        'function' => $function,
                        'args' => ['hello'],
                    ],
                ],
            );
        } finally {
            spl_autoload_unregister($autoloader);
        }

        $this->assertContains($probeClass, $requestedClasses);
    }

    public function testRenderCallStackResolvesParameterNamesForRegularMethodFrame(): void
    {
        $renderer = new HtmlRenderer();
        $html = $renderer->renderCallStack(
            new RuntimeException('Test error'),
            [
                [
                    'file' => __FILE__,
                    'line' => __LINE__,
                    'class' => HtmlRenderer::class,
                    'function' => 'htmlEncode',
                    'args' => ['<hello>'],
                ],
            ],
        );

        $this->assertStringContainsString('$content', $html);
    }

    public function testRenderRequest(): void
    {
        $renderer = new HtmlRenderer();
        $output = $renderer->renderRequest($this->createServerRequestMock());

        $this->assertSame(
            "GET https:/example.com\nAccept: text/html\n",
            $output,
        );
    }

    public function testRenderCurlForFailRequest(): void
    {
        $renderer = new HtmlRenderer();
        $output = $renderer->renderCurl($this->createServerRequestMock());

        $this->assertSame('Error generating curl command: Call getHeaderLine()', $output);
    }

    public function testGetThrowableName(): void
    {
        $exception = new ErrorException(
            'test-message',
            0,
            0,
            __FILE__,
            __LINE__,
            null,
            [],
        );

        $renderer = new HtmlRenderer();
        $name = $renderer->getThrowableName($exception);

        $this->assertSame('Error (' . ErrorException::class . ')', $name);
    }

    public static function createServerInformationLinkDataProvider(): array
    {
        return [
            'not-exist' => [null, ''],
            'unknown' => ['unknown', ''],
            'apache' => ['apache', 'https://httpd.apache.org'],
            'nginx' => ['nginx', 'https://nginx.org'],
            'lighttpd' => ['lighttpd', 'https://lighttpd.net'],
            'iis-iis' => ['iis', 'https://iis.net'],
            'iis-services' => ['services', 'https://iis.net'],
            'development' => ['development', 'https://www.php.net/manual/en/features.commandline.webserver.php'],
        ];
    }

    #[DataProvider('createServerInformationLinkDataProvider')]
    public function testCreateServerInformationLink(?string $serverSoftware, string $expected): void
    {
        $renderer = new HtmlRenderer();
        $serverRequestMock = $this->createServerRequestMock();
        $serverRequestMock
            ->method('getServerParams')
            ->willReturn(['SERVER_SOFTWARE' => $serverSoftware]);

        $this->assertStringContainsString($expected, $renderer->createServerInformationLink($serverRequestMock));
    }

    public static function argumentsToStringValueDataProvider(): array
    {
        return [
            'int' => [[1], '1'],
            'float' => [[1.1], '1.1'],
            'bool' => [[true], 'true'],
            'null' => [[null], 'null'],
            'object' => [[new HtmlRenderer()], HtmlRenderer::class],
            'array' => [[['test-string-array']], 'test-string-array'],
            'resource' => [[fopen('php://memory', 'r')], 'resource'],
            'string-less-32' => [['test-string'], 'test-string'],
            'string-more-32' => [['qwertyuiopasdfghjklzxcvbnm1234567'], 'qwertyuiopasdfghjklzxcvbnm123456...'],
            'key-string' => [
                ['key' => 'value'],
                '<span class="string">\'key\'</span> => <span class="string">\'value\'</span>',
            ],
            'key-int' => [
                [111 => 'value'],
                '<span class="number">111</span> => <span class="string">\'value\'</span>',
            ],
        ];
    }

    #[DataProvider('argumentsToStringValueDataProvider')]
    public function testArgumentsToString(array $args, string $expected): void
    {
        $renderer = new HtmlRenderer();
        $value = $renderer->argumentsToString($args);

        $this->assertStringContainsString($expected, $value);
    }

    public function testGroupVendorCallStackItems(): void
    {
        $groupedItems = [
            2 => [
                2 => 'Item #2',
                3 => 'Item #3',
            ],
            5 => [
                5 => 'Item #5',
            ],
            16 => [
                16 => 'Item #16',
                17 => 'Item #17',
                18 => 'Item #18',
            ],
            54 => [
                54 => 'Item #54',
                55 => 'Item #55',
            ],
        ];

        $this->assertSame($groupedItems, $this->invokeMethod(new HtmlRenderer(), 'groupVendorCallStackItems', [
            'items' => [
                2 => 'Item #2',
                3 => 'Item #3',
                5 => 'Item #5',
                16 => 'Item #16',
                17 => 'Item #17',
                18 => 'Item #18',
                54 => 'Item #54',
                55 => 'Item #55',
            ],
        ]));
    }

    public static function isVendorFileReturnFalseDataProvider(): array
    {
        return [
            'null' => [null],
            'not-exist' => ['not-exist'],
            'not-vendor-file' => [__FILE__],
        ];
    }

    #[DataProvider('isVendorFileReturnFalseDataProvider')]
    public function testIsVendorFileReturnFalse(?string $file): void
    {
        $this->assertFalse($this->invokeMethod(new HtmlRenderer(), 'isVendorFile', ['file' => $file]));
    }

    public function testIsVendorFileWithPathsAlreadyAdded(): void
    {
        $renderer = new HtmlRenderer();

        $this->setVendorPaths($renderer, [__DIR__]);
        $this->assertTrue($this->invokeMethod($renderer, 'isVendorFile', ['file' => __FILE__]));

        $this->setVendorPaths($renderer, [dirname(__DIR__) . DIRECTORY_SEPARATOR . 'Middleware']);
        $this->assertFalse($this->invokeMethod($renderer, 'isVendorFile', ['file' => __FILE__]));
    }

    public static function dataTraceLinkGenerator(): iterable
    {
        yield [null, static fn() => null];
        yield [
            'jetbrains://phpstorm/navigate/reference?project=my-app&path=test.php:42',
            static fn(string $file, ?int $line) => "jetbrains://phpstorm/navigate/reference?project=my-app&path=$file:$line",
        ];
        yield [
            'jetbrains://phpstorm/navigate/reference?project=my-app&path=test.php:42',
            'jetbrains://phpstorm/navigate/reference?project=my-app&path={file}:{line}',
        ];
        yield [
            'jetbrains://phpstorm/navigate/reference?project=my-app&path=test.php:',
            'jetbrains://phpstorm/navigate/reference?project=my-app&path={file}:{line}',
            'test.php',
            null,
        ];
    }

    #[DataProvider('dataTraceLinkGenerator')]
    public function testTraceLinkGenerator(
        ?string $expected,
        mixed $traceLink,
        string $file = 'test.php',
        ?int $line = 42,
    ): void {
        $renderer = new HtmlRenderer(traceLink: $traceLink);

        $link = ($renderer->traceLinkGenerator)($file, $line);

        $this->assertSame($expected, $link);
    }

    public static function dataMapFilePath(): iterable
    {
        yield 'prefix match' => [
            ['/app' => '/local'],
            '/app/src/index.php',
            '/local/src/index.php',
        ];
        yield 'no match' => [
            ['/other' => '/local'],
            '/app/src/index.php',
            '/app/src/index.php',
        ];
        yield 'first match wins' => [
            ['/app' => '/first', '/app/src' => '/second'],
            '/app/src/index.php',
            '/first/src/index.php',
        ];
        yield 'partial prefix should not match' => [
            ['/app' => '/local'],
            '/application/src/index.php',
            '/application/src/index.php',
        ];
        yield 'prefix with trailing slash' => [
            ['/app/' => '/local/'],
            '/app/src/index.php',
            '/local/src/index.php',
        ];
        yield 'exact match' => [
            ['/app' => '/local'],
            '/app',
            '/local',
        ];
        yield 'windows separator' => [
            ['C:\\project' => 'D:\\project'],
            'C:\\project\\src\\index.php',
            'D:\\project\\src\\index.php',
        ];
        yield 'empty source prefix is ignored' => [
            ['' => '/mapped', '/app' => '/local'],
            '/app/src/index.php',
            '/local/src/index.php',
        ];
        yield 'root prefix' => [
            ['/' => '/mapped'],
            '/app/src/index.php',
            '/mapped/app/src/index.php',
        ];
        yield 'empty map' => [
            [],
            '/app/src/index.php',
            '/app/src/index.php',
        ];
    }

    #[DataProvider('dataMapFilePath')]
    public function testMapFilePath(array $traceFileMap, string $file, string $expected): void
    {
        $renderer = new HtmlRenderer(traceFileMap: $traceFileMap);
        $result = $this->invokeMethod($renderer, 'mapFilePath', ['file' => $file]);
        $this->assertSame($expected, $result);
    }

    public function testShareableTrace(): void
    {
        $error = new ErrorException('secret message', 0, E_WARNING, '/srv/shop/cart.php', 3, null, [
            ['file' => '/srv/shop/src/pay.php', 'line' => 5, 'function' => 'pay', 'args' => ['secret token']],
            ['file' => '/srv/shop-old/job.php', 'function' => '{closure:/srv/shop/cart.php:3}'],
            ['function' => 'array_map'],
        ]);
        $html = (string) (new HtmlRenderer(projectRoot: '/srv/shop/'))->renderVerbose($error);
        $this->assertSame(1, preg_match('~<textarea readonly[^>]*>(.*?)</textarea>~s', $html, $matches));
        $this->assertSame(
            ErrorException::class . " in cart.php:3\n#0 src/pay.php:5 pay()\n#1 /srv/shop-old/job.php {closure}()\n"
            . '#2 [internal function] array_map()',
            $matches[1],
        );
    }

    public function testMappedCompositeTraceUsesDisplayedBacktrace(): void
    {
        $error = new ErrorException('message', 0, E_WARNING, '/container/Cart.php', 3, null, [
            ['file' => '/container/Pay.php', 'line' => 5],
            ['file' => 'C:\\SHOP\\Other.php', 'line' => 7],
            ['file' => 'C:\\Shop-old\\Test.php', 'line' => 8],
            ['file' => 'displayed.php'],
        ]);
        $renderer = new HtmlRenderer(traceFileMap: ['/container' => 'C:\\Shop'], projectRoot: 'c:/shop');
        $html = (string) $renderer->renderVerbose(new CompositeException($error));
        $this->assertSame(1, preg_match('~<textarea readonly[^>]*>(.*?)</textarea>~s', $html, $matches));
        $this->assertSame(
            ErrorException::class . " in Cart.php:3\n#0 Pay.php:5\n#1 Other.php:7\n#2 C:\\Shop-old\\Test.php:8\n#3 displayed.php",
            $matches[1],
        );
        $this->assertStringContainsString('5. displayed.php', $html);
    }

    public function testTraceFileMapAppliedInCallStack(): void
    {
        $renderer = new HtmlRenderer(
            traceLink: 'jetbrains://phpstorm/navigate/reference?project=my-app&path={file}:{line}',
            traceFileMap: [__DIR__ => '/mapped/path'],
        );

        $result = $renderer->renderCallStack(new RuntimeException('test'));

        $this->assertStringContainsString(' class="trace-link">/mapped/path', $result);
        $this->assertStringContainsString(
            'href="jetbrains://phpstorm/navigate/reference?project=my-app&amp;path=/mapped/path',
            $result,
        );
    }

    private function createServerRequestMock(): ServerRequestInterface
    {
        $serverRequestMock = $this->createMock(ServerRequestInterface::class);
        $acceptHeader = ['text/html'];
        $hostHeader = ['example.com'];

        $serverRequestMock
            ->method('getHeader')
            ->with('Accept')
            ->willReturn($acceptHeader);

        $serverRequestMock
            ->method('getHeader')
            ->with('Host')
            ->willReturn($hostHeader);

        $serverRequestMock
            ->method('getHeaders')
            ->willReturn(
                [
                    'Accept' => $acceptHeader,
                    'Host' => $hostHeader,
                ],
            );

        $serverRequestMock
            ->method('getMethod')
            ->willReturn('GET');

        $serverRequestMock
            ->method('getUri')
            ->willReturn(new Uri('https:/example.com'));

        $serverRequestMock
            ->method('getHeaderLine')
            ->willThrowException(new RuntimeException('Call getHeaderLine()'));

        return $serverRequestMock;
    }

    private function createTestTemplate(string $path, string $templateContents): void
    {
        if (!file_put_contents($path, $templateContents)) {
            throw new RuntimeException(sprintf('Unable to create file at path %s', $path));
        }
    }

    private function invokeMethod(object $object, string $method, array $args = [])
    {
        $reflection = new ReflectionObject($object);
        $method = $reflection->getMethod($method);
        return $method->invokeArgs($object, $args);
    }

    private function setVendorPaths(HtmlRenderer $renderer, array $vendorPaths): void
    {
        $reflection = new ReflectionClass($renderer);
        $property = $reflection->getProperty('vendorPaths');
        $property->setValue($renderer, $vendorPaths);
    }
}

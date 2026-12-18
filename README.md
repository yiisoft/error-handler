<p align="center">
    <a href="https://github.com/yiisoft" target="_blank">
        <img src="https://yiisoft.github.io/docs/images/yii_logo.svg" height="100px" alt="Yii">
    </a>
    <h1 align="center">Yii Error Handler</h1>
    <br>
</p>

[![Latest Stable Version](https://poser.pugx.org/yiisoft/error-handler/v)](https://packagist.org/packages/yiisoft/error-handler)
[![Total Downloads](https://poser.pugx.org/yiisoft/error-handler/downloads)](https://packagist.org/packages/yiisoft/error-handler)
[![Build status](https://github.com/yiisoft/error-handler/actions/workflows/build.yml/badge.svg)](https://github.com/yiisoft/error-handler/actions/workflows/build.yml)
[![Code coverage](https://codecov.io/gh/yiisoft/error-handler/graph/badge.svg?token=3ZC0QHQHIN)](https://codecov.io/gh/yiisoft/error-handler)
[![Mutation testing badge](https://img.shields.io/endpoint?style=flat&url=https%3A%2F%2Fbadge-api.stryker-mutator.io%2Fgithub.com%2Fyiisoft%2Ferror-handler%2Fmaster)](https://dashboard.stryker-mutator.io/reports/github.com/yiisoft/error-handler/master)
[![static analysis](https://github.com/yiisoft/error-handler/workflows/static%20analysis/badge.svg)](https://github.com/yiisoft/error-handler/actions?query=workflow%3A%22static+analysis%22)

The package provides advanced error handling. The features are:

- PSR-15 middleware for catching unhandled errors.
- PSR-15 middleware for mapping certain exceptions to custom responses.
- Production and debug modes.
- Debug mode displays details, stacktrace, has dark and light themes and handy buttons to search for error without typing.  
- Takes PHP settings into account.
- Handles out of memory errors, fatals, warnings, notices and exceptions.
- Can use any PSR-3 compatible logger for error logging.
- Detects response format based on mime type of the request.
- Supports responding with HTML, plain text, JSON, XML and headers out of the box.
- Has ability to implement your own error rendering for additional types.
- [Friendly exceptions](https://github.com/yiisoft/friendly-exception/) support.

<picture>
 <source media="(prefers-color-scheme: dark)" srcset="docs/images/view-development-dark.png">
 <source media="(prefers-color-scheme: light)" srcset="docs/images/view-development-light.png">
 <img alt="Error handler" src="docs/images/view-development-light.png">
</picture>

## Requirements

- PHP 8.1 - 8.6.
- `mbstring` PHP extension.

## Installation

The package could be installed with [Composer](https://getcomposer.org):

```shell
composer require yiisoft/error-handler
```

## General usage

Creating an error handler:

```php
use Yiisoft\ErrorHandler\ErrorHandler;
use Yiisoft\ErrorHandler\Renderer\HtmlRenderer;

$errorHandler = new ErrorHandler(new HtmlRenderer());
```

If you omit the logger, the handler uses `Psr\Log\NullLogger` and discards log messages.
To log errors, pass a [PSR-3](https://www.php-fig.org/psr/psr-3/) logger as the second argument.

```php
/** @var \Psr\Log\LoggerInterface $logger */
$errorHandler = new ErrorHandler(new HtmlRenderer(), $logger);
```

By default, the error handler is set to production mode and displays no detailed information.
You can enable and disable debug mode as follows:

```php
// Enable debug mode:
$errorHandler->debug();

// Disable debug mode:
$errorHandler->debug(false);

// Or define the environment dynamically:
$errorHandler->debug($_ENV['debug'] ?? false);
```

The error handler handles out-of-memory errors. To achieve it, memory is pre-allocated so that if a problem occurs with
a lack of memory, the error handler can handle the error using this reserved memory. You can specify your own reserve
size using the `memoryReserveSize()` method. If you set this value to 0, no memory will be reserved.

```php
// Allocate 512KB. Defaults to 256KB.
$errorHandler->memoryReserveSize(524_288);
```

The `register()` method registers the PHP error and exception handlers.
To unregister these and restore the PHP error and exception handlers, use the `unregister()` method.

```php
$errorHandler->register();
// Errors are being handled.
$errorHandler->unregister();
// Errors are not handled.
```

### Rendering error data

The following renderers are available out of the box:

- `Yiisoft\ErrorHandler\Renderer\ConsoleRenderer` - Formats errors for a terminal or redirected output.
- `Yiisoft\ErrorHandler\Renderer\HeaderRenderer` - Renders error into HTTP headers. It is used for HEAD requests.
- `Yiisoft\ErrorHandler\Renderer\HtmlRenderer` - Renders error into HTML.
- `Yiisoft\ErrorHandler\Renderer\JsonRenderer` - Renders error into JSON.
- `Yiisoft\ErrorHandler\Renderer\PlainTextRenderer` - Renders error into plain text.
- `Yiisoft\ErrorHandler\Renderer\XmlRenderer` - Renders error into XML.

If the existing renderers are not enough, you can create your own. To do this, you must implement the
`Yiisoft\ErrorHandler\ThrowableRendererInterface` and specify it when creating an instance of the error handler.

```php
use Yiisoft\ErrorHandler\ErrorHandler;

/**
 * @var \Psr\Log\LoggerInterface $logger
 * @var \Yiisoft\ErrorHandler\ThrowableRendererInterface $renderer
 */

$errorHandler = new ErrorHandler($renderer, $logger);
```

For more information about creating your own renders and examples of rendering error data,
[see here](https://yiisoft.github.io/docs/guide/runtime/handling-errors.html#rendering-error-data).

#### Console errors

The `di-console` configuration selects `ConsoleRenderer` for `ErrorHandler`. You can also use it directly in a CLI script.

```php
use Yiisoft\ErrorHandler\ErrorHandler;
use Yiisoft\ErrorHandler\Renderer\ConsoleRenderer;

$handler = new ErrorHandler(new ConsoleRenderer());
$handler->debug(true); // Development only.
$handler->register();
```

Verbose output includes the exception class, message, source location, friendly solution or class PHPDoc description,
previous exceptions and stack trace. Markdown links keep their destinations and code blocks are indented.
Production output contains only a generic error message.

The renderer uses ANSI colors when standard error is a terminal, unless `NO_COLOR` is nonempty or `TERM=dumb`.
Pass `colors: true` or `colors: false` to override detection. When writing to a Symfony Console output,
use its decoration setting and raw output mode to preserve literal text.

```php
use Symfony\Component\Console\Output\OutputInterface;

$renderer = new ConsoleRenderer(colors: $output->isDecorated());
$output->write((string) $renderer->renderVerbose($exception), false, OutputInterface::OUTPUT_RAW);
```

#### Content Security Policy

Generate a fresh random nonce for each response. Pass it to the renderer and set the matching
policy on the actual error response, even when rendering without a request.

```php
use Yiisoft\ErrorHandler\Renderer\HtmlRenderer;

$nonce = base64_encode(random_bytes(16));
$renderer = (new HtmlRenderer())->withCspNonces(scriptNonce: $nonce, styleNonce: $nonce);
$data = $renderer->render($exception);
$response = $data->addToResponse($response)->withHeader(
    'Content-Security-Policy',
    "default-src 'none'; script-src 'nonce-$nonce'; style-src 'nonce-$nonce'",
);
```

If middleware owns the policy, use its nonce values and preserve its header on error responses.
The two values can differ. Both default to null. Keep the cloned renderer local to the response.
The development page (`renderVerbose()`) uses both values, while production uses only the style
nonce. The example policy blocks external Google Fonts, so the browser uses fallback fonts.

#### Customizing the development error page

You can change colors and replace the footer while keeping the built-in layout and JavaScript.

```php
use Yiisoft\ErrorHandler\Renderer\HtmlRenderer;

$renderer = new HtmlRenderer(
    verboseCssFile: __DIR__ . '/templates/custom.css',
    verboseFooterTemplate: __DIR__ . '/templates/footer.php',
);
```

Both paths are optional and apply only to the built-in development page.
Use trusted local files. Never derive either path from request data or point it at user uploads.
The renderer inserts CSS verbatim and executes the footer as PHP.

The renderer ignores stream URLs, network share paths, and missing or unreadable files.
If the footer throws an exception or an error, the renderer discards its output and keeps the built-in footer.

The renderer appends `custom.css` after the [built-in styles](templates/development.css), so you can override
individual colors for each theme.

```css
:root { --page-bg-color: ivory; }
.dark-theme { --page-bg-color: #181818; }
```

Custom footer and development templates receive `$scriptNonce` and `$styleNonce`.
Apply the matching value to any inline assets you add, escaping it with `$this->htmlEncode()`.
Omit the attribute when the value is null.

The footer template replaces the entire footer. It has access to the same variables as the
[development template](templates/development.php), including `$throwable`, the optional `$request`, and the
renderer as `$this`. For example, you can keep the server link alongside your own documentation link.

```php
<div class="footer">
    <?php if ($request !== null): ?>
        <?= $this->createServerInformationLink($request) ?>
    <?php endif ?>
    <a href="/docs/errors">Error handling guide</a>
</div>
```

To replace an entire page, pass its PHP template path as `template` for production or `verboseTemplate` for development.

### Using a factory to create a response

`Yiisoft\ErrorHandler\ThrowableResponseFactory` renders `Throwable` object and produces a response according to the content type provided by the client.

```php
use Yiisoft\ErrorHandler\RendererProvider;
use Yiisoft\ErrorHandler\ThrowableResponseFactory;

/**
 * @var \Throwable $throwable
 * @var \Psr\Container\ContainerInterface $container
 * @var \Psr\Http\Message\ResponseFactoryInterface $responseFactory
 * @var \Psr\Http\Message\ServerRequestInterface $request
 * @var \Yiisoft\ErrorHandler\ErrorHandler $errorHandler
 */

$throwableResponseFactory = new ThrowableResponseFactory(
    $responseFactory,
    $errorHandler,
    new RendererProvider\CompositeRendererProvider(
        new RendererProvider\HeadRendererProvider(),
        new RendererProvider\ContentTypeRendererProvider($container),
    ),
);

// Creating an instance of the `Psr\Http\Message\ResponseInterface` with error information.
$response = $throwableResponseFactory->create($throwable, $request);
```

`Yiisoft\ErrorHandler\ThrowableResponseFactory` chooses how to render an exception by renderer provider. Providers
available out of the box:

- `HeadRendererProvider` - renders error into HTTP headers. It is used for HEAD requests.
- `ContentTypeRendererProvider` - renders error based on accept HTTP header. By default, JSON, XML and plain text are 
  supported.
- `ClosureRendererProvider` - allows you to create your own renderer provider using closures.
- `CompositeRendererProvider` - allows you to combine several renderer providers.

### Using a middleware for catching unhandled errors

`Yiisoft\ErrorHandler\Middleware\ErrorCatcher` is a [PSR-15](https://www.php-fig.org/psr/psr-15/) middleware that
catches exceptions raised during middleware stack execution and passes them to the instance of `Yiisoft\ErrorHandler\ThrowableResponseFactoryInterface` to create a response.

```php
use Yiisoft\ErrorHandler\Middleware\ErrorCatcher;

/**
 * @var \Psr\EventDispatcher\EventDispatcherInterface $eventDispatcher
 * @var \Psr\Http\Message\ServerRequestInterface $request
 * @var \Psr\Http\Server\RequestHandlerInterface $handler
 * @var \Yiisoft\ErrorHandler\ThrowableResponseFactoryInterface $throwableResponseFactory
 */

$errorCatcher = new ErrorCatcher($throwableResponseFactory);

// In any case, it will return an instance of the `Psr\Http\Message\ResponseInterface`.
// Either the expected response, or a response with error information.
$response = $errorCatcher->process($request, $handler);
```

`Yiisoft\ErrorHandler\Middleware\ErrorCatcher` can be instantiated with [PSR-14](https://www.php-fig.org/psr/psr-14/) event dispatcher as an optional dependency.
In this case `\Yiisoft\ErrorHandler\Event\ApplicationError` will be dispatched when `ErrorCatcher` catches an error.

```php
$errorCatcher = new ErrorCatcher($throwableResponseFactory, $eventDispatcher);
```

### Using a middleware for mapping certain exceptions to custom responses

`Yiisoft\ErrorHandler\Middleware\ExceptionResponder` is a [PSR-15](https://www.php-fig.org/psr/psr-15/)
middleware that maps certain exceptions to custom responses.

```php
use Yiisoft\ErrorHandler\Middleware\ExceptionResponder;

/**
 * @var \Psr\Http\Message\ResponseFactoryInterface $responseFactory
 * @var \Psr\Http\Message\ServerRequestInterface $request
 * @var \Psr\Http\Server\RequestHandlerInterface $handler
 * @var \Yiisoft\Injector\Injector $injector
 */
 
$exceptionMap = [
    // Status code with which the response will be created by the factory.
    MyNotFoundException::class => 404,
    // PHP callable that must return a `Psr\Http\Message\ResponseInterface`.
    MyHttpException::class => static fn (MyHttpException $exception) => new MyResponse($exception),
    // ...
];

$exceptionResponder = new ExceptionResponder($exceptionMap, $responseFactory, $injector);

// Returns the expected response, or the response associated with the thrown exception,
// or throws an exception if it does not present in the exception map.
$response = $exceptionResponder->process($request, $handler);
```

In the application middleware stack `Yiisoft\ErrorHandler\Middleware\ExceptionResponder` must be placed before
`Yiisoft\ErrorHandler\Middleware\ErrorCatcher`.

### Using an invokable exception handler

If your handler defines an `__invoke()` method, you can add the handler object directly to the exception map.
In this example, `ExceptionResponder` calls `$exceptionHandler($exception)` when it catches a `MyNotFoundException`.

```php
$exceptionHandler = new MyExceptionHandler();
$exceptionMap = [
    MyNotFoundException::class => $exceptionHandler,
];
```

`ExceptionResponder` can't create a handler from a class name alone. If you want the container to provide
the handler, declare it as a parameter of a closure. The injector retrieves the handler from the container
only when `ExceptionResponder` catches a matching exception.

```php
$exceptionMap = [
    MyNotFoundException::class => static fn (
        MyExceptionHandler $handler,
        MyNotFoundException $exception,
    ) => $handler($exception),
];
```

## Events

Pass a `Psr\EventDispatcher\EventDispatcherInterface` to `ErrorCatcher` or `ErrorHandler` to receive
`Yiisoft\ErrorHandler\Event\ApplicationError` events.

- `ErrorCatcher` dispatches the event before creating the error response. If dispatch fails, it passes both
  exceptions to the response factory in a `CompositeException`.
- The registered global `ErrorHandler` dispatches the event after rendering an uncaught exception or fatal error.
  If dispatch fails, it logs the failure separately and continues shutdown without changing the rendered output.
  If the configured logger throws, the handler tries PHP's error log. The default `NullLogger` discards messages
  without triggering this fallback.

## Friendly Exceptions

`HtmlRenderer` supports [friendly exceptions](https://github.com/yiisoft/friendly-exception/).

Both HTML and console renderers use [Parsedown](https://github.com/erusev/parsedown) for Markdown.
The HTML renderer escapes raw HTML, makes only HTTP and HTTPS links clickable, and displays image descriptions
without requesting the images. Use explicit Markdown links such as `[guide](https://www.yiiframework.com/)`.

Code blocks in solution markdown support language syntax highlight:

| Language   | Aliases                                                |
|------------|--------------------------------------------------------|
| Bash       | bash, sh, zsh                                          |
| CSS        | css                                                    |
| HTML, XML  | xml, html, xhtml, rss, atom, xjb, xsd, xsl, plist, svg |
| JavaScript | javascript, js, jsx                                    |
| JSON       | json                                                   |
| PHP        | php                                                    |
| Plaintext  | plaintext, txt, text                                   |
| SQL        | sql                                                    |

For example:

```html
<html>
<body>
    <p>This text is normal.</p>
    <p><b>This text is bold.</b></p>
</body>
</html>
```

### Additional solutions

Implement `SolutionProviderInterface` to suggest fixes in verbose HTML and console output.
For example, a provider can suggest how to fix a JSON encoding error.

```php
use Yiisoft\ErrorHandler\Renderer\ConsoleRenderer;
use Yiisoft\ErrorHandler\Renderer\HtmlRenderer;
use Yiisoft\ErrorHandler\SolutionProviderInterface;

final class JsonEncodingSolutionProvider implements SolutionProviderInterface
{
    public function getSolution(Throwable $throwable): ?string
    {
        if ($throwable instanceof JsonException && $throwable->getCode() === JSON_ERROR_UTF8) {
            return 'Save the JSON file as `UTF-8`.';
        }

        return null;
    }
}

$providers = [new JsonEncodingSolutionProvider()];
$htmlRenderer = new HtmlRenderer(solutionProviders: $providers);
$consoleRenderer = new ConsoleRenderer(solutionProviders: $providers);
```

Each provider receives the displayed throwable (the first exception in a `CompositeException`). Return
Markdown as a string or a `Stringable` object, or return `null` to skip the exception. Both renderers skip
blank results and providers that throw.

`renderVerbose()` displays suggestions in the order supplied, after the friendly exception solution or PHPDoc
description. Custom verbose HTML templates receive the rendered HTML fragments in `$solutions`. The existing
`$exceptionDescription` remains available. `render()` never calls the providers.

## Documentation

- [Yii guide to handling errors](https://yiisoft.github.io/docs/guide/runtime/handling-errors.html)
- [Internals](docs/internals.md)

If you need help or have a question, the [Yii Forum](https://forum.yiiframework.com/c/yii-3-0/63) is a good place for that.
You may also check out other [Yii Community Resources](https://www.yiiframework.com/community).

## License

The Yii Error Handler is free software. It is released under the terms of the BSD License.
Please see [`LICENSE`](./LICENSE.md) for more information.

Maintained by [Yii Software](https://www.yiiframework.com/).

## Credits

The Yii Error Handler use code of [Highlight.js](https://highlightjs.org/) by Ivan Sagalaev and other contributors.

## Support the project

[![Open Collective](https://img.shields.io/badge/Open%20Collective-sponsor-7eadf1?logo=open%20collective&logoColor=7eadf1&labelColor=555555)](https://opencollective.com/yiisoft)

## Follow updates

[![Official website](https://img.shields.io/badge/Powered_by-Yii_Framework-green.svg?style=flat)](https://www.yiiframework.com/)
[![Twitter](https://img.shields.io/badge/twitter-follow-1DA1F2?logo=twitter&logoColor=1DA1F2&labelColor=555555?style=flat)](https://twitter.com/yiiframework)
[![Telegram](https://img.shields.io/badge/telegram-join-1DA1F2?style=flat&logo=telegram)](https://t.me/yii3en)
[![Facebook](https://img.shields.io/badge/facebook-join-1DA1F2?style=flat&logo=facebook&logoColor=ffffff)](https://www.facebook.com/groups/yiitalk)
[![Slack](https://img.shields.io/badge/slack-join-1DA1F2?style=flat&logo=slack)](https://yiiframework.com/go/slack)

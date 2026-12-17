# Upgrading Instructions for Yii Error Handler

This file contains the upgrade notes. These notes highlight changes that could break your
application when you upgrade the package from one version to another.

> **Important!** The following upgrading instructions are cumulative. That is, if you want
> to upgrade from version A to version C and there is version B between A and C, you need
> to follow the instructions for both A and B.

## Upgrade from 4.x

- If you used the development version of `HtmlRenderer` with callable solution providers, move each
  callable's logic to `getSolution(Throwable $throwable)` on a `Yiisoft\ErrorHandler\SolutionProviderInterface`
  implementation. Pass instances in the same `solutionProviders` array to either renderer.
- `HtmlRenderer::parseMarkdown()` now uses Parsedown in safe mode. Replace inline HTML with Markdown.
  Raw HTML appears as text, images show their alt text, and links must explicitly target HTTP or HTTPS.
  Add `cebe/markdown` to your own dependencies if your code uses it directly.
- If your logger reads `$context['throwable']` from `ErrorHandler` log entries, update it to read
  `$context['exception']` as specified by PSR-3.
- In CLI and phpdbg, the registered `ErrorHandler` now writes uncaught errors to standard error.
  Update scripts that capture these messages from standard output to capture standard error instead.
- Swap the first two positional arguments of `ErrorHandler`. Change `new ErrorHandler($logger, $renderer)`
  to `new ErrorHandler($renderer, $logger)`. Named arguments are unchanged.
  If you previously passed `new NullLogger()`, you can now use `new ErrorHandler($renderer)`.
  If you rely on autowiring, make sure your container provides `Psr\Log\LoggerInterface`.
  Without a logger, the handler renders errors without logging them.
- `Yiisoft\ErrorHandler\Factory\ThrowableResponseFactory` was removed, use
  `Yiisoft\ErrorHandler\ThrowableResponseFactory` instead.
- `Yiisoft\ErrorHandler\Renderer\HtmlRenderer` no longer accepts `$traceHeaderLine` as a constructor argument
  or a settings array key. The public property was also removed. Pass a URL template such as
  `traceLink: 'ide://open?file={file}&line={line}'` or a closure that returns a URL or `null`.
  Trace links use zero-based line numbers. For an IDE that expects one-based lines, use a closure
  that adds one when `$line` is non-null.
  The renderer supplies the link markup and icon.
- If you pass arguments to `HtmlRenderer` positionally, remove the sixth argument (`$traceHeaderLine`).
  This moves `$traceLink` from seventh to sixth and `$traceFileMap` from eighth to seventh.
  To configure only the file map, use the named argument `traceFileMap: $map`.
- `Yiisoft\ErrorHandler\Exception\ErrorException` is now final. If you extended it to add context,
  wrap it in your own exception and pass the original as `$previous`.
- `Yiisoft\ErrorHandler\Exception\UserException` is now final. For custom exceptions, extend `\Exception`
  and apply `#[UserException]` to each class whose messages are safe to display. Subclasses do not inherit
  the attribute. To handle both direct and annotated exceptions, replace `instanceof UserException` with
  `UserException::isUserException($e)`. If you used `catch (UserException $e)`, catch `\Throwable` instead
  and rethrow exceptions that fail this check.
- If an `ExceptionResponder` callable returns a value that does not implement `ResponseInterface`,
  the middleware now throws `Yiisoft\ErrorHandler\Exception\InvalidResponseException` instead of `TypeError`.
  Use `getPrevious()` to retrieve the original exception. If the callable violates its own declared return type,
  PHP still throws `TypeError` before the middleware receives the value.

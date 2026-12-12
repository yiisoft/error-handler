# Upgrading Instructions for Yii Error Handler

This file contains the upgrade notes. These notes highlight changes that could break your
application when you upgrade the package from one version to another.

> **Important!** The following upgrading instructions are cumulative. That is, if you want
> to upgrade from version A to version C and there is version B between A and C, you need
> to follow the instructions for both A and B.

## Upgrade from 4.x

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
- If you catch `TypeError` when an `ExceptionResponder` callable returns an invalid response,
  catch `Yiisoft\ErrorHandler\Exception\InvalidResponseException` instead. Use `getPrevious()` to retrieve
  the original exception.

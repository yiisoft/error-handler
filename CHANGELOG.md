# Yii Error Handler Change Log

## 5.0.0 under development

- Chg #205: Render Markdown with Parsedown in safe mode and add `ConsoleRenderer` for CLI errors (@samdark)
- Enh #84: Allow custom CSS and a footer template on the development error page (@samdark)
- Enh #104, #168: Render exception class PHPDoc description with safe markdown links in HTML debug output (@dbuhonov, @vjik)
- Chg #162: Replace deprecated `ThrowableResponseFactory` class usage to new one, and remove it (@vjik)
- Enh #163: Explicitly import classes, functions, and constants in "use" section (@mspirkov)
- Enh #188: Select a cause or sibling exception to inspect its stack on the development page (@samdark)
- Bug #194: Fix closure detection in call stack HTML output on PHP 8.4+ (@roxblnfk)
- Chg #170: Make all parameters of `ErrorException` constructor required (@vjik)
- New #171: Add `$traceFileMap` parameter to `HtmlRenderer` for mapping file paths in trace links (@WarLikeLaux)
- Bug #126: Respect `XDEBUG_MODE` overrides when collecting stack traces with Xdebug 3 (@samdark)
- Chg #152: Remove deprecated `$traceHeaderLine` from `HtmlRenderer` (@samdark)
- Chg #121: Make the logger optional and move it after the default renderer in `ErrorHandler::__construct()` (@samdark)
- Chg #144: Make `ErrorException` and `UserException` final (@samdark)
- Enh #71: Throw a friendly exception when an `ExceptionResponder` callable returns an invalid response (@samdark)
- Chg #201: Use the PSR-3 `exception` log context key in `ErrorHandler` (@samdark)
- Bug #85: Log failures when dispatching `ApplicationError` without interrupting shutdown (@samdark)
- Enh #108, #205: Support multiple solutions via `SolutionProviderInterface` in HTML and console debug output (@samdark)
- Enh #108: Support multiple solution providers in the HTML debug page (@samdark)
- Chg #206: Write uncaught CLI errors to standard error and skip HTTP status handling (@samdark)

## 4.3.3 November 25, 2026

- Enh #192: Add PHP 8.6 support (@roxblnfk)
- Bug #164: Fix missing items in stack trace HTML output when handling a PHP error (@vjik)
- Bug #166: Fix broken link to error handling guide (@vjik)
- Bug #176: Remove unused `ext-dom` dependency (@samdark)
- Bug #192: Escape cURL command in HTML debug output (@roxblnfk)

## 4.3.2 January 09, 2026

- Bug #160, #161: Fix skipping the first trace item when handling a PHP error (@vjik)

## 4.3.1 December 18, 2025

- Enh #159: Add PHP 8.5 support (@vjik)

## 4.3.0 September 06, 2025

- New #156: Pass request to callable value in `ExceptionResponder` middleware (@vjik)

## 4.2.0 August 19, 2025

- New #151: Add `$traceLink` parameter to `HtmlRenderer` to allow linking to trace files (@vjik)
- New #153: Introduce `UserException` attribute to mark user exceptions (@vjik)
- Enh #150: Cleanup templates, remove legacy code (@vjik)

## 4.1.0 April 18, 2025

- New #145: Add `Yiisoft\ErrorHandler\ThrowableResponseFactory` that provides a response for `Throwable` object with
  renderer provider usage (@vjik)
- Chg #145: Mark `Yiisoft\ErrorHandler\Factory\ThrowableResponseFactory` as deprecated (@vjik)
- Enh #145: Set content type header in renderers (@vjik)
- Bug #142: Fix dark mode argument display issues (@pamparam83)

## 4.0.0 February 05, 2025

- Chg #137: Add separate parameters for each of `HtmlRenderer` settings in constructor. Mark `$settings` parameter as
  deprecated (@vjik)
- Chg #139: Change PHP constraint in `composer.json` to `~8.1.0 || ~8.2.0 || ~8.3.0 || ~8.4.0` (@vjik)
- Enh #125: Add error code & show function arguments (@xepozz)
- Enh #130: Pass exception message instead of rendered exception to logger in `ErrorHandler` (@olegbaturin)
- Enh #133: Extract response generator from `ErrorCatcher` middleware into separate `ThrowableResponseFactory`
  class (@olegbaturin)
- Enh #138, #139: Raise the minimum PHP version to 8.1 and minor refactoring (@vjik)
- Bug #139: Explicitly mark nullable parameters (@vjik)

## 3.3.0 July 11, 2024

- Enh #112: Add copy cURL button, sort request headers, fix UI (@xepozz)
- Enh #113: Simplify error log (@xepozz)
- Enh #114: Show full argument by click (@xepozz)
- Enh #116: Remove @anonymous postfix (@xepozz)
- Enh #117, #120: Show arguments table by click (@xepozz, @vjik)
- Bug #114: Stop `click` event on text selection (@xepozz)
- Bug #122: Do `exit(1)` after all shutdown functions, even postponed ones (@samdark)

## 3.2.1 March 07, 2024

- Enh #102: Add support for `psr/http-message` of `^2.0` version (@vjik)

## 3.2.0 January 30, 2024

- New #98: Add ability to execute `getBody()` on response when `ExceptionResponder` middleware is processing (@vjik)
- Enh #96: Trace PHP errors (@xepozz, @vjik)

## 3.1.0 January 07, 2024

- New #87: Add `CompositeException` to be able to render multiple exceptions (@xepozz)
- Chg #75: Dispatch `ApplicationError` in `ErrorCatcher` (@xepozz)
- Enh #82: Add `HeadersProvider` (@xepozz)
- Enh #86: Add color scheme definition based on system settings (@dood-)
- Bug #87: Fix a bug with try/finally from #75 (@xepozz)

## 3.0.0 February 14, 2023

- Chg #64: Raise PHP version to `^8.0` (@vjik, @xepozz)
- Chg #72: Adapt configuration group names to Yii conventions (@vjik)
- Enh #65: Explicitly add transitive dependencies `ext-mbstring`, `psr/http-factory` and
  `psr/http-server-handler` (@vjik)

## 2.1.1 January 26, 2023

- Bug #70: Prevent duplication of throwable rendering (@vjik)

## 2.1.0 June 15, 2022

- Enh #54: Add shutdown event, fix cwd (@rustamwin)
- Enh #55: Defer exit on terminate (@rustamwin)
- Enh #57: Add markdown support for friendly exception solutions (@vjik)
- Enh #58: Add support for `2.0`, `3.0` versions of `psr/log` (@rustamwin)

## 2.0.2 February 04, 2022

- Bug #50: Fix JSON rendering on JSON recursion exception (@thenotsoft)

## 2.0.1 January 26, 2022

- Bug #49: Fix JSON rendering of non-UTF-8 encoded string (@devanych)

## 2.0.0 November 09, 2021

- Chg #48: Transfer `HeaderHelper` to `yiisoft/http` package (@devanych)
- Enh #45: Improve appearance of solution from friendly exceptions (@vjik)

## 1.0.0 May 13, 2021

Initial release.

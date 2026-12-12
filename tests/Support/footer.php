<?php

declare(strict_types=1);

use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\ErrorHandler\Renderer\HtmlRenderer;

/** @var HtmlRenderer $this */
/** @var ServerRequestInterface|null $request */
/** @var Throwable $throwable */
?>
<footer><?= $this->htmlEncode(($request?->getMethod() ?? '') . ' ' . $throwable->getMessage()) ?></footer>

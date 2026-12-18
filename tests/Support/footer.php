<?php

declare(strict_types=1);

use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\ErrorHandler\Renderer\HtmlRenderer;

/** @var HtmlRenderer $this */
/** @var ServerRequestInterface|null $request */
/** @var Throwable $throwable */
?>
<footer><?= $this->htmlEncode(($request?->getMethod() ?? '') . ' ' . $throwable->getMessage()) ?></footer>
<?php if (isset($scriptNonce, $styleNonce)): ?>
<script nonce="<?= $this->htmlEncode($scriptNonce) ?>"></script>
<style nonce="<?= $this->htmlEncode($styleNonce) ?>"></style>
<?php endif ?>

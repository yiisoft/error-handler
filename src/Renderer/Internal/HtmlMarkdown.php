<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler\Renderer\Internal;

use Parsedown;

use function htmlspecialchars;
use function preg_match;

use const ENT_QUOTES;
use const ENT_SUBSTITUTE;

/**
 * Renders Markdown as HTML for the development error page using Parsedown's safe mode.
 *
 * Only HTTP and HTTPS links are clickable. Images appear as escaped alt text.
 *
 * @internal
 */
final class HtmlMarkdown extends Parsedown
{
    public function __construct()
    {
        $this->setSafeMode(true);
        $this->setUrlsLinked(false);
    }

    /**
     * Keep non-web destinations readable and avoid loading remote images on an error page.
     *
     * @psalm-suppress ParamNameMismatch Parsedown uses an uppercase parameter name and calls this method positionally.
     */
    protected function element(array $element): string
    {
        /** @var array{name?: string, attributes?: array<string, string>} $element */
        $name = $element['name'] ?? null;
        if ($name === 'img') {
            return htmlspecialchars($element['attributes']['alt'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        if ($name === 'a') {
            $url = $element['attributes']['href'] ?? '';
            if (preg_match('~^https?://~i', $url) !== 1) {
                unset($element['name'], $element['attributes']);
                $target = (string) parent::element(['name' => 'code', 'text' => $url]);
                return (string) parent::element($element) . ' (' . $target . ')';
            }
        }

        return (string) parent::element($element);
    }
}

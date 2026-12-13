<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler\Renderer\Internal;

use Parsedown;

use function htmlspecialchars;
use function preg_match;

use const ENT_QUOTES;
use const ENT_SUBSTITUTE;

/**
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
     * @param array $Element Parsedown element.
     */
    protected function element(array $Element): string
    {
        /** @var array{name?: string, attributes?: array<string, string>} $Element */
        $name = $Element['name'] ?? null;
        if ($name === 'img') {
            return htmlspecialchars($Element['attributes']['alt'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        if ($name === 'a') {
            $url = $Element['attributes']['href'] ?? '';
            if (preg_match('~^https?://~i', $url) !== 1) {
                unset($Element['name'], $Element['attributes']);
                $target = (string) parent::element(['name' => 'code', 'text' => $url]);
                return (string) parent::element($Element) . ' (' . $target . ')';
            }
        }

        return (string) parent::element($Element);
    }
}

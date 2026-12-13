<?php

declare(strict_types=1);

namespace Yiisoft\ErrorHandler\Renderer\Internal;

use Parsedown;

use function preg_match;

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
            return (string) parent::element(['text' => $Element['attributes']['alt'] ?? '']);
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

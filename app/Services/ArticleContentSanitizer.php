<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

class ArticleContentSanitizer
{
    private const ALLOWED_TAGS = [
        'a', 'blockquote', 'br', 'em', 'figcaption', 'figure', 'h2', 'h3', 'h4',
        'hr', 'i', 'img', 'li', 'ol', 'p', 'source', 'strong', 'table', 'tbody',
        'td', 'th', 'thead', 'tr', 'u', 'ul', 'video', 'iframe',
    ];

    public function sanitize(string $html): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previousErrorState = libxml_use_internal_errors(true);

        try {
            $document->loadHTML(
                '<?xml encoding="UTF-8"><div id="article-content">'.$html.'</div>',
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorState);
        }

        $xpath = new DOMXPath($document);
        $root = $xpath->query('//*[@id="article-content"]')->item(0);

        if ($root === null) {
            return '';
        }

        $this->cleanChildren($root);

        $content = '';
        foreach ($root->childNodes as $child) {
            $content .= $document->saveHTML($child);
        }

        return $content;
    }

    private function cleanChildren(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);
            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                if (in_array($tag, ['script', 'style', 'svg', 'math', 'object', 'embed'], true)) {
                    $parent->removeChild($child);
                } else {
                    while ($child->firstChild !== null) {
                        $parent->insertBefore($child->firstChild, $child);
                    }
                    $parent->removeChild($child);
                }

                continue;
            }

            $this->cleanAttributes($child, $tag);
            if ($tag === 'iframe' && ! $child->hasAttribute('src')) {
                $parent->removeChild($child);

                continue;
            }

            $this->cleanChildren($child);
        }
    }

    private function cleanAttributes(DOMElement $element, string $tag): void
    {
        $allowed = match ($tag) {
            'a' => ['href', 'target', 'title'],
            'img' => ['src', 'alt', 'width', 'height'],
            'video' => ['src', 'poster', 'controls', 'width', 'height', 'preload'],
            'source' => ['src', 'type'],
            'iframe' => ['src', 'title', 'width', 'height', 'allowfullscreen', 'referrerpolicy'],
            'td', 'th' => ['colspan', 'rowspan', 'scope'],
            default => [],
        };

        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->name);
            if (! in_array($name, $allowed, true)) {
                $element->removeAttributeNode($attribute);

                continue;
            }

            if (in_array($name, ['src', 'poster', 'href'], true)) {
                $valid = $name === 'src' && $tag === 'iframe'
                    ? $this->isTrustedEmbedUrl($attribute->value)
                    : $this->isSafeUrl($attribute->value, $name === 'href');

                if (! $valid) {
                    $element->removeAttributeNode($attribute);
                }
            }

            if (in_array($name, ['width', 'height', 'colspan', 'rowspan'], true)) {
                if (! ctype_digit($attribute->value) || (int) $attribute->value < 1 || (int) $attribute->value > 4096) {
                    $element->removeAttributeNode($attribute);
                }
            }

            if ($tag === 'a' && $name === 'target' && ! in_array($attribute->value, ['_blank', '_self'], true)) {
                $element->removeAttributeNode($attribute);
            }

            if ($tag === 'video' && $name === 'preload' && ! in_array($attribute->value, ['none', 'metadata', 'auto'], true)) {
                $element->removeAttributeNode($attribute);
            }

            if ($tag === 'iframe' && $name === 'referrerpolicy' && $attribute->value !== 'no-referrer') {
                $element->removeAttributeNode($attribute);
            }
        }

        if ($tag === 'a' && $element->getAttribute('target') === '_blank') {
            $element->setAttribute('rel', 'noopener noreferrer');
        }

        if ($tag === 'iframe') {
            $element->setAttribute('sandbox', 'allow-scripts allow-same-origin allow-presentation');
        }
    }

    private function isSafeUrl(string $url, bool $allowMailto): bool
    {
        $url = trim($url);

        if ($url === '' || str_starts_with($url, '//') || preg_match('/[\x00-\x20\\\\]/', $url) === 1) {
            return false;
        }

        if (str_starts_with($url, '/') || str_starts_with($url, '#')) {
            return ! $this->isPublicStoragePath(parse_url($url, PHP_URL_PATH) ?: $url);
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);

        if (! in_array($scheme, $allowMailto ? ['http', 'https', 'mailto', 'tel'] : ['http', 'https'], true)) {
            return false;
        }

        $host = parse_url($url, PHP_URL_HOST);
        $applicationHost = parse_url(config('app.url'), PHP_URL_HOST);
        $requestHost = request()->getHost();
        $localHosts = array_map('strtolower', array_filter([$applicationHost, $requestHost]));

        return ! is_string($host) || ! in_array(strtolower($host), $localHosts, true) ||
            ! $this->isPublicStoragePath(parse_url($url, PHP_URL_PATH) ?: '');
    }

    private function isPublicStoragePath(string $path): bool
    {
        return preg_match('#^/(storage|editorial-demo-storage)(?:/|$)#i', $path) === 1;
    }

    private function isTrustedEmbedUrl(string $url): bool
    {
        $parts = parse_url(trim($url));

        return ($parts['scheme'] ?? null) === 'https' &&
            in_array(strtolower($parts['host'] ?? ''), [
                'www.youtube-nocookie.com',
                'www.youtube.com',
                'player.vimeo.com',
            ], true) &&
            isset($parts['path']) &&
            preg_match('#^/(embed|video)/[A-Za-z0-9_-]+$#', $parts['path']) === 1;
    }
}

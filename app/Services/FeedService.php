<?php

namespace App\Services;

use DOMDocument;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use SimpleXMLElement;

class FeedService
{
    /**
     * Fetch a feed's metadata and its most recent items in a single load.
     *
     * @return array{feed: array{url: string, website_url: string|null, title: string|null, description: string|null, type: string, image_url: string|null}, items: Collection<int, array{guid: string, title: string|null, url: string|null, summary: string|null, author: string|null, image_url: string|null, published_at: string|null}>}|null
     */
    public function fetch(string $url): ?array
    {
        $loaded = $this->load($url);

        if ($loaded === null) {
            return null;
        }

        return [
            'feed' => $this->mapFeed($loaded['xml'], $loaded['url']),
            'items' => $this->mapItems($loaded['xml']),
        ];
    }

    /**
     * Find a feed's metadata by its URL, or by discovering the feed from a website URL.
     *
     * @return array{url: string, website_url: string|null, title: string|null, description: string|null, type: string, image_url: string|null}|null
     */
    public function find(string $url): ?array
    {
        $loaded = $this->load($url);

        if ($loaded === null) {
            return null;
        }

        return $this->mapFeed($loaded['xml'], $loaded['url']);
    }

    /**
     * Fetch the most recent items of a feed.
     *
     * @return Collection<int, array{guid: string, title: string|null, url: string|null, summary: string|null, author: string|null, image_url: string|null, published_at: string|null}>
     */
    public function items(string $url): Collection
    {
        $loaded = $this->load($url);

        if ($loaded === null) {
            return collect();
        }

        return $this->mapItems($loaded['xml']);
    }

    /**
     * Normalize a user supplied feed or website URL.
     */
    public function normalizeUrl(string $url): ?string
    {
        $url = trim($url);

        if ($url === '') {
            return null;
        }

        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $url) !== 1) {
            $url = 'https://'.ltrim($url, '/');
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        return $url;
    }

    /**
     * @return array{xml: SimpleXMLElement, url: string}|null
     */
    private function load(string $url): ?array
    {
        $normalized = $this->normalizeUrl($url);

        if ($normalized === null) {
            return null;
        }

        $page = $this->fetchPage($normalized);

        if ($page === null) {
            return null;
        }

        $feedUrl = $normalized;

        if ($this->looksLikeHtml($page['content_type'], $page['body'])) {
            $discovered = $this->discoverFeedUrl($page['body'], $normalized);

            if ($discovered === null) {
                return null;
            }

            $feedUrl = $discovered;
            $page = $this->fetchPage($feedUrl);

            if ($page === null) {
                return null;
            }
        }

        $xml = $this->parseXml($page['body']);

        if ($xml === null || ! $this->isSupportedFeed($xml)) {
            return null;
        }

        return [
            'xml' => $xml,
            'url' => $feedUrl,
        ];
    }

    /**
     * @return array{body: string, content_type: string}|null
     */
    private function fetchPage(string $url): ?array
    {
        try {
            $response = $this->client()->get($url);

            if (in_array($response->status(), [404, 410], true)) {
                return null;
            }

            $response->throw();
            $body = $response->body();
        } catch (ConnectionException|RequestException $exception) {
            throw new FeedException(__('Unable to reach that feed. Please try again later.'), previous: $exception);
        }

        return [
            'body' => $body,
            'content_type' => (string) $response->header('Content-Type'),
        ];
    }

    private function client(): PendingRequest
    {
        return Http::connectTimeout(5)
            ->timeout(15)
            ->withHeaders([
                'Accept' => 'application/rss+xml, application/atom+xml, application/xml;q=0.9, text/xml;q=0.8, text/html;q=0.7, */*;q=0.5',
                'User-Agent' => (string) config('app.name', 'Laravel').' Feed Parser',
            ])
            ->withOptions([
                'allow_redirects' => ['max' => 5],
            ]);
    }

    private function looksLikeHtml(string $contentType, string $body): bool
    {
        if (str_contains(strtolower($contentType), 'html')) {
            return true;
        }

        $head = strtolower(ltrim(substr($body, 0, 512)));

        return str_starts_with($head, '<!doctype html') || str_starts_with($head, '<html');
    }

    private function discoverFeedUrl(string $html, string $baseUrl): ?string
    {
        if (trim($html) === '') {
            return null;
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            return null;
        }

        foreach ($document->getElementsByTagName('link') as $link) {
            $rel = strtolower(trim($link->getAttribute('rel')));
            $type = strtolower(trim($link->getAttribute('type')));
            $href = trim($link->getAttribute('href'));

            if ($href === '' || ! str_contains($rel, 'alternate')) {
                continue;
            }

            if (! in_array($type, ['application/rss+xml', 'application/atom+xml', 'application/xml', 'text/xml'], true)) {
                continue;
            }

            $resolved = $this->resolveUrl($baseUrl, $href);

            if ($resolved !== null) {
                return $resolved;
            }
        }

        return null;
    }

    private function resolveUrl(string $baseUrl, string $href): ?string
    {
        $href = trim($href);

        if ($href === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $href) === 1) {
            return $href;
        }

        $parts = parse_url($baseUrl);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        if (str_starts_with($href, '//')) {
            return $parts['scheme'].':'.$href;
        }

        if (str_starts_with($href, '/')) {
            return $origin.$href;
        }

        $path = $parts['path'] ?? '/';
        $position = strrpos($path, '/');
        $directory = $position === false ? '' : rtrim(substr($path, 0, $position), '/');

        return $origin.$directory.'/'.$href;
    }

    private function parseXml(string $body): ?SimpleXMLElement
    {
        $body = ltrim($body, "\xEF\xBB\xBF \t\n\r\0\x0B");

        if ($body === '') {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $xml instanceof SimpleXMLElement ? $xml : null;
    }

    private function isSupportedFeed(SimpleXMLElement $xml): bool
    {
        $root = strtolower($xml->getName());

        return in_array($root, ['rss', 'feed', 'rdf'], true);
    }

    /**
     * @return array{url: string, website_url: string|null, title: string|null, description: string|null, type: string, image_url: string|null}
     */
    private function mapFeed(SimpleXMLElement $xml, string $url): array
    {
        $root = strtolower($xml->getName());

        if ($root === 'feed') {
            $title = $this->stringOrNull($this->elementText($xml, 'title'));
            $description = $this->htmlToText($this->elementText($xml, 'subtitle'));
            $websiteUrl = $this->atomWebsiteUrl($xml);
            $imageUrl = $this->stringOrNull($this->elementText($xml, 'logo'))
                ?? $this->stringOrNull($this->elementText($xml, 'icon'));
            $type = 'atom';
        } else {
            $channel = $root === 'rss' ? $xml->channel : $xml;
            $title = $this->stringOrNull($this->elementText($channel, 'title'));
            $description = $this->htmlToText($this->elementText($channel, 'description'));
            $websiteUrl = $this->stringOrNull($this->elementText($channel, 'link'));
            $imageUrl = $this->stringOrNull($this->nestedText($channel, 'image', 'url'))
                ?? $this->namespacedAttribute($channel, 'itunes', 'image', 'href');
            $type = 'rss';
        }

        if ($title === null) {
            $title = $this->hostOrNull($url);
        }

        return [
            'url' => $url,
            'website_url' => $websiteUrl,
            'title' => $title,
            'description' => $description,
            'type' => $type,
            'image_url' => $imageUrl,
        ];
    }

    /**
     * @return Collection<int, array{guid: string, title: string|null, url: string|null, summary: string|null, author: string|null, image_url: string|null, published_at: string|null}>
     */
    private function mapItems(SimpleXMLElement $xml): Collection
    {
        $root = strtolower($xml->getName());
        $items = [];

        if ($root === 'feed') {
            foreach ($xml->entry as $entry) {
                $item = $this->mapAtomEntry($entry);

                if ($item !== null) {
                    $items[] = $item;
                }
            }

            return collect($items);
        }

        $source = $root === 'rss' ? $xml->channel->item : $xml->item;

        foreach ($source as $entry) {
            $item = $this->mapRssItem($entry);

            if ($item !== null) {
                $items[] = $item;
            }
        }

        return collect($items);
    }

    /**
     * @return array{guid: string, title: string|null, url: string|null, summary: string|null, author: string|null, image_url: string|null, published_at: string|null}|null
     */
    private function mapRssItem(SimpleXMLElement $item): ?array
    {
        $title = $this->stringOrNull($this->elementText($item, 'title'));
        $url = $this->stringOrNull($this->elementText($item, 'link'));
        $rawGuid = $this->stringOrNull($this->elementText($item, 'guid'));

        if ($url === null && $rawGuid !== null && preg_match('#^https?://#i', $rawGuid) === 1) {
            $url = $rawGuid;
        }

        if ($title === null && $url === null && $rawGuid === null) {
            return null;
        }

        $content = $this->elementText($item, 'description')
            ?? $this->namespacedText($item, 'content', 'encoded');

        $publishedAt = $this->dateOrNull($this->elementText($item, 'pubDate'))
            ?? $this->dateOrNull($this->namespacedText($item, 'dc', 'date'));

        return [
            'guid' => $this->buildGuid($rawGuid, $url, $title, $publishedAt),
            'title' => $title,
            'url' => $url,
            'summary' => $this->htmlToText($content),
            'author' => $this->stringOrNull($this->elementText($item, 'author'))
                ?? $this->stringOrNull($this->namespacedText($item, 'dc', 'creator'))
                ?? $this->stringOrNull($this->namespacedText($item, 'itunes', 'author')),
            'image_url' => $this->rssItemImage($item, $content),
            'published_at' => $publishedAt,
        ];
    }

    /**
     * @return array{guid: string, title: string|null, url: string|null, summary: string|null, author: string|null, image_url: string|null, published_at: string|null}|null
     */
    private function mapAtomEntry(SimpleXMLElement $entry): ?array
    {
        $title = $this->stringOrNull($this->elementText($entry, 'title'));
        $url = $this->atomWebsiteUrl($entry);
        $rawGuid = $this->stringOrNull($this->elementText($entry, 'id'));

        if ($title === null && $url === null && $rawGuid === null) {
            return null;
        }

        $content = $this->elementText($entry, 'content') ?? $this->elementText($entry, 'summary');
        $summary = $this->elementText($entry, 'summary') ?? $content;
        $author = $this->stringOrNull($this->nestedText($entry, 'author', 'name'))
            ?? $this->stringOrNull($this->elementText($entry, 'author'));
        $publishedAt = $this->dateOrNull($this->elementText($entry, 'published'))
            ?? $this->dateOrNull($this->elementText($entry, 'updated'));

        return [
            'guid' => $this->buildGuid($rawGuid, $url, $title, $publishedAt),
            'title' => $title,
            'url' => $url,
            'summary' => $this->htmlToText($summary),
            'author' => $author,
            'image_url' => $this->atomEntryImage($entry, $content),
            'published_at' => $publishedAt,
        ];
    }

    private function atomWebsiteUrl(SimpleXMLElement $element): ?string
    {
        $fallback = null;

        foreach ($element->link as $link) {
            $href = $this->stringOrNull((string) $link['href']);

            if ($href === null) {
                continue;
            }

            $rel = strtolower(trim((string) $link['rel']));

            if ($rel === '' || $rel === 'alternate') {
                return $href;
            }

            $fallback ??= $href;
        }

        return $fallback;
    }

    private function rssItemImage(SimpleXMLElement $item, ?string $content): ?string
    {
        $enclosure = $item->enclosure;

        if (isset($enclosure['url'])) {
            $type = strtolower(trim((string) ($enclosure['type'] ?? '')));
            $url = $this->stringOrNull((string) $enclosure['url']);

            if ($url !== null && ($type === '' || str_starts_with($type, 'image/'))) {
                return $url;
            }
        }

        $mediaContent = $this->namespacedAttribute($item, 'media', 'content', 'url')
            ?? $this->namespacedAttribute($item, 'media', 'thumbnail', 'url');

        if ($mediaContent !== null) {
            return $mediaContent;
        }

        return $this->firstImageInHtml($content);
    }

    private function atomEntryImage(SimpleXMLElement $entry, ?string $content): ?string
    {
        foreach ($entry->link as $link) {
            $rel = strtolower(trim((string) $link['rel']));
            $type = strtolower(trim((string) $link['type']));
            $href = $this->stringOrNull((string) $link['href']);

            if ($href !== null && $rel === 'enclosure' && str_starts_with($type, 'image/')) {
                return $href;
            }
        }

        return $this->namespacedAttribute($entry, 'media', 'thumbnail', 'url')
            ?? $this->namespacedAttribute($entry, 'media', 'content', 'url')
            ?? $this->firstImageInHtml($content);
    }

    private function firstImageInHtml(?string $html): ?string
    {
        if ($html === null || preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $html, $matches) !== 1) {
            return null;
        }

        return $this->stringOrNull($matches[1]);
    }

    private function buildGuid(?string $rawGuid, ?string $url, ?string $title, ?string $publishedAt): string
    {
        $guid = $rawGuid ?? $url;

        if ($guid === null || $guid === '') {
            $guid = 'fallback:'.sha1(($url ?? '').'|'.($title ?? '').'|'.($publishedAt ?? ''));
        }

        return strlen($guid) > 255 ? 'sha1:'.sha1($guid) : $guid;
    }

    private function elementText(?SimpleXMLElement $element, string $name): ?string
    {
        if ($element === null ||
            ! isset($element->{$name}) ||
            $element->{$name}->getName() !== $name) {
            return null;
        }

        $value = (string) $element->{$name};

        return trim($value) === '' ? null : trim($value);
    }

    private function nestedText(SimpleXMLElement $element, string $parent, string $child): ?string
    {
        if (! isset($element->{$parent})) {
            return null;
        }

        $value = (string) $element->{$parent}->{$child};

        return trim($value) === '' ? null : trim($value);
    }

    private function namespacedText(SimpleXMLElement $element, string $namespace, string $name): ?string
    {
        $children = $element->children($namespace, true);

        if (! isset($children->{$name})) {
            return null;
        }

        $value = (string) $children->{$name};

        return trim($value) === '' ? null : trim($value);
    }

    private function namespacedAttribute(SimpleXMLElement $element, string $namespace, string $name, string $attribute): ?string
    {
        $children = $element->children($namespace, true);

        if (! isset($children->{$name})) {
            return null;
        }

        $value = (string) $children->{$name}[$attribute];

        return trim($value) === '' ? null : trim($value);
    }

    private function htmlToText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = strip_tags($value);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return $text === '' ? null : $text;
    }

    private function stringOrNull(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function hostOrNull(string $url): ?string
    {
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $host : null;
    }

    private function dateOrNull(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toIso8601String();
        } catch (\Throwable) {
            return null;
        }
    }
}

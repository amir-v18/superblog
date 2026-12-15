<?php

namespace App\Services;

use App\Enums\ArticleContentFormat;
use App\Models\Article;
use App\Models\RssItem;
use App\Models\RssSource;
use App\Models\Superblog;
use App\Support\ArticleHtmlSanitizer;
use App\Support\ArticleSlug;
use App\Support\RssFeedDnsResolver;
use App\Support\RssFeedFetchException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use SimpleXMLElement;
use Throwable;

class RssFeedFetcher
{
    private const MAX_RESPONSE_BYTES = 2_097_152;

    private const MAX_ITEMS = 500;

    /** Daily caps count scheduled imports per Swedish calendar day. */
    public const CAP_TIMEZONE = 'Europe/Stockholm';

    public function __construct(
        private readonly RssFeedDnsResolver $dnsResolver,
        private readonly ArticleHtmlSanitizer $htmlSanitizer,
        private readonly WarningRecorder $warnings,
    ) {}

    /**
     * Manual fetch ("Hämta nu"): imports up to $quantity items, newest first: new ones and ones an earlier scheduled
     * fetch skipped over the daily cap (decided 9 December 2026). It is separate from the daily cap (decided
     * 7 December 2026): it neither follows nor counts toward it.
     */
    public function fetch(RssSource $rssSource, ArticleRewriteDispatcher $rewriteDispatcher, int $quantity = 1): int
    {
        if ($quantity < 1 || $quantity > self::MAX_ITEMS) {
            throw new InvalidArgumentException('RSS fetch quantity must be between 1 and '.self::MAX_ITEMS.'.');
        }

        return $this->withWarnings($rssSource, fn (): array => $this->fetchFeed($rssSource, $rewriteDispatcher, $quantity))['imported'];
    }

    /**
     * Scheduled fetch: imports the newest new items up to what is left of the magazine's daily cap, which all of its
     * feeds share (decided 9 December 2026). Every other new
     * item is saved as skipped (snapshot only, no article, no AI) so later runs never import it as a backlog.
     * Existing items are never touched, so an article an editor deleted is not recreated.
     *
     * @return array{imported: int, skipped: int}
     */
    public function fetchScheduled(RssSource $rssSource, ArticleRewriteDispatcher $rewriteDispatcher): array
    {
        return $this->withWarnings($rssSource, fn (): array => $this->fetchFeed($rssSource, $rewriteDispatcher, null));
    }

    /**
     * Feed test when staff add a feed or change its address: download and parse it without saving anything, so a
     * wrong address is caught in the form instead of as a warning later. Returns the number of items found.
     *
     * @throws RssFeedFetchException with the same Swedish message a failed fetch shows
     */
    public function test(string $url): int
    {
        return count($this->parse($this->download($url, [])->body()));
    }

    /** Scheduled imports (not skipped items) across the magazine's feeds since midnight Swedish time. */
    public static function scheduledImportsToday(Superblog $superblog): int
    {
        return RssItem::query()
            ->whereIn('rss_source_id', $superblog->rssSources()->select('id'))
            ->where('fetched_via', 'scheduled')
            ->whereNull('skipped_at')
            ->where('created_at', '>=', self::capDayStart())
            ->count();
    }

    /** Midnight Swedish time today, in the application's timezone: the daily cap's day starts here. */
    public static function capDayStart(): CarbonImmutable
    {
        return CarbonImmutable::now(self::CAP_TIMEZONE)->startOfDay()->setTimezone(config('app.timezone'));
    }

    /**
     * Every fetch path goes through here, so a failing feed always shows up under Varningar and clears on success.
     *
     * @param  \Closure(): array{imported: int, skipped: int}  $fetch
     * @return array{imported: int, skipped: int}
     */
    private function withWarnings(RssSource $rssSource, \Closure $fetch): array
    {
        try {
            $result = $fetch();
        } catch (RssFeedFetchException $exception) {
            $this->warnings->rssFetchFailed($rssSource, $this->recordFailure($rssSource, $exception->getMessage()));

            throw $exception;
        }

        // A success ends the run of failures. Turning a paused feed back on stays with staff.
        RssSource::query()->whereKey($rssSource->getKey())->where('consecutive_failures', '>', 0)->update(['consecutive_failures' => 0]);
        $this->warnings->rssFetchSucceeded($rssSource);

        return $result;
    }

    /**
     * Counts a failed fetch. The fifth in a row pauses the feed (inactive, paused_at set), so a dead feed stops
     * being tried every interval; the warning then says so and how to turn it on again.
     */
    private function recordFailure(RssSource $rssSource, string $message): string
    {
        RssSource::query()->whereKey($rssSource->getKey())->increment('consecutive_failures');
        $paused = RssSource::query()->whereKey($rssSource->getKey())
            ->where('is_active', true)
            ->where('consecutive_failures', '>=', RssSource::PAUSE_AFTER_FAILURES)
            ->update(['is_active' => false, 'paused_at' => now()]);

        if ($paused === 0) {
            return $message;
        }

        return 'Flödet har pausats efter '.RssSource::PAUSE_AFTER_FAILURES.' misslyckade hämtningar i rad. '
            .$message.' Slå på flödet igen under Flöden när adressen fungerar.';
    }

    /**
     * @param  ?int  $quantity  the manual limit, or null for a scheduled fetch that follows the daily cap
     * @return array{imported: int, skipped: int}
     */
    private function fetchFeed(RssSource $rssSource, ArticleRewriteDispatcher $rewriteDispatcher, ?int $quantity): array
    {
        // Only scheduled fetches ask "has it changed?": Hämta nu always reads the whole feed, because it can also take
        // posts skipped earlier, which an unchanged feed still holds. A scheduled fetch asks only within a day of the
        // last full read, so a server that answers 304 although the feed changed is still read once a day.
        $scheduled = $quantity === null;
        $readRecently = $rssSource->last_full_fetch_at?->gt(now()->subHours(RssSource::FULL_FETCH_EVERY_HOURS)) ?? false;
        $conditional = $scheduled && $readRecently ? array_filter([
            'If-None-Match' => $rssSource->etag,
            'If-Modified-Since' => $rssSource->last_modified,
        ]) : [];

        $response = $this->download($rssSource->url, $conditional);

        if ($response->status() === 304) {
            RssSource::query()->whereKey($rssSource->getKey())->update(['last_fetched_at' => now()]);

            return ['imported' => 0, 'skipped' => 0];
        }

        $body = $response->body();
        $validators = [
            'etag' => Str::limit(trim((string) $response->header('ETag')), 255, '') ?: null,
            'last_modified' => Str::limit(trim((string) $response->header('Last-Modified')), 64, '') ?: null,
        ];
        $items = $this->parse($body);

        // Newest first, for scheduled fetches and Hämta nu alike; items without a date go last, otherwise feed
        // order is kept (usort is stable).
        usort($items, fn (array $a, array $b): int => ($b['published_at']?->getTimestamp() ?? PHP_INT_MIN) <=> ($a['published_at']?->getTimestamp() ?? PHP_INT_MIN));

        return DB::transaction(function () use ($rssSource, $items, $rewriteDispatcher, $quantity, $scheduled, $validators): array {
            // Lock in the same order as article creation so concurrent fetches share slug allocation safely.
            $lockedSuperblog = Superblog::query()->lockForUpdate()->findOrFail($rssSource->superblog_id);
            $lockedSource = $lockedSuperblog->rssSources()->whereKey($rssSource->getKey())->lockForUpdate()->firstOrFail();
            $limit = $scheduled ? max(0, $lockedSuperblog->rss_daily_limit - self::scheduledImportsToday($lockedSuperblog)) : $quantity;
            $dayStart = self::capDayStart();
            $imported = 0;
            $skipped = 0;
            $articlesQueued = 0;

            foreach ($items as $item) {
                if (! $scheduled && $articlesQueued >= $quantity) {
                    break;
                }

                $identity = $item['guid'] ?: ($item['url'] ?: hash('sha256', $item['title'].'|'.$item['published_at'].'|'.$item['content']));
                $externalId = hash('sha256', $identity);

                $rssItem = $lockedSource->rssItems()->where(function ($query) use ($externalId, $item): void {
                    $query->where('external_id', $externalId);

                    if ($item['guid'] !== null) {
                        $query->orWhere('guid', $item['guid']);
                    } elseif ($item['url'] !== '') {
                        $query->orWhere('url', $item['url']);
                    }
                })->first();

                if ($rssItem && $scheduled) {
                    // Room left in today's cap, for example after an admin raised it, takes posts skipped earlier the
                    // same day (decided 10 December 2026). Posts skipped on earlier days stay skipped, so the cap
                    // never turns into a backlog; Hämta nu can still take them.
                    if ($rssItem->skipped_at === null || $rssItem->skipped_at->lt($dayStart) || $imported >= $limit || $rssItem->article()->exists()) {
                        continue;
                    }
                    $rssItem->forceFill(['skipped_at' => null])->save();
                    $imported++;
                }

                // Hämta nu also takes a post an earlier scheduled fetch skipped over the daily cap (decided
                // 9 December 2026). Scheduled fetches never do, so the cap does not turn into a backlog.
                if ($rssItem && $rssItem->skipped_at !== null) {
                    if ($rssItem->article()->exists()) {
                        continue; // An editor already made an article from it by hand.
                    }
                    $rssItem->forceFill(['skipped_at' => null, 'fetched_via' => 'manual'])->save();
                    $imported++;
                }

                if (! $rssItem) {
                    $overCap = $imported >= $limit;
                    if ($overCap && ! $scheduled) {
                        break;
                    }

                    $rssItem = $lockedSource->rssItems()->create([
                        'external_id' => $externalId,
                        'guid' => $item['guid'],
                        'title' => $item['title'],
                        'url' => $item['url'],
                        'author' => $item['author'],
                        'published_at' => $item['published_at'],
                        'content' => $item['content'],
                        'summary' => $item['summary'],
                        'content_hash' => hash('sha256', $item['content'] ?? $item['summary'] ?? ''),
                        'fetched_via' => $scheduled ? 'scheduled' : 'manual',
                        'skipped_at' => $overCap ? now() : null,
                    ]);

                    if ($overCap) {
                        $skipped++;

                        continue;
                    }

                    $imported++;
                }

                $article = $this->createArticleIfMissing($lockedSuperblog, $rssItem);
                if ($article) {
                    $rewriteDispatcher->queue($article);
                    $articlesQueued++;
                }
            }

            $lockedSource->forceFill(['last_fetched_at' => now(), 'last_full_fetch_at' => now(), ...$validators])->save();

            return ['imported' => $imported, 'skipped' => $skipped];
        });
    }

    public static function userAgent(): string
    {
        return 'SuperblogRSS/1.0 (+'.rtrim((string) config('app.url'), '/').')';
    }

    /**
     * One safe HTTP request for a feed: public addresses only, no redirects or proxies, 2 MB at most. A 304 (not
     * modified, only possible with conditional headers) is returned as is; every other failure throws.
     *
     * @param  array<string, string>  $headers
     */
    private function download(string $url, array $headers): Response
    {
        $target = $this->safeTarget($url);
        $bytes = 0;
        $sizeExceeded = false;

        try {
            $response = Http::withHeaders([
                'Accept' => 'application/atom+xml, application/rss+xml, application/xml, text/xml',
                'Accept-Encoding' => 'identity',
                // Names the reader and where it comes from, so a feed owner can see who fetches and get in touch.
                'User-Agent' => self::userAgent(),
                ...$headers,
            ])->withOptions([
                'allow_redirects' => false,
                'connect_timeout' => 5,
                'timeout' => 15,
                'decode_content' => false,
                // An empty proxy value disables environment-configured proxies so the checked IP is the actual peer.
                'proxy' => '',
                'curl' => $target['resolve'] === null ? [] : [CURLOPT_RESOLVE => [$target['resolve']]],
                'progress' => function (int $downloadTotal, int $downloaded) use (&$bytes, &$sizeExceeded): bool {
                    $bytes = $downloaded;
                    $sizeExceeded = $downloaded > self::MAX_RESPONSE_BYTES || $downloadTotal > self::MAX_RESPONSE_BYTES;

                    return $sizeExceeded;
                },
                'on_headers' => function ($response): void {
                    $length = (int) $response->getHeaderLine('Content-Length');

                    if ($length > self::MAX_RESPONSE_BYTES) {
                        throw new RssFeedFetchException('Flödet kunde inte hämtas: det är större än tillåtna 2 MB. Kontrollera att adressen pekar på ett RSS-flöde.');
                    }
                },
            ])->get($url);
        } catch (Throwable $exception) {
            if ($exception instanceof RssFeedFetchException) {
                throw $exception;
            }

            if ($sizeExceeded || $bytes > self::MAX_RESPONSE_BYTES) {
                throw new RssFeedFetchException('Flödet kunde inte hämtas: det är större än tillåtna 2 MB. Kontrollera att adressen pekar på ett RSS-flöde.');
            }

            // The raw cause goes to the log only; staff see a safe Swedish message.
            Log::warning('RSS feed request failed.', ['url' => $url, 'exception' => $exception]);

            throw new RssFeedFetchException('Flödet kunde inte hämtas: adressen svarade inte. Kontrollera adressen och försök igen.');
        }

        if ($response->status() === 304) {
            return $response;
        }

        if (! $response->successful()) {
            throw new RssFeedFetchException('Flödet kunde inte hämtas: servern svarade med ett fel. Försök igen senare eller kontrollera adressen.');
        }

        if ((int) $response->header('Content-Length') > self::MAX_RESPONSE_BYTES) {
            throw new RssFeedFetchException('Flödet kunde inte hämtas: det är större än tillåtna 2 MB. Kontrollera att adressen pekar på ett RSS-flöde.');
        }

        if (strlen($response->body()) > self::MAX_RESPONSE_BYTES) {
            throw new RssFeedFetchException('Flödet kunde inte hämtas: det är större än tillåtna 2 MB. Kontrollera att adressen pekar på ett RSS-flöde.');
        }

        return $response;
    }

    private function createArticleIfMissing(Superblog $superblog, RssItem $rssItem): ?Article
    {
        if ($rssItem->article()->exists()) {
            return null;
        }

        $slug = ArticleSlug::forTitle($superblog, $rssItem->title, fallback: 'rss-item-'.$rssItem->getKey());

        return $superblog->articles()->create([
            'rss_item_id' => $rssItem->getKey(),
            'content_format' => ArticleContentFormat::LegacyHtml,
            'title' => $rssItem->title,
            'slug' => $slug,
            'content' => $this->articleContent($rssItem),
            'source_type' => 'rss',
            'status' => 'draft',
            'is_selected_for_publication' => false,
        ]);
    }

    private function articleContent(RssItem $rssItem): string
    {
        $content = $this->htmlSanitizer->sanitize($rssItem->content ?: '');

        return $this->htmlSanitizer->hasText($content)
            ? $content
            : $this->htmlSanitizer->sanitize($rssItem->summary ?: '');
    }

    /** @return array{resolve: ?string} */
    private function safeTarget(string $url): array
    {
        $parts = parse_url($url);

        if (! is_array($parts)) {
            throw new RssFeedFetchException('Flödets adress är inte giltig. Ändra adressen och försök igen.');
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower(rtrim(trim($parts['host'] ?? '', '[]'), '.'));
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);

        if (! in_array($scheme, ['http', 'https'], true)
            || $host === ''
            || isset($parts['user'])
            || isset($parts['pass'])
            || ! in_array($port, [80, 443], true)
            || ($scheme === 'http' && $port !== 80)
            || ($scheme === 'https' && $port !== 443)
            || $host === 'localhost'
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')) {
            throw new RssFeedFetchException('Flödets adress är inte tillåten. Använd en offentlig adress som börjar med http:// eller https://.');
        }

        $isIp = filter_var($host, FILTER_VALIDATE_IP) !== false;
        $addresses = $isIp ? [$host] : $this->dnsResolver->resolve($host);

        if ($addresses === []) {
            throw new RssFeedFetchException('Flödet kunde inte hämtas: domänen hittades inte. Kontrollera stavningen i adressen.');
        }

        foreach ($addresses as $address) {
            if (! $this->isPublicAddress($address)) {
                throw new RssFeedFetchException('Flödets adress pekar på ett privat eller reserverat nätverk. Använd en offentlig adress.');
            }
        }

        if ($isIp) {
            return ['resolve' => null];
        }

        $address = $addresses[0];
        $curlAddress = str_contains($address, ':') ? '['.$address.']' : $address;

        return ['resolve' => $host.':'.$port.':'.$curlAddress];
    }

    private function isPublicAddress(string $address): bool
    {
        $packed = @inet_pton($address);

        if ($packed === false) {
            return false;
        }

        if (strlen($packed) === 16) {
            // Only global-unicast IPv6 is allowed; this also rejects mapped IPv4 and local ranges.
            if ((ord($packed[0]) & 0xE0) !== 0x20) {
                return false;
            }

            return ! $this->matchesAnyCidr($packed, ['2001::/23', '2001:db8::/32', '2002::/16']);
        }

        return ! $this->matchesAnyCidr($packed, [
            '0.0.0.0/8',
            '10.0.0.0/8',
            '100.64.0.0/10',
            '127.0.0.0/8',
            '169.254.0.0/16',
            '172.16.0.0/12',
            '192.0.0.0/24',
            '192.0.2.0/24',
            '192.88.99.0/24',
            '192.168.0.0/16',
            '198.18.0.0/15',
            '198.51.100.0/24',
            '203.0.113.0/24',
            '224.0.0.0/4',
            '240.0.0.0/4',
        ]);
    }

    /** @param list<string> $ranges */
    private function matchesAnyCidr(string $address, array $ranges): bool
    {
        foreach ($ranges as $range) {
            [$network, $prefix] = explode('/', $range);
            $packedNetwork = inet_pton($network);
            $prefix = (int) $prefix;
            $wholeBytes = intdiv($prefix, 8);
            $remainingBits = $prefix % 8;

            if (substr($address, 0, $wholeBytes) !== substr($packedNetwork, 0, $wholeBytes)) {
                continue;
            }

            if ($remainingBits === 0) {
                return true;
            }

            $mask = (0xFF << (8 - $remainingBits)) & 0xFF;

            if ((ord($address[$wholeBytes]) & $mask) === (ord($packedNetwork[$wholeBytes]) & $mask)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array{guid: ?string, title: string, url: string, author: ?string, published_at: ?CarbonImmutable, content: ?string, summary: ?string}> */
    private function parse(string $body): array
    {
        if (trim($body) === '' || preg_match('/<!DOCTYPE/i', $body)) {
            throw new RssFeedFetchException('Flödet är tomt eller har ett format som inte stöds. Kontrollera att adressen pekar på ett RSS- eller Atom-flöde.');
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $xml = simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT);

            if ($xml === false) {
                throw new RssFeedFetchException('Flödet innehåller felaktig XML. Kontrollera adressen eller kontakta den som publicerar flödet.');
            }

            if (! in_array($xml->getName(), ['rss', 'feed', 'RDF'], true)) {
                throw new RssFeedFetchException('Adressen svarar inte med ett RSS- eller Atom-flöde. Kontrollera att du har angett flödets adress.');
            }

            $entries = $xml->channel->item ?? $xml->entry ?? $xml->item ?? [];
            $items = [];

            foreach ($entries as $entry) {
                if (count($items) >= self::MAX_ITEMS) {
                    break;
                }

                $namespaces = $entry->getNamespaces(true);
                $contentNamespace = $namespaces['content'] ?? 'http://purl.org/rss/1.0/modules/content/';
                $dcNamespace = $namespaces['dc'] ?? 'http://purl.org/dc/elements/1.1/';
                $encoded = (string) ($entry->children($contentNamespace)->encoded ?? '');
                $content = $encoded !== '' ? $encoded : (string) ($entry->content ?? $entry->description ?? '');
                $summary = (string) ($entry->summary ?? $entry->description ?? '');
                $link = (string) ($entry->link ?? '');

                if ($link === '' && isset($entry->link)) {
                    foreach ($entry->link as $candidate) {
                        if ((string) ($candidate['rel'] ?? 'alternate') === 'alternate' && isset($candidate['href'])) {
                            $link = (string) $candidate['href'];
                            break;
                        }
                    }
                }

                $published = (string) ($entry->pubDate ?? $entry->published ?? $entry->updated ?? $entry->children($dcNamespace)->date ?? '');
                $publishedAt = null;

                if ($published !== '') {
                    try {
                        $publishedAt = CarbonImmutable::parse($published);
                    } catch (Throwable) {
                        // A malformed date should not prevent importing the rest of the feed.
                    }
                }

                $guid = trim((string) ($entry->guid ?? $entry->id ?? ''));
                $items[] = [
                    'guid' => $guid === '' ? null : Str::limit($guid, 255, ''),
                    'title' => Str::limit(trim((string) ($entry->title ?? '')) ?: '(Untitled item)', 255, ''),
                    'url' => $this->limitTextBytes(trim($link)),
                    'author' => Str::limit(trim((string) ($entry->author->name ?? $entry->author ?? '')) ?: '', 255, '') ?: null,
                    'published_at' => $publishedAt,
                    'content' => $content === '' ? null : $content,
                    'summary' => $summary === '' ? null : $this->limitTextBytes($summary),
                ];
            }

            return $items;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function limitTextBytes(string $value): string
    {
        return mb_strcut($value, 0, 65535, 'UTF-8');
    }
}

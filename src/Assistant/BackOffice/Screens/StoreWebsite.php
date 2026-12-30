<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\BackOffice\Screens;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\Urls;
use Rovexo\CbxCore\Store\StoreRecords;

/**
 * read_store_website: reads one page of the store's own website as text - its imprint or contact page usually has
 * what Store information asks for. Only that site and its www twin: the request leaves the store's server, so a
 * page of another site is refused, and so is one that redirects away.
 *
 * A store replaces this class with `CbxCustom\Assistant\BackOffice\Screens\StoreWebsite`.
 */
class StoreWebsite
{
    /** How much of a page of the store's website the model gets, in characters */
    public const MAX_TEXT = 12000;

    public function __construct(protected StoreRecords $storeRecords, protected Urls $urls)
    {
    }

    /**
     * The store's website: Store information's, else this site's own address.
     *
     * @return string e.g. "https://www.example.com"
     */
    #[LegacyName('ConfigboxAdminAssistantScreen::getWebsiteBase')]
    public function getBase(): string
    {
        $store = Row::of($this->storeRecords->get());
        $website = ($store !== null) ? \trim($store->string('shopwebsite')) : '';

        if ($website !== '' && !\preg_match('#^https?://#i', $website)) {
            $website = 'https://' . $website;
        }

        if ($website === '' || !\parse_url($website, PHP_URL_HOST)) {
            $website = \rtrim($this->urls->getUrlBase(), '/');
        }

        $parts = \parse_url($website);
        $parts = \is_array($parts) ? $parts : [];

        return (isset($parts['scheme']) ? \strtolower($parts['scheme']) : 'https') . '://' . \strtolower($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /**
     * @param array<array-key, mixed> $input path: a path on the site or a full address on it, empty for the home page
     * @return array{text: string, isError: bool, event: array<string, mixed>|null}
     */
    public function read(array $input): array
    {
        $base = $this->getBase();
        $path = isset($input['path']) ? \trim(LooseInput::text($input['path'])) : '';
        $host = (string) \parse_url($base, PHP_URL_HOST);

        if (\preg_match('#^https?://#i', $path)) {
            $asked = \parse_url($path, PHP_URL_HOST);
            // The site itself and its www twin, nothing else: this fetches from the store's server
            if (!$asked || \ltrim($this->withoutWww(\strtolower($asked)), '.') !== $this->withoutWww($host)) {
                return ToolOutcomes::refuse('Only pages of the store\'s own website (' . $host . ') can be read.');
            }
            $url = $path;
        } else {
            $url = $base . '/' . \ltrim($path, '/');
        }

        if (!\preg_match('#^https?://[^\s]+$#i', $url)) {
            return ToolOutcomes::refuse('That is not an address.');
        }

        $page = $this->fetch($url);
        $body = $page['body'];
        $status = $page['status'];
        $finalHost = $page['finalHost'];

        if ($body === false || $status >= 400) {
            return ToolOutcomes::refuse('The page ' . $url . ' could not be read' . ($status ? ' (HTTP ' . $status . ')' : '') . '.');
        }

        // A redirect away from the site is not followed into the answer
        if ($finalHost && $this->withoutWww(\strtolower($finalHost)) !== $this->withoutWww($host)) {
            return ToolOutcomes::refuse('The page ' . $url . ' leads to another site (' . $finalHost . ').');
        }

        $shown = (string) \preg_replace('#^https?://#i', '', $url);

        return [
            'text' => 'The page ' . $url . ' says:' . "\n\n" . $this->toText($body),
            'isError' => false,
            'event' => [
                'event_type' => 'tool_call',
                'tool_name' => 'read_store_website',
                'outcome' => 'ok',
                'detail' => 'Opened ' . $shown,
                'payload' => ['label' => 'Opened ' . $shown, 'url' => $url, 'external' => true],
            ],
        ];
    }

    /**
     * A page as the text a reader sees: no scripts, styles or drawings, a line per paragraph, at most MAX_TEXT
     * characters.
     */
    protected function toText(string $body): string
    {
        $body = \substr($body, 0, 600000);
        $body = (string) \preg_replace('#<(script|style|noscript|svg)\b[^>]*>.*?</\1>#is', ' ', $body);
        $body = (string) \preg_replace('#<(br|/p|/div|/li|/h[1-6]|/tr)\b[^>]*>#i', "\n", $body);
        $text = \html_entity_decode(\strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = \trim((string) \preg_replace("/[ \t]+/", ' ', (string) \preg_replace("/\n\s*\n+/", "\n", $text)));

        return \function_exists('mb_substr') ? \mb_substr($text, 0, self::MAX_TEXT) : \substr($text, 0, self::MAX_TEXT);
    }

    /**
     * @return string A host without the "www." in front
     */
    protected function withoutWww(string $host): string
    {
        return (string) \preg_replace('/^www\./', '', $host);
    }

    /**
     * Gets a page: over http or https only, three redirects at most, ten seconds.
     *
     * @return array{body: string|false, status: int, finalHost: string|null} body: FALSE when nothing came;
     *               status: the HTTP status, 0 for none; finalHost: the host that answered after the redirects
     */
    protected function fetch(string $url): array
    {
        $curl = \curl_init($url);

        if ($curl === false) {
            return ['body' => false, 'status' => 0, 'finalHost' => null];
        }

        \curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_USERAGENT => 'CBX back-office assistant',
            CURLOPT_HTTPHEADER => ['Accept: text/html'],
        ]);
        $body = \curl_exec($curl);
        $status = \curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $effective = \curl_getinfo($curl, CURLINFO_EFFECTIVE_URL);
        $finalHost = \parse_url(\is_string($effective) ? $effective : '', PHP_URL_HOST);

        return [
            'body' => \is_string($body) ? $body : false,
            'status' => \is_numeric($status) ? (int) $status : 0,
            'finalHost' => \is_string($finalHost) ? $finalHost : null,
        ];
    }
}

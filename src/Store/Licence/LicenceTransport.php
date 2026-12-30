<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The one place a request leaves for the licence server: one POST with verified TLS, no redirects followed.
 *
 * Tests and comparisons put a class in its place that keeps the request and sends nothing. A host with an HTTP
 * client of its own, or a store that reaches the internet through a proxy, replaces this class with
 * `CbxCustom\Store\Licence\LicenceTransport`.
 */
class LicenceTransport
{
    /** Seconds to wait for the connection */
    public const CONNECT_TIMEOUT_SECONDS = 5;

    /** Seconds the licence server may take */
    public const TIMEOUT_SECONDS = 10;

    public function __construct(protected LicenceServer $server)
    {
    }

    /**
     * @return array{status: int, body: string, error: string} status 0 and the error for a request that got no
     *         answer, and for an address that is not https
     */
    #[LegacyName('ConfigboxLicense::post')]
    public function post(string $url, string $body, string $contentType): array
    {
        if (\stripos($url, 'https://') !== 0) {
            return ['status' => 0, 'body' => '', 'error' => 'The licence server must be addressed over HTTPS.'];
        }

        $handle = \curl_init($url);

        if ($handle === false) {
            return ['status' => 0, 'body' => '', 'error' => 'The request could not be prepared.'];
        }

        \curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => ['Content-Type: ' . $contentType, 'Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT_SECONDS,
            CURLOPT_TIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $raw = \curl_exec($handle);

        // The development mock is this site itself. In a container the site's name can lead to a proxy that is
        // not there, while the container's own web server has the site: try that one, TLS verified as ever.
        $serverUrl = $this->server->getUrl();

        if (
            $raw === false && \curl_errno($handle) === CURLE_COULDNT_CONNECT && $serverUrl !== '' && \strpos($url, $serverUrl) === 0
            && $this->server->isOwnMock()
        ) {
            $port = \parse_url($url, PHP_URL_PORT);
            \curl_setopt($handle, CURLOPT_CONNECT_TO, [((string) \parse_url($url, PHP_URL_HOST)) . ':' . ($port ?: 443) . ':127.0.0.1:443']);
            $raw = \curl_exec($handle);
        }

        $status = \curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

        return [
            'status' => ($raw === false) ? 0 : (\is_int($status) ? $status : 0),
            'body' => \is_string($raw) ? $raw : '',
            'error' => ($raw === false) ? \curl_error($handle) : '',
        ];
    }
}

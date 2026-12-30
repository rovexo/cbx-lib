<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Webhooks;

/**
 * The one place a webhook leaves the store: one POST to a subscription's address, no redirects followed.
 *
 * Tests and comparisons put a class in its place that keeps the request and sends nothing. A host with an HTTP
 * client of its own, or a store that sends through a proxy, replaces this class with
 * `CbxCustom\Api\Webhooks\WebhookTransport`.
 */
class WebhookTransport
{
    /** Seconds a receiver may take before the delivery counts as failed. Short: a checkout waits for it */
    public const TIMEOUT_SECONDS = 5;

    /** Seconds to wait for the connection */
    public const CONNECT_TIMEOUT_SECONDS = 3;

    /**
     * @param list<string> $headers   Header lines, "Name: value"
     * @param bool         $verifySsl Whether the receiver's certificate has to be valid
     * @param string|null  $resolve   "host:port:address" to connect to, for an address that was checked before;
     *                                the request then goes by https only. Null to look the host up
     * @return array{status: int, body: string, error: string} status 0 and the error for a request that got no answer
     */
    public function post(string $url, string $body, array $headers, bool $verifySsl, ?string $resolve = null): array
    {
        // Nothing to connect to: the answer the HTTP library would give, without asking it
        if ($url === '') {
            return ['status' => 0, 'body' => '', 'error' => 'The webhook has no address.'];
        }

        $handle = curl_init();
        $options = [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT_SECONDS,
            CURLOPT_TIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => $verifySsl,
            CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
        ];

        if ($resolve !== null) {
            $options[CURLOPT_RESOLVE] = [$resolve];
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        }

        curl_setopt_array($handle, $options);

        $responseBody = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

        return [
            'status' => \is_int($status) ? $status : 0,
            'body' => \is_string($responseBody) ? $responseBody : '',
            'error' => ($responseBody === false) ? curl_error($handle) : '',
        ];
    }
}

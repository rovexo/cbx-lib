<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The address a request came from: what the session row, the logs, geolocation and some payment connectors call the
 * visitor's address. IPv4 or IPv6.
 *
 * It is the address of the connection (REMOTE_ADDR) - never a Client-IP or X-Forwarded-For header on its own, which
 * any caller can send. Only when the connection comes from a proxy the store trusts (TrustedProxies) is that proxy's
 * X-Forwarded-For believed, read from the right: the first hop that is no trusted proxy is the visitor.
 */
class ClientAddress
{
    public function __construct(protected TrustedProxies $trustedProxies, protected CurrentRequest $currentRequest)
    {
    }

    /**
     * The address of the visitor of this request.
     *
     * @return string|null Null where there is no connection (the command line)
     */
    #[LegacyName('ConfigboxLocationHelper::getClientIpV4Address')]
    public function get(): ?string
    {
        return $this->getFrom();
    }

    /**
     * The visitor's address as a request's server values and a list of trusted proxies give it.
     *
     * @param array<array-key, mixed>|null $server What the web server set (REMOTE_ADDR, HTTP_X_FORWARDED_FOR); null for
     *                                             this request's
     * @param array<array-key, mixed>|null $trustedProxies Addresses and CIDR ranges; null for the store's own list
     * @return string|null Null without a REMOTE_ADDR
     */
    #[LegacyName('ConfigboxLocationHelper::getClientAddress')]
    public function getFrom(?array $server = null, ?array $trustedProxies = null): ?string
    {
        $server ??= $this->getServerValues();

        $remote = $server['REMOTE_ADDR'] ?? null;
        $remote = \is_scalar($remote) ? \trim((string) $remote) : '';

        if ($remote === '') {
            return null;
        }

        $trustedProxies ??= $this->trustedProxies->get();
        $forwarded = $server['HTTP_X_FORWARDED_FOR'] ?? null;

        if ($trustedProxies === [] || !$this->trustedProxies->isTrusted($remote, $trustedProxies) || !\is_scalar($forwarded) || (string) $forwarded === '' || (string) $forwarded === '0') {
            return $remote;
        }

        // From the right: each hop was added by the proxy in front of it
        $hops = \array_reverse(\array_map('trim', \explode(',', (string) $forwarded)));

        foreach ($hops as $hop) {
            // "[2001:db8::1]:443" and "203.0.113.7:443" carry a port
            if (\preg_match('/^\[([0-9a-fA-F:.]+)\](:[0-9]+)?$/', $hop, $m) === 1) {
                $hop = $m[1];
            } elseif (\preg_match('/^([0-9.]+):[0-9]+$/', $hop, $m) === 1) {
                $hop = $m[1];
            }

            // What is no address ends the chain: the last address that held is the visitor
            if (\filter_var($hop, FILTER_VALIDATE_IP) === false) {
                break;
            }

            if (!$this->trustedProxies->isTrusted($hop, $trustedProxies)) {
                return $hop;
            }

            $remote = $hop;
        }

        return $remote;
    }

    /**
     * @return array<string, string> This request's REMOTE_ADDR and HTTP_X_FORWARDED_FOR, without a host's backslashes
     */
    protected function getServerValues(): array
    {
        // The request of now: this service is shared, and a task the kernel runs has a request of its own
        $request = $this->currentRequest->get();

        return [
            'REMOTE_ADDR' => $request->getServer('REMOTE_ADDR'),
            'HTTP_X_FORWARDED_FOR' => $request->getServer('HTTP_X_FORWARDED_FOR'),
        ];
    }
}

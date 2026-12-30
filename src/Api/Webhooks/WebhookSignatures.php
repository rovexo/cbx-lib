<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Webhooks;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The signature of a delivery and the secret it is made with.
 *
 * The receiver verifies `X-CBX-Signature: t=<unix>,v1=<hex>`: v1 is HMAC-SHA256 with the subscription's secret
 * over "<t>.<raw body>"; a t older than five minutes is a replay.
 *
 * A store replaces this class with `CbxCustom\Api\Webhooks\WebhookSignatures`.
 */
class WebhookSignatures
{
    /** Seconds a signature's timestamp may be off before a receiver should refuse it */
    public const TOLERANCE = 300;

    /**
     * @param int $timestamp Seconds since 1970
     * @return string The signature header's value: t=<unix>,v1=<hmac-sha256 hex over "<t>.<body>">
     */
    #[LegacyName('ConfigboxWebhookHelper::signature')]
    public function sign(string $secret, int $timestamp, string $body): string
    {
        return 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret);
    }

    /**
     * @return string A random secret for a new subscription
     */
    #[LegacyName('ConfigboxWebhookHelper::generateSecret')]
    public function generateSecret(): string
    {
        return 'whsec_' . bin2hex(random_bytes(24));
    }
}

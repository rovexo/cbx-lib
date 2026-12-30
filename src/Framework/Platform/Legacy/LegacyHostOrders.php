<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Platform\HostOrders;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;

/**
 * The host's cart and orders as the platform object from before the interfaces gives them.
 */
class LegacyHostOrders implements HostOrders, OptionalCapability
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    /**
     * Whether a platform places orders of its own: what decides if the container has HostOrders.
     */
    public static function isSupportedBy(LegacyPlatform $platform): bool
    {
        return $platform->has('placeHostOrderForQuote');
    }

    public function fillHostCart(int $cbCartId): bool
    {
        return $this->platform->bool('fillHostCart', $cbCartId);
    }

    public function getHostCartUrl(): string
    {
        return $this->platform->string('getHostCartUrl');
    }

    public function getPunchoutHostCart(): ?object
    {
        return $this->platform->objectOrNull('getPunchoutHostCart');
    }

    public function checkHostOrderForQuote(int $quoteId, int $partyId): void
    {
        $this->platform->run('checkHostOrderForQuote', $quoteId, $partyId);
    }

    public function previewHostOrder(object $quote, ?array $lines, int $partyId): array
    {
        return LegacyPlatform::toRecord($this->platform->array('previewHostOrder', $quote, $lines, $partyId));
    }

    public function placeHostOrderForQuote(int $quoteId, int $partyId): int
    {
        return $this->platform->int('placeHostOrderForQuote', $quoteId, $partyId);
    }

    public function getHostOrderAccount(): ?array
    {
        $account = $this->platform->arrayOrNull('getHostOrderAccount');

        return ($account !== null && $account !== []) ? LegacyPlatform::toRecord($account) : null;
    }

    public function updateHostOrder(string $hostOrderRef, object $update): void
    {
        $this->platform->run('updateHostOrder', $hostOrderRef, $update);
    }

    public function cancelHostOrder(string $hostOrderRef): void
    {
        $this->platform->run('cancelHostOrder', $hostOrderRef);
    }

    public function getHostOrderAdminUrl(string $hostOrderRef): string
    {
        return $this->platform->string('getHostOrderAdminUrl', $hostOrderRef);
    }

    public function getHostOrderCharges(string $hostOrderRef): ?array
    {
        $charges = $this->platform->arrayOrNull('getHostOrderCharges', $hostOrderRef);

        return ($charges !== null) ? LegacyPlatform::toRecord($charges) : null;
    }

    public function getHostOrderChargesByRef(array $hostOrderRefs): array
    {
        $byRef = [];

        foreach ($this->platform->array('getHostOrderChargesByRef', $hostOrderRefs) as $ref => $charges) {
            if (\is_array($charges)) {
                $byRef[(string) $ref] = LegacyPlatform::toRecord($charges);
            }
        }

        return $byRef;
    }

    public function getHostOrderInvoice(string $hostOrderRef): ?array
    {
        $invoice = $this->platform->arrayOrNull('getHostOrderInvoice', $hostOrderRef);

        return ($invoice !== null) ? LegacyPlatform::toRecord($invoice) : null;
    }

    public function getHostOrderKpis(string $since30, string $since60): ?object
    {
        return $this->platform->objectOrNull('getHostOrderKpis', $since30, $since60);
    }

    public function getHostOrderWeeklyCounts(string $since): array
    {
        $counts = [];

        foreach ($this->platform->array('getHostOrderWeeklyCounts', $since) as $week => $count) {
            $counts[(int) $week] = LegacyPlatform::toInt($count);
        }

        return $counts;
    }

    public function getHostRecentOrders(int $limit): array
    {
        return LegacyPlatform::toObjects($this->platform->array('getHostRecentOrders', $limit));
    }

    public function getHostAgentPaymentMethods(): array
    {
        return LegacyPlatform::toStringMap($this->platform->array('getHostAgentPaymentMethods'));
    }

    public function getHostAgentShippingMethods(): array
    {
        return LegacyPlatform::toStringMap($this->platform->array('getHostAgentShippingMethods'));
    }

    public function getUploadDocumentSources(): array
    {
        return LegacyPlatform::toStringMap($this->platform->array('getUploadDocumentSources'));
    }
}

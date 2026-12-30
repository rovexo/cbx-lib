<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * The host's own cart and orders, on a host that runs the shop itself (Magento): a quote becomes the
 * host's order, a ConfigBox cart is copied into the host's cart, the dashboard counts the host's orders.
 *
 * Only on such a host: ask the container whether it has this interface.
 *
 * A host order is known by its number as the host shows it (`$hostOrderRef`). Methods that place or
 * change something throw a KenedoValidationException that says, in words for the customer, what stops it.
 */
interface HostOrders
{
    /**
     * Puts the lines of a ConfigBox cart into this visitor's cart of the host.
     *
     * @return bool False where the host cannot do it (yet)
     */
    #[PlatformMethod('fillHostCart')]
    public function fillHostCart(int $cbCartId): bool;

    /**
     * @return string The host's cart page; '' where it cannot be named from here
     */
    #[PlatformMethod('getHostCartUrl')]
    public function getHostCartUrl(): string;

    /**
     * @return object|null The host's cart of a PunchOut session; null where the host has none
     */
    #[PlatformMethod('getPunchoutHostCart')]
    public function getPunchoutHostCart(): ?object;

    /**
     * Whether a quote can become an order of the host for this party: builds the order without placing it.
     * Returns when it can, throws when it cannot.
     *
     * @param int $partyId The party who accepts
     */
    #[PlatformMethod('checkHostOrderForQuote')]
    public function checkHostOrderForQuote(int $quoteId, int $partyId): void;

    /**
     * What the host would charge for a quote, or for lines that are no quote yet: shipping and the
     * total with it. Builds the order without placing it.
     *
     * @param object $quote A quote's row, or the same fields of a checkout that is none yet (id 0)
     * @param list<object>|null $lines null for the quote's own
     * @return array<string, mixed> shippingNet, grandTotal, shippingTitle
     */
    #[PlatformMethod('previewHostOrder')]
    public function previewHostOrder(object $quote, ?array $lines, int $partyId): array;

    /**
     * Places the host's order for an accepted quote and makes its ConfigBox copy. Once per quote: a
     * second call gives the order that is there.
     *
     * @return int The id of the ConfigBox order (the copy)
     */
    #[PlatformMethod('placeHostOrderForQuote')]
    public function placeHostOrderForQuote(int $quoteId, int $partyId): int;

    /**
     * @return array<string, mixed>|null The shop account the last check or placement used: customerId, email,
     *         chosenAs; null when there was none
     */
    #[PlatformMethod('getHostOrderAccount')]
    public function getHostOrderAccount(): ?array;

    /**
     * Puts a changed purchase order number and addresses on an order of the host.
     *
     * @param object $update The order's fields that change
     */
    #[PlatformMethod('updateHostOrder')]
    public function updateHostOrder(string $hostOrderRef, object $update): void;

    #[PlatformMethod('cancelHostOrder')]
    public function cancelHostOrder(string $hostOrderRef): void;

    /**
     * @return string The back office's page of an order of the host; '' when there is no such order
     */
    #[PlatformMethod('getHostOrderAdminUrl')]
    public function getHostOrderAdminUrl(string $hostOrderRef): string;

    /**
     * @return array<string, mixed>|null shippingNet, grandTotal, shippingTitle; null for an unknown order
     */
    #[PlatformMethod('getHostOrderCharges')]
    public function getHostOrderCharges(string $hostOrderRef): ?array;

    /**
     * getHostOrderCharges() for many orders at once.
     *
     * @param list<string> $hostOrderRefs
     * @return array<string, array<string, mixed>> Order number => shippingNet, grandTotal, shippingTitle
     */
    #[PlatformMethod('getHostOrderChargesByRef')]
    public function getHostOrderChargesByRef(array $hostOrderRefs): array;

    /**
     * @return array<string, mixed>|null The newest invoice of an order: number, shippingNet, shippingTax;
     *         null when it has none
     */
    #[PlatformMethod('getHostOrderInvoice')]
    public function getHostOrderInvoice(string $hostOrderRef): ?array;

    /**
     * The dashboard's order figures, from the host's orders with a configured item.
     *
     * @param string $since30 'Y-m-d H:i:s' UTC, 30 days ago
     * @param string $since60 'Y-m-d H:i:s' UTC, 60 days ago
     * @return object|null ordersLast30, ordersPrev30, netValueLast30, netValuePrev30 (base currency, net)
     */
    #[PlatformMethod('getHostOrderKpis')]
    public function getHostOrderKpis(string $since30, string $since60): ?object;

    /**
     * @param string $since 'Y-m-d'
     * @return array<int, int> Year and ISO week (202651) => orders
     */
    #[PlatformMethod('getHostOrderWeeklyCounts')]
    public function getHostOrderWeeklyCounts(string $since): array;

    /**
     * @return list<object> The latest orders with a configured item: id, number, url, created_on,
     *         statusCodeString, customerDisplayName, netTotal
     */
    #[PlatformMethod('getHostRecentOrders')]
    public function getHostRecentOrders(int $limit): array;

    /**
     * @return array<string, string> Code => title of the payment methods an order placed by an agent may use
     */
    #[PlatformMethod('getHostAgentPaymentMethods')]
    public function getHostAgentPaymentMethods(): array;

    /**
     * @return array<string, string> Code => title of the shipping methods an order placed by an agent may use
     */
    #[PlatformMethod('getHostAgentShippingMethods')]
    public function getHostAgentShippingMethods(): array;

    /**
     * Where the host keeps copies of a configuration's uploaded files' references, so that an upload
     * still used by an order of the host is not cleaned away.
     *
     * @return array<string, string> Table => column
     */
    #[PlatformMethod('getUploadDocumentSources')]
    public function getUploadDocumentSources(): array;
}

<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * What the host does while the demo store is filled (`configbox:sampledata:seed`): its own side of a product, an order
 * in its own shop. For demo and test sites only.
 *
 * Ask the container whether the host has this interface.
 */
interface SampleData
{
    /**
     * Whether the host says that this is a site for trying things out.
     */
    #[PlatformMethod('sampleDataIsDemoSite')]
    public function isDemoSite(): bool;

    /**
     * A product of the demo is there: the host makes its own product for it.
     *
     * @param array<string, mixed> $entry The product's entry in sampledata/definition.php
     * @param bool $isNew Whether this run made the product
     */
    #[PlatformMethod('sampleDataAfterProduct')]
    public function afterProduct(int $productId, string $sku, array $entry, bool $isNew): void;

    /**
     * The products and the product lists of a part of the demo are there: menu items, pages.
     *
     * @param array<array-key, int> $productIds SKU => product
     * @param array<array-key, int> $listIds The definition's name for a list => list
     * @param string $layer The part of the demo
     */
    #[PlatformMethod('sampleDataAfterCatalog')]
    public function afterCatalog(array $productIds, array $listIds, string $layer): void;

    /**
     * Everything is there.
     *
     * @param array<string, mixed> $report What the run did
     */
    #[PlatformMethod('sampleDataAfterSeed')]
    public function afterSeed(array $report): void;

    /**
     * @return int|null 0 for nobody; null where the host's accounts are found by their sign-in name
     *                  (HostUsers::getUserIdByUsername())
     */
    #[PlatformMethod('sampleDataFindPlatformUserId')]
    public function findPlatformUserId(string $email): ?int;

    /**
     * Gives a demo person's account another e-mail address.
     *
     * @return bool|null False when the host did not take it; null where it cannot do that
     */
    #[PlatformMethod('sampleDataChangeUserEmail')]
    public function changeUserEmail(int $platformUserId, string $oldEmail, string $newEmail): ?bool;

    /**
     * Whether the host's shop can make an order for a quote of the demo (createHostOrder()).
     */
    #[PlatformMethod('createHostOrderForSeed')]
    public function canCreateHostOrder(): bool;

    /**
     * An order in the host's shop for a quote of the demo, worked on as far as the status says. Sends no mails.
     *
     * @param string $status pending | confirmed | shipped | completed | cancelled
     * @param string $date UTC, 'Y-m-d H:i:s'
     * @return int CBX's order; 0 when the host made none
     */
    #[PlatformMethod('createHostOrderForSeed')]
    public function createHostOrder(int $quoteId, string $status, bool $isPaid, string $date): int;
}

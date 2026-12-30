<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;
use Rovexo\CbxCore\Framework\Platform\SampleData;

/**
 * The host's side of the demo store as the platform object from before the interfaces has it.
 */
class LegacySampleData implements SampleData, OptionalCapability
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    public static function isSupportedBy(LegacyPlatform $platform): bool
    {
        foreach (['sampleDataIsDemoSite', 'sampleDataAfterProduct', 'sampleDataAfterCatalog', 'sampleDataAfterSeed', 'sampleDataFindPlatformUserId', 'sampleDataChangeUserEmail', 'createHostOrderForSeed'] as $method) {
            if ($platform->has($method)) {
                return true;
            }
        }

        return false;
    }

    public function isDemoSite(): bool
    {
        return $this->platform->bool('sampleDataIsDemoSite');
    }

    public function afterProduct(int $productId, string $sku, array $entry, bool $isNew): void
    {
        $this->platform->run('sampleDataAfterProduct', $productId, $sku, $entry, $isNew);
    }

    public function afterCatalog(array $productIds, array $listIds, string $layer): void
    {
        $this->platform->run('sampleDataAfterCatalog', $productIds, $listIds, $layer);
    }

    public function afterSeed(array $report): void
    {
        $this->platform->run('sampleDataAfterSeed', $report);
    }

    public function findPlatformUserId(string $email): ?int
    {
        // Null is for a platform without the method: one that found nobody says 0
        return $this->platform->has('sampleDataFindPlatformUserId') ? $this->platform->int('sampleDataFindPlatformUserId', $email) : null;
    }

    public function changeUserEmail(int $platformUserId, string $oldEmail, string $newEmail): ?bool
    {
        return $this->platform->has('sampleDataChangeUserEmail') ? $this->platform->bool('sampleDataChangeUserEmail', $platformUserId, $oldEmail, $newEmail) : null;
    }

    public function canCreateHostOrder(): bool
    {
        return $this->platform->has('createHostOrderForSeed');
    }

    public function createHostOrder(int $quoteId, string $status, bool $isPaid, string $date): int
    {
        return $this->platform->int('createHostOrderForSeed', $quoteId, $status, $isPaid, $date);
    }
}

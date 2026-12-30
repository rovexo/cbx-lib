<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer;

use KenedoModel;
use Rovexo\CbxCore\Framework\Cache\Cache;
use Rovexo\CbxCore\Framework\Cache\CacheEntries;
use Rovexo\CbxCore\Framework\Cache\Forgettable;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The records of the store's customer groups as the storefront reads them: the records of the groups' model,
 * with what the model's properties add after the cache (texts in the reader's language).
 *
 * All groups are one cache entry (`groups`), read once per request. CustomerGroups is where the component's
 * code asks for a group; this is what holds the records.
 */
class CustomerGroupRecords implements Forgettable
{
    /** @var array<int|string, object>|null Group id => record; null as long as nothing was read */
    protected ?array $groups = null;

    public function __construct(protected CacheEntries $entries, ProcessMemory $memory)
    {
        $memory->add($this);
    }

    /**
     * @return object|null The group (a ConfigboxGroupData); null for a group that is not there - asked for
     *                     again by every call: the entry is read anew and every group gets its texts again
     */
    #[LegacyName('ConfigboxCacheHelper::getGroupData')]
    public function get(int $groupId): ?object
    {
        if (!isset($this->groups[$groupId])) {
            $this->groups = $this->entries->remember('groups', fn (): array => $this->build());

            if ($this->groups !== []) {
                // What the properties add after the cache: it depends on the reader's language
                $properties = KenedoModel::getModel('ConfigboxModelCustomerGroups')->getProperties();

                foreach ($this->groups as $group) {
                    foreach ($properties as $property) {
                        $property->appendDataForPostCaching($group);
                    }
                }
            }
        }

        if (Cache::$building !== 0) {
            $this->entries->touch('groups');
        }

        return $this->groups[$groupId] ?? null;
    }

    /**
     * All groups as the cache keeps them, by id. Reads the model; get() is the way to a group. Also what the
     * cache's check mode builds to compare the entry with.
     *
     * @return array<int|string, object>
     */
    public function build(): array
    {
        $records = KenedoModel::getModel('ConfigboxModelCustomerGroups')->getRecords();
        $groups = [];

        foreach (\is_array($records) ? $records : [] as $record) {
            $id = $record->id ?? null;

            if (\is_int($id) || \is_string($id)) {
                $groups[$id] = $record;
            }
        }

        // Written here as well, as the loader always did (see Framework\Texts\RecordTexts::build())
        $this->entries->set('groups', $groups);

        return $groups;
    }

    /**
     * Drops the records read so far. ProcessMemory::forget() calls it.
     */
    public function forget(): void
    {
        $this->groups = null;
    }
}

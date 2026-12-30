<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Storing;

/**
 * For a field type whose value is no column of its model's table: a setting of the store, or rows of another table.
 * The type writes the value itself in store() and adds it to a record in appendDataForGetRecord(); the queries of the
 * model leave the field out, and no list can filter by it.
 *
 * Every method here is one that field types have anyway. A type that does take part in the queries (the tax rates do)
 * has its own next to this.
 */
trait KeptElsewhere
{
    /**
     * @param object $data
     * @return array{}
     */
    public function getDataKeysForBaseTable($data)
    {
        return [];
    }

    /**
     * @param string $selectAliasPrefix
     * @param string $selectAliasOverride
     * @return string[]
     */
    public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '')
    {
        return [];
    }

    /**
     * @param array<string, mixed> $filters
     * @return string[]
     */
    public function getWheres($filters)
    {
        return [];
    }

    /**
     * What is kept elsewhere can change without the record: a record out of the cache gets the value of now.
     *
     * @param object $data
     * @return void
     */
    public function appendDataForPostCaching(&$data)
    {
        $this->appendDataForGetRecord($data);
    }

    /**
     * @return string On records, not a column of the model's table
     */
    public function getStorageKind()
    {
        return 'derived';
    }
}

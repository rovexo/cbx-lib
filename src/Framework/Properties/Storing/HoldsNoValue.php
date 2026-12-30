<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Storing;

use stdClass;

/**
 * For a field type that shows something and holds nothing: a heading, an explanation, a test button, a list of
 * something. It takes no part in the model's queries, reads nothing from a request and never stands on a record.
 *
 * Every method here is one that field types have anyway; a type that needs another answer has its own next to this.
 */
trait HoldsNoValue
{
    /**
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
    }

    /**
     * @param object $data
     * @return bool There is nothing to refuse
     */
    public function check($data)
    {
        return true;
    }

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
     * @return string Part of the form only, never on a record
     */
    public function getStorageKind()
    {
        return 'layout';
    }
}

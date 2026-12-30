<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Storing;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\Request;
use stdClass;

/**
 * For a field type that stores the id of what was picked: an integer column, and "nothing picked" (sent as 0 or empty)
 * is NULL - most of these columns have a foreign key, which refuses a 0. The type says itself with
 * getDefaultNullable() whether its column takes NULL.
 */
trait KeepsRecordId
{
    /**
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        $id = Cbx::get(Request::class)->getInt($this->propertyName);
        $data->{$this->propertyName} = $id ?: null;
    }

    /**
     * @return string
     */
    public function getDefaultDataType()
    {
        return 'int unsigned';
    }
}

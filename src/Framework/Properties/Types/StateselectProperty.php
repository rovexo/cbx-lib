<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\KeepsRecordId;

use function defined;

defined('CB_VALID_ENTRY') or die();

#[LegacyName('KenedoPropertyStateselect')]
class StateselectProperty extends KenedoProperty
{
    use KeepsRecordId;

    /**
     * @var string|null Name of the field with the country the states belong to
     */
    protected $countryFieldName;

    /**
     * A state reference is nullable unless declared otherwise: "no selection" comes in as 0 or empty
     * and is stored as NULL (see getDataFromRequest()), and most state_id columns carry real FK
     * constraints that refuse a 0.
     *
     * DECLARED HERE, NOT PER DEFINITION. Without it the property was declared NOT NULL, so the
     * NOT-NULL coercion in KenedoModel::store() turned "no state" into 0 on the way to the database:
     * a 500 on the FK-bearing shopdata table, and a silent bogus 0 on the users table, which has no
     * FK to catch it. Its sibling countryselect always declared this.
     *
     * @return bool
     */
    public function getDefaultNullable()
    {
        return true;
    }
}

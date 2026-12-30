<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Models;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use stdClass;

#[LegacyName('ConfigboxModelCustomerForm')]
class CustomerFormModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'customerform';

    /**
     * @param int $countryId
     * @return list<stdClass> The published ones
     */
    public function getStates($countryId)
    {
        return $this->getPlaces('SELECT * FROM `#__cbx_states` WHERE `country_id` = %d AND `published` = 1 ORDER BY `ordering`, `name`', $countryId);
    }

    /**
     * @param int $stateId
     * @return list<stdClass> The published ones
     */
    public function getCounties($stateId)
    {
        return $this->getPlaces('SELECT * FROM `#__cbx_counties` WHERE `state_id` = %d AND `published` = 1 ORDER BY `ordering`, `county_name`', $stateId);
    }

    /**
     * @param int $countyId
     * @return list<stdClass> The published ones
     */
    public function getCities($countyId)
    {
        return $this->getPlaces('SELECT * FROM `#__cbx_cities` WHERE `county_id` = %d AND `published` = 1 ORDER BY `ordering`, `city_name`', $countyId);
    }

    /**
     * @param string $sql With %d for the parent's id
     * @param int|string|null $parentId
     * @return list<stdClass>
     */
    protected function getPlaces($sql, $parentId)
    {
        $db = KenedoPlatform::getDb();
        $db->setQuery(\sprintf($sql, (int) $parentId));

        return \array_values($db->loadObjectList());
    }
}

<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Models;

use ConfigboxRecordSalutation;
use ConfigboxWriteSalutation;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * @method ConfigboxRecordSalutation|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordSalutation[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteSalutation getDataFromRequest()
 */
#[LegacyName('ConfigboxModelSalutations')]
class SalutationsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'salutations';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'salutation';
    }

    /**
     * @return string Table used for storage
     */
    public function getTableName()
    {
        return '#__cbx_salutations';
    }

    /**
     * @return string Name of the table's primary key
     */
    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id',
            'type' => 'id',
            'default' => 0,
            'label' => KText::_('ID'),
            'positionList' => 10,
            'positionForm' => 100,
        ];

        $propDefs['title'] = [
            'name' => 'title',
            'label' => KText::_('Title'),
            'type' => 'translatable',
            'langType' => 55,
            'required' => 1,
            'positionList' => 20,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminsalutations',
            'positionForm' => 200,
            'apiTitle' => 'Salutation',
            'apiDescription' => 'The form of address as it appears in documents and forms.',
        ];

        $propDefs['gender'] = [
            'name' => 'gender',
            'label' => KText::_('Gender'),
            'type' => 'radio',
            'choices' => [0 => KText::_('Unspecified'), 1 => KText::_('Male'), 2 => KText::_('Female')],
            'default' => 0,
            'tooltip' => KText::_('Use this to store whether the user is male or female.'),
            'positionList' => 30,
            'listCellWidth' => '50px',
            'positionForm' => 300,
            'apiTitle' => 'Gender',
            'apiDescription' => 'Gender this salutation implies, used to select the right form of address in generated documents.',
        ];

        return $propDefs;

    }

}

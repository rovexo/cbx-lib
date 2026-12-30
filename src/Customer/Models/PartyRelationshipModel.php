<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Models;

use ConfigboxCommerceEnums;
use ConfigboxCommerceHelper;
use ConfigboxRecordPartyRelationship;
use ConfigboxWritePartyRelationship;
use Rovexo\CbxCore\Customer\Models\PartyRelationshipModel as ConfigboxModelPartyRelationship;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

/**
 * ConfigboxModelPartyRelationship — a person↔organization edge (cbx_party_relationship).
 *
 * Makes a company customer with several contact people representable: a person party links to an
 * organization party via `relation` (works_at / contact_of / parent_of), effective-dated.
 *
 * Both from_party_id and to_party_id target cbx_party -> duplicate-target FKs -> both are pseudo-joins
 * (see the spec §8 and join.php:230 alias collision).
  * @method ConfigboxRecordPartyRelationship|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordPartyRelationship[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWritePartyRelationship getDataFromRequest()
 */
#[LegacyName('ConfigboxModelPartyRelationship')]
class PartyRelationshipModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'partyrelationship';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'party-relationship';
    }

    public function getTableName()
    {
        return '#__cbx_party_relationship';
    }

    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id', 'type' => 'id', 'default' => 0, 'label' => KText::_('ID'),
            'positionList' => 10, 'canSortBy' => true, 'positionForm' => 10000,
        ];

        $propDefs['from_party_id'] = [
            'name' => 'from_party_id',
            'label' => KText::_('COMMERCE2_REL_LABEL_FROM'),
            'tooltip' => KText::_('COMMERCE2_REL_TOOLTIP_FROM'),
            'type' => 'join',
            'isPseudoJoin' => true,
            'propNameKey' => 'id',
            'propNameDisplay' => 'display_name',
            'modelClass' => 'ConfigboxModelParty',
            'modelMethod' => 'getRecords',
            'required' => 1,
            'positionList' => 20,
            'positionForm' => 20000,
        ];

        $propDefs['to_party_id'] = [
            'name' => 'to_party_id',
            'label' => KText::_('COMMERCE2_REL_LABEL_TO'),
            'tooltip' => KText::_('COMMERCE2_REL_TOOLTIP_TO'),
            'type' => 'join',
            'isPseudoJoin' => true,
            'propNameKey' => 'id',
            'propNameDisplay' => 'display_name',
            'modelClass' => 'ConfigboxModelParty',
            'modelMethod' => 'getRecords',
            'required' => 1,
            'positionList' => 30,
            'positionForm' => 30000,
        ];

        $propDefs['relation'] = [
            'name' => 'relation',
            'label' => KText::_('COMMERCE2_REL_LABEL_RELATION'),
            'type' => 'dropdown',
            'choices' => ConfigboxCommerceEnums::partyRelation(),
            'default' => 'works_at',
            'addDropdownFilter' => true,
            'positionList' => 40,
            'positionForm' => 40000,
            'apiTitle' => 'Relationship type',
            'apiDescription' => 'How the person relates to the organization, e.g. employee or authorised buyer.',
        ];

        $propDefs['is_primary'] = [
            'name' => 'is_primary',
            'label' => KText::_('COMMERCE2_REL_LABEL_PRIMARY'),
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 50000,
            'apiTitle' => 'Primary contact',
            'apiDescription' => 'Whether this person is the main contact for the organization. At most one relationship per organization should carry it.',
        ];

        $propDefs['valid_from'] = [
            'name' => 'valid_from', 'label' => KText::_('COMMERCE2_LABEL_VALID_FROM'),
            'type' => 'datetime', 'required' => 0, 'positionForm' => 60000,
            'apiTitle' => 'Valid from',
            'apiDescription' => 'Date the relationship takes effect. Empty means it is already in effect.',
        ];
        $propDefs['valid_to'] = [
            'name' => 'valid_to', 'label' => KText::_('COMMERCE2_LABEL_VALID_TO'),
            'type' => 'datetime', 'required' => 0, 'positionForm' => 60100,
            'apiTitle' => 'Valid until',
            'apiDescription' => 'Date the relationship lapses. Empty means it does not lapse.',
        ];

        $propDefs['created_at'] = [
            'name' => 'created_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 900000,
            'label' => KText::_('COMMERCE2_LABEL_CREATED_AT', 'Created'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_CREATED_AT', 'When this record was first written. Set once, on insert, and maintained automatically - never send it.'),
        ];
        $propDefs['updated_at'] = [
            'name' => 'updated_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 900100,
            'label' => KText::_('COMMERCE2_LABEL_UPDATED_AT', 'Last changed'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_UPDATED_AT', 'When this record was last written. Maintained automatically - never send it.'),
        ];

        return $propDefs;
    }

    /**
     * @param stdClass $data
     * @return bool
     */
    public function prepareForStorage($data)
    {

        ConfigboxCommerceHelper::stampTimestamps($data);

        return parent::prepareForStorage($data);
    }

}

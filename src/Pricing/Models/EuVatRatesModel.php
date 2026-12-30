<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Models;

use ConfigboxCacheHelper;
use ConfigboxEuVatRates;
use ConfigboxTaxRates;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use stdClass;

use function strpos;

/**
 * The EU VAT rate table (ConfigboxEuVatRates): one rate of one category in one member state, from a day on.
 *
 * Seeded by migration 3.8.405 (is_seed = 1, later migrations keep such rows up to date); a row the store edits or
 * adds is its own (is_seed = 0) and no migration touches it again. A store adds a row with a later "valid from" day
 * for a rate change that is announced.
 */
#[LegacyName('ConfigboxModelEuVatRates')]
class EuVatRatesModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'euvatrates';

    public function getEntityName()
    {
        return 'eu-vat-rate';
    }

    public function getTableName()
    {
        return '#__cbx_eu_vat_rate';
    }

    public function getTableKey()
    {
        return 'id';
    }

    /**
     * The member states with their names, for the country choice.
     *
     * @return string[] ISO code => name
     */
    public static function getCountryChoices()
    {
        $choices = [];
        foreach (ConfigboxEuVatRates::COUNTRIES as $code) {
            $name = ConfigboxEuVatRates::memberStateName($code);
            $choices[$code] = ($name !== $code) ? $name.' ('.$code.')' : $code;
        }
        return $choices;
    }

    /**
     * The list's "Valid from": the day as the reader's locale writes it (Jan 1, 2026), not as stored (2026-01-01).
     *
     * @param stdClass $record
     * @return string HTML
     */
    public static function getListDate($record)
    {
        $value = (string) ($record->valid_from ?? '');
        if ($value === '' || strpos($value, '0000-00-00') === 0) {
            return '';
        }
        return hsc(KenedoTimeHelper::getFormattedOnly($value, 'date'));
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] =  [
            'name' => 'id',
            'label' => KText::_('ID'),
            'type' => 'id',
            'default' => 0,
            'positionList' => 10,
            'canSortBy' => true,
            'positionForm' => 100,
        ];

        $propDefs['country_code'] =  [
            'name' => 'country_code',
            'label' => KText::_('EU_VAT_RATE_COUNTRY', 'Country'),
            'type' => 'dropdown',
            'choices' => self::getCountryChoices(),
            'searchable' => true,
            'required' => 1,
            'positionList' => 20,
            'canSortBy' => true,
            'addDropdownFilter' => true,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'admineuvatrates',
            'positionForm' => 200,
            'apiTitle' => 'Country',
            'apiDescription' => 'The member state, as its ISO 3166 code (GR for Greece).',
        ];

        $propDefs['category'] =  [
            'name' => 'category',
            'label' => KText::_('EU_VAT_RATE_CATEGORY', 'Rate'),
            // "Rate" beside "VAT rate" read as the same column twice in the list
            'labelList' => KText::_('EU_VAT_RATE_CATEGORY_LIST', 'Kind of rate'),
            'type' => 'dropdown',
            'choices' => ConfigboxEuVatRates::getCategoryChoices(false),
            'required' => 1,
            'positionList' => 30,
            'canSortBy' => true,
            'addDropdownFilter' => true,
            'positionForm' => 300,
            'apiTitle' => 'Rate category',
            'apiDescription' => 'Which of the country\'s rates: `standard`, `reduced`, `reduced_low` (the lower of two reduced rates), `super_reduced`, `zero` or `parking`. Tax classes name one (their EU rate category).',
        ];

        $propDefs['rate'] =  [
            'name' => 'rate',
            'label' => KText::_('EU_VAT_RATE_RATE', 'VAT rate'),
            'type' => 'number',
            'unit' => '%',
            'required' => 1,
            'positionList' => 40,
            'canSortBy' => true,
            'positionForm' => 400,
            'apiTitle' => 'Rate',
            'apiDescription' => 'The rate in percent.',
        ];

        $propDefs['valid_from'] =  [
            'name' => 'valid_from',
            'dataType' => 'date',
            'label' => KText::_('EU_VAT_RATE_VALID_FROM', 'Valid from'),
            'tooltip' => KText::_('EU_VAT_RATE_VALID_FROM_TOOLTIP', 'The day the rate takes effect. For an announced change, add a row with the new rate and its day – the shop switches on that day by itself.'),
            'type' => 'datetime',
            'listValue' => [__CLASS__, 'getListDate'],
            'required' => 1,
            'positionList' => 50,
            'canSortBy' => true,
            'positionForm' => 500,
            'apiTitle' => 'Valid from',
            'apiDescription' => 'The day (Y-m-d) the rate takes effect; the latest row on or before a day is the rate of that day.',
        ];

        $propDefs['note'] =  [
            'name' => 'note',
            'label' => KText::_('EU_VAT_RATE_NOTE', 'Note'),
            'type' => 'string',
            'nullable' => true,
            'required' => 0,
            'positionList' => 60,
            'positionForm' => 600,
            'apiTitle' => 'Note',
            'apiDescription' => 'What the rate applies to (basic foods, a region of its own ...).',
        ];

        $propDefs['source'] =  [
            'readNullable' => true,
            'name' => 'source',
            'label' => KText::_('EU_VAT_RATE_SOURCE', 'Source'),
            'tooltip' => KText::_('EU_VAT_RATE_SOURCE_TOOLTIP', 'Where the rate comes from. Rates supplied with CBX name the European Commission\'s database and the day it was read.'),
            'type' => 'string',
            'required' => 0,
            // Not in the list: the same long line on every supplied row; the form shows it
            'positionForm' => 700,
            'apiTitle' => 'Source',
            'apiDescription' => 'Where the rate comes from, with the day it was read.',
        ];

        $propDefs['is_seed'] =  [
            'name' => 'is_seed',
            'label' => KText::_('EU_VAT_RATE_IS_SEED', 'Supplied with CBX'),
            'tooltip' => KText::_('EU_VAT_RATE_IS_SEED_TOOLTIP', 'Updates of CBX keep rates they supplied up to date. Once you change a rate it is yours and updates leave it alone.'),
            'type' => 'boolean',
            'default' => 0,
            'positionList' => 80,
            'positionForm' => 800,
            'apiTitle' => 'Supplied with ConfigBox',
            'apiDescription' => 'Whether updates keep the row up to date (true) or the store changed it (false). Writing a row makes it the store\'s.',
        ];

        return $propDefs;
    }

    /**
     * A row the store writes is its own: no update changes it again (ConfigboxEuVatRates::seed()).
     */
    public function store($data)
    {
        $data->is_seed = 0;
        $response = parent::store($data);
        ConfigboxEuVatRates::forget();
        ConfigboxTaxRates::forget();
        ConfigboxCacheHelper::purgeCacheAfterChanges();
        return $response;
    }

    public function delete($ids)
    {
        $response = parent::delete($ids);
        ConfigboxEuVatRates::forget();
        ConfigboxTaxRates::forget();
        ConfigboxCacheHelper::purgeCacheAfterChanges();
        return $response;
    }

}

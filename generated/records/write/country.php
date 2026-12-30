<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Store\Models\CountriesModel::getPropertyDefinitions()
 * Table:      #__cbx_countries
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Store\Models\CountriesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_countries record - the storage-data object
 * Rovexo\CbxCore\Store\Models\CountriesModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordCountry.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string      $country_2_code              ISO alpha-2 — ISO 3166-1 alpha-2 code, e.g. `DE`. What addresses store.
 * @property string      $country_3_code              ISO alpha-3 — ISO 3166-1 alpha-3 code, e.g. `DEU`.
 * @property string      $country_name                Name — The country's name as shown to customers.
 * @property string      $custom_1                    Custom field 1 — Free-text slot for integrations. Not interpreted by ConfigBox.
 * @property string      $custom_2                    Custom field 2 — Free-text slot for integrations. Not interpreted by ConfigBox.
 * @property string      $custom_3                    Custom field 3 — Free-text slot for integrations. Not interpreted by ConfigBox.
 * @property string      $custom_4                    Custom field 4 — Free-text slot for integrations. Not interpreted by ConfigBox.
 * @property string|null $custom_translatable_1_de_DE de-DE text of `custom_translatable_1`; NULL when the request did not carry it
 * @property string|null $custom_translatable_1_en_GB en-GB text of `custom_translatable_1`; NULL when the request did not carry it
 * @property string|null $custom_translatable_2_de_DE de-DE text of `custom_translatable_2`; NULL when the request did not carry it
 * @property string|null $custom_translatable_2_en_GB en-GB text of `custom_translatable_2`; NULL when the request did not carry it
 * @property int|string  $id                          Identifies the record on an update; empty or absent on a create.
 * @property bool|string $in_eu_vat_area              In EU VAT area — Whether the country is inside the EU VAT area. Drives reverse-charge determination, which is why it does not simply follow EU membership - some territories differ.
 * @property int|string  $ordering                    Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property bool|string $published                   Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront.
 * @property string      $tax_class_rates             Tax rates — This country's own rate per tax class, in percent - 0 means no tax is charged there, an empty value that the place has no rate of its own (sent as `tax_rate_tcr_<taxClassId>`, with a tax code as `tax_code_tcr_<taxClassId>`). It replaces the class's default rate for addresses in this country unless their state, county or city has a rate of its own: the most specific place wins, rates are never added.
 * @property string      $timezone                    Time zone — IANA time zone name for customers whose address is in this country (unless their state has one, or they chose their own). Empty: the country's only zone, if it has exactly one.
 * @property bool|string $vat_free                    VAT free — Whether sales to this country are exempt from VAT.
 * @property array       $zones                       Zones — The zones this country belongs to, as `zone` ids. Array of referenced ids.
 *
 * Assembled under OTHER keys, so they carry no property of their own here:
 *   - tax_class_rates — taxclassrates from `tax_rate_tcr_<taxClassId>` / `tax_code_tcr_<taxClassId>`
 */
class ConfigboxWriteCountry extends stdClass {}

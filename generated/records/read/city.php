<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Store\Models\CitiesModel::getPropertyDefinitions()
 * Table:      #__cbx_cities
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Store\Models\CitiesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_cities record, as returned by
 * Rovexo\CbxCore\Store\Models\CitiesModel::getRecord() and ::getRecords().
 *
 * getRecord() and getRecords() HYDRATE into this class (KenedoModel::hydrateRecord()); it
 * extends stdClass so dynamic properties stay allowed and consumers keep their loose ways.
 * It holds shape only - no methods, no logic, ever (see the type-generation docs).
 * Numeric columns arrive as real ints and floats - KenedoModel::castRecordValues() converts
 * them on read. Everything else is a string; the column type each field maps to is noted.
 *
 * THIS IS THE IN-PROCESS SHAPE, NOT THE API RESPONSE. The API projects a record before
 * answering (ConfigboxApiRecord::project): translatables become a language map and lose the
 * flat <field>_<languageTag> keys below, and writeOnly fields are dropped. What a client
 * receives is generated/schemas/read/city.json.
 *
 * @property string  $city_name                                                                           Name — The city or town name. [varchar(255) NOT NULL; form-required]
 * @property int     $county_id                                                                           County — The county this city belongs to. [int unsigned NOT NULL; form-required; references county]
 * @property ?string $county_id_display_value                                                             derived; display value of the referenced record, NULL when unset
 * @property ?string $county_name                                                                         derived; selected by the `county_id` property, uncast, NULL when its join finds nothing
 * @property ?int    $joinedby_county_id_to_counties_joinedby_state_id_to_states_country_id               derived; selected by the `county_id` property, cast like its source column, NULL when its join finds nothing
 * @property ?string $joinedby_county_id_to_counties_joinedby_state_id_to_states_country_id_display_value derived; selected by the `county_id` property, uncast, NULL when its join finds nothing
 * @property ?string $joinedby_county_id_to_counties_joinedby_state_id_to_states_country_name             derived; selected by the `county_id` property, uncast, NULL when its join finds nothing
 * @property ?string $joinedby_county_id_to_counties_name                                                 derived; selected by the `county_id` property, uncast, NULL when its join finds nothing
 * @property ?int    $joinedby_county_id_to_counties_state_id                                             derived; selected by the `county_id` property, cast like its source column, NULL when its join finds nothing
 * @property ?string $joinedby_county_id_to_counties_state_id_display_value                               derived; selected by the `county_id` property, uncast, NULL when its join finds nothing
 * @property string  $custom_1                                                                            Custom field 1 — Free-text slot for integrations. Not interpreted by ConfigBox. [text NOT NULL]
 * @property string  $custom_2                                                                            Custom field 2 — Free-text slot for integrations. Not interpreted by ConfigBox. [text NOT NULL]
 * @property string  $custom_3                                                                            Custom field 3 — Free-text slot for integrations. Not interpreted by ConfigBox. [text NOT NULL]
 * @property string  $custom_4                                                                            Custom field 4 — Free-text slot for integrations. Not interpreted by ConfigBox. [text NOT NULL]
 * @property int     $id                                                                                  ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property int     $ordering                                                                            Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int unsigned NOT NULL]
 * @property string  $published                                                                           Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [varchar(1) NOT NULL; logical: boolean]
 * @property ?string $tax2_compound_tcr_1                                                                 derived; selected by the `tax_class_rates` property, uncast, NULL when its join finds nothing
 * @property ?string $tax2_name_tcr_1                                                                     derived; selected by the `tax_class_rates` property, uncast, NULL when its join finds nothing
 * @property ?string $tax2_rate_tcr_1                                                                     derived; selected by the `tax_class_rates` property, uncast, NULL when its join finds nothing
 * @property ?string $tax_code_tcr_1                                                                      derived; selected by the `tax_class_rates` property, uncast, NULL when its join finds nothing
 * @property ?string $tax_name_tcr_1                                                                      derived; selected by the `tax_class_rates` property, uncast, NULL when its join finds nothing
 * @property ?string $tax_rate_tcr_1                                                                      derived; selected by the `tax_class_rates` property, uncast, NULL when its join finds nothing
 */
class ConfigboxRecordCity extends stdClass {}

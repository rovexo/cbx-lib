<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Customer\Models\SalesPartnerTerritoriesModel::getPropertyDefinitions()
 * Table:      #__cbx_sales_partner_territory
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Customer\Models\SalesPartnerTerritoriesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_sales_partner_territory record - the storage-data object
 * Rovexo\CbxCore\Customer\Models\SalesPartnerTerritoriesModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordSalesPartnerTerritory.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string          $country_code     Country — The country of the territory, as an ISO 3166-1 alpha-2 code (AT, DE, US).
 * @property string          $created_at       Created at — When the record was created (UTC).
 * @property int|string      $id               Identifies the record on an update; empty or absent on a create.
 * @property string          $region_code      Region — The state or province, as an ISO 3166-2 code (AT-4, US-CA). Empty = the whole country.
 * @property int|string|null $sales_partner_id Sales partner — The sales partner the territory is assigned to.
 * @property string          $updated_at       Updated at — When the record was last changed (UTC).
 */
class ConfigboxWriteSalesPartnerTerritory extends stdClass {}

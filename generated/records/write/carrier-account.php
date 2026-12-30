<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Sales\Models\CarrierAccountsModel::getPropertyDefinitions()
 * Table:      #__cbx_carrier_accounts
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Sales\Models\CarrierAccountsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_carrier_accounts record - the storage-data object
 * Rovexo\CbxCore\Sales\Models\CarrierAccountsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordCarrierAccount.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property int|string      $id             Identifies the record on an update; empty or absent on a create.
 * @property bool|string     $is_active      Active — Whether the checkout and quotes ask this account for prices.
 * @property bool|string     $is_test        Test mode — Whether the carrier's test system is asked. Its prices are not real.
 * @property float|string    $markup_fixed   Markup per order — Added once per order after the percentage, net, in the store's base currency.
 * @property float|string    $markup_percent Markup in percent — Added to the carrier's price; negative for a discount.
 * @property string          $module_key     Carrier module — Which module asks for prices: `usps`, `canadapost`, `easypost`, `sendcloud`, or one the store added. The module's own settings are posted as `carriersetting_<module>_<field>`.
 * @property int|string      $ordering       Ordering — The place of the account among the others.
 * @property string          $services       Services offered — The carrier's service codes offered to buyers, one per line. Empty for all.
 * @property int|string|null $taxclass_id    Tax class — Tax class applied to the carrier's prices.
 * @property string          $title          Title — How the account is named in the back office. Buyers do not see it.
 *
 * Not part of this object - these property types assemble no value of their own:
 *   - settings (partsourcesettings)
 */
class ConfigboxWriteCarrierAccount extends stdClass {}

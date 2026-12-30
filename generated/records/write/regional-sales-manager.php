<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Customer\Models\RegionalSalesManagersModel::getPropertyDefinitions()
 * Table:      #__cbx_regional_sales_manager
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Customer\Models\RegionalSalesManagersModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_regional_sales_manager record - the storage-data object
 * Rovexo\CbxCore\Customer\Models\RegionalSalesManagersModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordRegionalSalesManager.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string      $created_at   Created at — When the record was created (UTC).
 * @property string      $display_name Name — First and last name together. Written by the system from the two name fields. Read-only.
 * @property string      $email        E-mail — The manager's e-mail address, shown to the partners they look after.
 * @property string      $first_name   First name — The manager's first name.
 * @property int|string  $id           Identifies the record on an update; empty or absent on a create.
 * @property string      $last_name    Last name — The manager's last name.
 * @property string      $notes        Notes — Internal notes about the manager. Never shown to partners.
 * @property string      $phone        Phone — The manager's phone number. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known.
 * @property bool|string $published    Active — Whether the manager can be chosen for a sales partner.
 * @property string      $updated_at   Updated at — When the record was last changed (UTC).
 *
 * Not part of this object - these property types assemble no value of their own:
 *   - platform_user_id (backofficeuser)
 *   - sales_partners (childentries)
 */
class ConfigboxWriteRegionalSalesManager extends stdClass {}

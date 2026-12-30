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
 * Shape of one #__cbx_regional_sales_manager record, as returned by
 * Rovexo\CbxCore\Customer\Models\RegionalSalesManagersModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/regional-sales-manager.json.
 *
 * @property ?string $created_at       Created at — When the record was created (UTC). [datetime NULL]
 * @property string  $display_name     Name — First and last name together. Written by the system from the two name fields. Read-only. [varchar(255) NOT NULL]
 * @property ?string $email            E-mail — The manager's e-mail address, shown to the partners they look after. [varchar(255) NULL]
 * @property string  $first_name       First name — The manager's first name. [varchar(255) NOT NULL; form-required]
 * @property int     $id               ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string  $last_name        Last name — The manager's last name. [varchar(255) NOT NULL; form-required]
 * @property ?string $notes            Notes — Internal notes about the manager. Never shown to partners. [varchar(255) NULL]
 * @property ?string $phone            Phone — The manager's phone number. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known. [varchar(255) NULL]
 * @property ?int    $platform_user_id Back-office user — ID of the host's back-office user who is this manager (Joomla user, WordPress user, Magento admin user - not a storefront customer). While set, that user sees only this manager's sales partners in the back office, unless they hold the host's highest privilege. Empty for a contact who does not sign in. A user can be linked to one manager. [int unsigned NULL]
 * @property string  $published        Active — Whether the manager can be chosen for a sales partner. [tinyint(1) NOT NULL; logical: boolean]
 * @property ?string $updated_at       Updated at — When the record was last changed (UTC). [datetime NULL]
 */
class ConfigboxRecordRegionalSalesManager extends stdClass {}

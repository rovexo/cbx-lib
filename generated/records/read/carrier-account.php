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
 * Shape of one #__cbx_carrier_accounts record, as returned by
 * Rovexo\CbxCore\Sales\Models\CarrierAccountsModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/carrier-account.json.
 *
 * @property int     $id                        ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string  $is_active                 Active — Whether the checkout and quotes ask this account for prices. [varchar(1) NOT NULL; logical: boolean]
 * @property string  $is_test                   Test mode — Whether the carrier's test system is asked. Its prices are not real. [varchar(1) NOT NULL; logical: boolean]
 * @property float   $markup_fixed              Markup per order — Added once per order after the percentage, net, in the store's base currency. [decimal(20,4) NOT NULL]
 * @property float   $markup_percent            Markup in percent — Added to the carrier's price; negative for a discount. [decimal(10,4) NOT NULL]
 * @property string  $module_key                Carrier module — Which module asks for prices: `usps`, `canadapost`, `easypost`, `sendcloud`, or one the store added. The module's own settings are posted as `carriersetting_<module>_<field>`. [varchar(60) NOT NULL; form-required; logical: enum]
 * @property int     $ordering                  Ordering — The place of the account among the others. [int NOT NULL]
 * @property ?string $services                  Services offered — The carrier's service codes offered to buyers, one per line. Empty for all. [text NULL]
 * @property ?string $settings                  Settings — The module's settings together. Write-only: post the fields as `carriersetting_<module>_<field>` instead. [mediumtext NULL; sensitive - on this server-side record, but stripped from every API read]
 * @property ?int    $taxclass_id               Tax class — Tax class applied to the carrier's prices. [int unsigned NULL; references tax-class]
 * @property ?string $taxclass_id_display_value derived; display value of the referenced record, NULL when unset
 * @property string  $title                     Title — How the account is named in the back office. Buyers do not see it. [varchar(200) NOT NULL; form-required]
 */
class ConfigboxRecordCarrierAccount extends stdClass {}

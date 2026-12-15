<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     ConfigboxModelPaymentProvider::getPropertyDefinitions()
 * Table:      #__cbx_payment_provider
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * ConfigboxModelPaymentProvider, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_payment_provider record, as returned by
 * ConfigboxModelPaymentProvider::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/payment-provider.json.
 *
 * @property ?string $created_at   Created — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL]
 * @property int     $id           ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property int     $ordering     Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL]
 * @property string  $provider_key Provider key — Identifier of the connector implementation this record configures. Must match a connector the store ships. [varchar(64) NOT NULL; form-required; logical: enum]
 * @property string  $published    Published — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [tinyint(1) NOT NULL; logical: boolean]
 * @property ?string $settings     Settings — The provider's credentials and options (API keys, webhook secret, test mode), as the provider's form sets them. [longtext NULL; sensitive - on this server-side record, but stripped from every API read]
 * @property string  $test_mode    Test mode — Whether the provider runs against its sandbox. Payments taken in test mode are not real. [varchar(1) NOT NULL; logical: boolean]
 * @property string  $title        Name — Identifies the provider in the admin. Not shown to customers. [varchar(255) NOT NULL]
 * @property ?string $updated_at   Last changed — When this record was last written. Maintained automatically - never send it. [datetime NULL]
 */
class ConfigboxRecordPaymentProvider extends stdClass {}

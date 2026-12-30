<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Payment\Models\CommercePaymentModel::getPropertyDefinitions()
 * Table:      #__cbx_payment
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Payment\Models\CommercePaymentModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_payment record, as returned by
 * Rovexo\CbxCore\Payment\Models\CommercePaymentModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/payment.json.
 *
 * @property float   $amount         Amount — The amount of this payment, as a decimal in `currency`. [decimal(20,4) NOT NULL]
 * @property ?string $created_at     Created — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL]
 * @property string  $currency       Currency — ISO 4217 code the amount is expressed in. [char(3) NOT NULL]
 * @property int     $id             ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property int     $order_id       Order — The order this payment settles. [int unsigned NOT NULL; form-required]
 * @property ?int    $provider_id    Payment provider — The provider this payment was taken through. [int unsigned NULL]
 * @property string  $provider_key   Provider key — Identifier of the payment connector that handled this payment, as registered in the store. [varchar(64) NOT NULL]
 * @property string  $status         Status — Where the payment stands - authorised, captured, refunded or failed. [varchar(16) NOT NULL; logical: enum]
 * @property ?string $transaction_id Provider transaction — The provider's own reference for this payment. What you quote when reconciling with them. [varchar(191) NULL]
 * @property ?string $updated_at     Last changed — When this record was last written. Maintained automatically - never send it. [datetime NULL]
 */
class ConfigboxRecordPayment extends stdClass {}

<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Customer\Models\AddressModel::getPropertyDefinitions()
 * Table:      #__cbx_address
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Customer\Models\AddressModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_address record, as returned by
 * Rovexo\CbxCore\Customer\Models\AddressModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/address.json.
 *
 * @property string  $city                   City — City or town name. [varchar(255) NOT NULL]
 * @property string  $country_code           Country — ISO 3166-1 alpha-2 country code (e.g. US, CA, DE). [char(2) NOT NULL]
 * @property ?string $created_at             Created — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL]
 * @property string  $email                  Email — Contact address for this delivery. [varchar(255) NOT NULL]
 * @property int     $id                     ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string  $label                  Label — Short name distinguishing this address from the party's others, e.g. `HQ`. [varchar(255) NOT NULL]
 * @property string  $line1                  Address line 1 — Street and number. [varchar(255) NOT NULL]
 * @property string  $line2                  Address line 2 — Additional address line. [varchar(255) NOT NULL]
 * @property string  $organization           Company — Company name on the address, when delivering to a business. [varchar(255) NOT NULL]
 * @property ?int    $party_id               Party — The party this address belongs to. [int unsigned NULL; form-required; references party]
 * @property ?string $party_id_display_value derived; display value of the referenced record, NULL when unset
 * @property string  $phone                  Phone — Contact number for this delivery. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known. [varchar(255) NOT NULL]
 * @property string  $postal_code            Postal code — Postal or ZIP code. [varchar(255) NOT NULL]
 * @property string  $recipient_name         Recipient — Name the delivery is addressed to. [varchar(255) NOT NULL]
 * @property string  $subdivision_code       State / Province / Region — ISO 3166-2 subdivision code (e.g. US-CA, DE-BY). Required for US and Canadian tax. [varchar(255) NOT NULL]
 * @property string  $tax_id                 Tax ID — The ship-to VAT/ABN. Authoritative for tax determination. [varchar(255) NOT NULL]
 * @property string  $tax_id_type            Tax ID type — Which scheme `tax_id` belongs to. [varchar(50) NOT NULL; logical: enum]
 * @property ?string $updated_at             Last changed — When this record was last written. Maintained automatically - never send it. [datetime NULL]
 */
class ConfigboxRecordAddress extends stdClass {}

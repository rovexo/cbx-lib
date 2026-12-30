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
 * WRITE shape of one #__cbx_address record - the storage-data object
 * Rovexo\CbxCore\Customer\Models\AddressModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordAddress.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string          $city             City — City or town name.
 * @property string          $country_code     Country — ISO 3166-1 alpha-2 country code (e.g. US, CA, DE).
 * @property string          $created_at       Created — When this record was first written. Set once, on insert, and maintained automatically - never send it.
 * @property string          $email            Email — Contact address for this delivery.
 * @property int|string      $id               Identifies the record on an update; empty or absent on a create.
 * @property string          $label            Label — Short name distinguishing this address from the party's others, e.g. `HQ`.
 * @property string          $line1            Address line 1 — Street and number.
 * @property string          $line2            Address line 2 — Additional address line.
 * @property string          $organization     Company — Company name on the address, when delivering to a business.
 * @property int|string|null $party_id         Party — The party this address belongs to.
 * @property string          $phone            Phone — Contact number for this delivery. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known.
 * @property string          $postal_code      Postal code — Postal or ZIP code.
 * @property string          $recipient_name   Recipient — Name the delivery is addressed to.
 * @property string          $subdivision_code State / Province / Region — ISO 3166-2 subdivision code (e.g. US-CA, DE-BY). Required for US and Canadian tax.
 * @property string          $tax_id           Tax ID — The ship-to VAT/ABN. Authoritative for tax determination.
 * @property string          $tax_id_type      Tax ID type — Which scheme `tax_id` belongs to.
 * @property string          $updated_at       Last changed — When this record was last written. Maintained automatically - never send it.
 */
class ConfigboxWriteAddress extends stdClass {}

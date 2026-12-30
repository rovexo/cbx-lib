<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Payment\Models\PaymentProviderModel::getPropertyDefinitions()
 * Table:      #__cbx_payment_provider
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Payment\Models\PaymentProviderModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_payment_provider record - the storage-data object
 * Rovexo\CbxCore\Payment\Models\PaymentProviderModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordPaymentProvider.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string      $created_at   Created — When this record was first written. Set once, on insert, and maintained automatically - never send it.
 * @property int|string  $id           Identifies the record on an update; empty or absent on a create.
 * @property int|string  $ordering     Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property string      $provider_key Provider key — Identifier of the connector implementation this record configures. Must match a connector the store ships.
 * @property bool|string $published    Published — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront.
 * @property string      $settings     Settings — The provider's credentials and options (API keys, webhook secret, test mode), as the provider's form sets them. Sensitive: stored, never returned by an API read.
 * @property bool|string $test_mode    Test mode — Whether the provider runs against its sandbox. Payments taken in test mode are not real.
 * @property string|null $title_de_DE  de-DE text of `title`; NULL when the request did not carry it
 * @property string|null $title_en_GB  en-GB text of `title`; NULL when the request did not carry it
 * @property string      $updated_at   Last changed — When this record was last written. Maintained automatically - never send it.
 *
 * Assembled under OTHER keys, so they carry no property of their own here:
 *   - settings — commerce2providersettings from the setting keys the selected `provider_key` declares
 */
class ConfigboxWritePaymentProvider extends stdClass {}

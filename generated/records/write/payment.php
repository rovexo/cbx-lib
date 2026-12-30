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
 * WRITE shape of one #__cbx_payment record - the storage-data object
 * Rovexo\CbxCore\Payment\Models\CommercePaymentModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordPayment.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property float|string $amount         Amount — The amount of this payment, as a decimal in `currency`.
 * @property string       $created_at     Created — When this record was first written. Set once, on insert, and maintained automatically - never send it.
 * @property string       $currency       Currency — ISO 4217 code the amount is expressed in.
 * @property int|string   $id             Identifies the record on an update; empty or absent on a create.
 * @property int|string   $order_id       Order — The order this payment settles.
 * @property int|string   $provider_id    Payment provider — The provider this payment was taken through.
 * @property string       $provider_key   Provider key — Identifier of the payment connector that handled this payment, as registered in the store.
 * @property string       $status         Status — Where the payment stands - authorised, captured, refunded or failed.
 * @property string       $transaction_id Provider transaction — The provider's own reference for this payment. What you quote when reconciling with them.
 * @property string       $updated_at     Last changed — When this record was last written. Maintained automatically - never send it.
 */
class ConfigboxWritePayment extends stdClass {}

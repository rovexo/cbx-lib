<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Payment\Models\PaymentMethodsModel::getPropertyDefinitions()
 * Table:      #__cbx_payment_methods
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Payment\Models\PaymentMethodsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_payment_methods record - the storage-data object
 * Rovexo\CbxCore\Payment\Models\PaymentMethodsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordPaymentMethod.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string          $connector_name     Legacy connector — Choose from one of the installed payment classes. After saving you will see additional specific settings at the bottom of the form.
 * @property array           $country_ids        Available for these countries — Select the countries in which this payment method shall be available for. The system compares this with the billing address country of the customer. The customer group filter applies in addition to this filter. Array of referenced ids.
 * @property array           $customer_group_ids Available for these customer groups — Select for which customer groups this payment method shall be available for. Mind that the country list below filters on top of this. Array of referenced ids.
 * @property string|null     $desc_de_DE         de-DE text of `desc`; NULL when the request did not carry it
 * @property string|null     $desc_en_GB         en-GB text of `desc`; NULL when the request did not carry it
 * @property int|string      $id                 Identifies the record on an update; empty or absent on a create.
 * @property int|string      $ordering           Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property string          $params             Payment service provider settings — The settings of a payment method that runs on a legacy payment connector (merchant ids, keys and the like). Methods on a payment provider keep theirs on the provider. Sensitive: stored, never returned by an API read.
 * @property float|string    $percentage         Percentage surcharge — Fee as a percentage of the order total, added to the flat fee.
 * @property float|string    $price              Fixed surcharge — Flat fee added when this option is chosen, before tax.
 * @property float|string    $price_max          Maximum order total — Largest order total this option is offered for.
 * @property float|string    $price_min          Minimum order total — Smallest order total this option is offered for.
 * @property string          $provider           Payment provider — Registry key of the new-style payment provider this method is bound to (the discovered providers, e.g. stripe or demopay), or empty for legacy connector methods. A method must not carry both a provider and a connector_name.
 * @property bool|string     $published          Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront.
 * @property int|string|null $taxclass_id        Tax class — Tax class applied to the payment surcharge, if any.
 * @property string|null     $title_de_DE        de-DE text of `title`; NULL when the request did not carry it
 * @property string|null     $title_en_GB        en-GB text of `title`; NULL when the request did not carry it
 */
class ConfigboxWritePaymentMethod extends stdClass {}

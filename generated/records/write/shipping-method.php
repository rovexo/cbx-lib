<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Sales\Models\ShippingMethodsModel::getPropertyDefinitions()
 * Table:      #__cbx_shipping_methods
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Sales\Models\ShippingMethodsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_shipping_methods record - the storage-data object
 * Rovexo\CbxCore\Sales\Models\ShippingMethodsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordShippingMethod.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string|null     $buyer_note_de_DE  de-DE text of `buyer_note`; NULL when the request did not carry it
 * @property string|null     $buyer_note_en_GB  en-GB text of `buyer_note`; NULL when the request did not carry it
 * @property int|string      $deliverytime      Delivery time — Lead time shown to customers, as free text. Display only.
 * @property string          $external_id       External id — Identifier used by a fulfilment system for this option.
 * @property int|string      $id                Identifies the record on an update; empty or absent on a create.
 * @property bool|string     $is_pickup         Pick-up — Whether the buyer collects the order instead of having it delivered. A pick-up is never preselected in the checkout and is taxed for the store's country.
 * @property float|string    $maxweight         Maximum weight — Heaviest configuration this option is offered for.
 * @property float|string    $minweight         Minimum weight — Lightest configuration this option is offered for.
 * @property int|string      $ordering          Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property string          $pickup_address    Pick-up address — Where the buyer collects the order, in one line: name of the place, street, postal code, city, country.
 * @property string|null     $pickup_note_de_DE de-DE text of `pickup_note`; NULL when the request did not carry it
 * @property string|null     $pickup_note_en_GB en-GB text of `pickup_note`; NULL when the request did not carry it
 * @property float|string    $price             Price — Charge for this option, before tax.
 * @property bool|string     $published         Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront.
 * @property int|string|null $shipper_id        Carrier — The carrier providing this option.
 * @property int|string|null $taxclass_id       Tax class — Tax class applied to the delivery charge.
 * @property string|null     $title_de_DE       de-DE text of `title`; NULL when the request did not carry it
 * @property string|null     $title_en_GB       en-GB text of `title`; NULL when the request did not carry it
 * @property int|string|null $zone_id           Zone — Geographic zone this option is offered in. Others do not see it.
 */
class ConfigboxWriteShippingMethod extends stdClass {}

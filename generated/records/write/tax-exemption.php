<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Pricing\Models\TaxExemptionsModel::getPropertyDefinitions()
 * Table:      #__cbx_tax_exemption
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Pricing\Models\TaxExemptionsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_tax_exemption record - the storage-data object
 * Rovexo\CbxCore\Pricing\Models\TaxExemptionsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordTaxExemption.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string          $certificate_number Certificate number — The number of the exemption certificate; documents print it.
 * @property string          $created_at         Created — When the exemption was entered (UTC).
 * @property int|string|null $customer_id        Customer — The customer (customer id) the exemption belongs to; null for an exemption of a customer group.
 * @property string          $exemption_type     Kind — Why the customer is exempt: `resale`, `government`, `nonprofit`, `diplomatic`, `manufacturing`, `agricultural`, `other` - or a kind a store adds (event onConfigboxGetTaxExemptionTypes).
 * @property string          $expires_on         Expires on — The last day (Y-m-d) it counts; null for no end.
 * @property int|string|null $group_id           Customer group — The customer group whose customers are exempt; null for an exemption of one customer.
 * @property int|string      $id                 Identifies the record on an update; empty or absent on a create.
 * @property string          $issuing_region     Issued by — The state or province (or authority) that issued the certificate.
 * @property string          $note               Internal note — For the store only; never printed.
 * @property bool|string     $published          Active — Whether the exemption counts at all.
 * @property string          $reason             Reason — The legal reason, free text.
 * @property string          $scope_taxes        Exempt from — `all` - no tax at all; `secondary` - only the second tax of a rate (PST, QST ...), the first is charged.
 * @property string          $updated_at         Changed — When it was last changed (UTC).
 * @property string          $valid_from         Valid from — The first day (Y-m-d) it counts; null for no start.
 *
 * Not part of this object - these property types assemble no value of their own:
 *   - scope_countries (codelist)
 *   - scope_states (codelist)
 */
class ConfigboxWriteTaxExemption extends stdClass {}

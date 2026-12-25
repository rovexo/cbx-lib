<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The customer's tax exemptions (ConfigboxTaxExemption): the list, with Add. Their group's exemptions are on the
 * customer group. Override templates/admincustomer/taxexemptions.php to change it.
 *
 * Uses $this->taxExemptionsHtml.
 *
 * @var $this ConfigboxViewAdmincustomer
 */
if ($this->taxExemptionsHtml === '') {
	return;
}
?>
<section class="cb-customer-tax-exemptions" data-cb-tax-exemptions>
	<h2 class="cb-customer-tax-exemptions-title"><?php echo hsc(KText::_('TAX_EXEMPTIONS_TITLE', 'Tax exemptions'));?></h2>
	<p class="form-text"><?php echo hsc(KText::_('TAX_EXEMPTIONS_CUSTOMER_NOTE', 'While an exemption is valid the customer pays no tax (or no second tax). Quotes, orders and invoices print the certificate number.'));?></p>
	<div class="intra-list">
		<?php echo $this->taxExemptionsHtml;?>
	</div>
</section>

<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The dialog behind "Edit" on a sales partner's quote: the customer's details, or another customer for
 * the quote (one the partner keeps, a new one, or - where the store allows it - nobody named).
 *
 * Sent like the page's other forms (configbox/commerce2quotepage: XHR, the busy button, the page put in
 * place); configbox/commerce2quotecustomer opens it, fills the fields with the customer chosen and
 * makes a long list of customers searchable (ConfigboxCustomerSelectHelper). Without the script it is a plain form at the end of the
 * page, sent the plain way. The server half: ConfigboxControllerCommerce2Quotes::setQuoteCustomer().
 *
 * @var $this ConfigboxViewCommerce2Quote
 */

$modes = $this->customerFieldModes;
$customer = $this->currentCustomer;

$field = function($name, $label, $type, $value, $autocomplete) use ($modes) {
	if (!isset($modes[$name]) || $modes[$name] === 'hidden') {
		return;
	}
	$id = 'commerce2-quote-customer-'.str_replace('_', '-', $name);
	$required = ($modes[$name] === 'required'); ?>
	<div class="commerce2-quote-field commerce2-quote-customer-field" data-customer-field="<?php echo hsc($name);?>">
		<label class="cb-label" for="<?php echo hsc($id);?>"><?php echo hsc($label);?><?php if ($required) { ?> <span class="commerce2-required" aria-hidden="true">*</span><?php } ?></label>
		<?php if ($type === 'tel') {
			echo ConfigboxPhoneHelper::renderField('customer_'.$name, $value, array('id' => $id, 'autocomplete' => $autocomplete, 'required' => $required));
		} else { ?>
			<input class="cb-field" type="<?php echo hsc($type);?>" id="<?php echo hsc($id);?>" name="customer_<?php echo hsc($name);?>" value="<?php echo hsc($value);?>" autocomplete="<?php echo hsc($autocomplete);?>"<?php echo $required ? ' required="required"' : '';?>>
		<?php } ?>
	</div>
	<?php
};
?>
<div class="modal fade commerce2-quote-customer-dialog" id="commerce2-quote-customer-dialog" tabindex="-1" aria-labelledby="commerce2-quote-customer-dialog-title" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
		<form method="post" action="<?php echo hsc($this->urlSetCustomer);?>" class="modal-content commerce2-quote-customer-form" data-quote-form="customer"<?php echo $this->formAttributes;?> novalidate>
			<?php echo $this->tokenField;?>

			<div class="modal-header">
				<h2 class="modal-title" id="commerce2-quote-customer-dialog-title"><?php echo KText::_('COMMERCE2_QUOTE_CUSTOMER_DIALOG_TITLE', 'Customer of this quote');?></h2>
				<button type="button" class="cb-icon-btn" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_CANCEL', 'Cancel'));?>"><?php echo ConfigboxStorefrontIconHelper::get('close');?></button>
			</div>

			<div class="modal-body">

				<p class="cb-error-text commerce2-form-summary" data-form-issues-summary role="alert" hidden></p>

				<div class="commerce2-quote-field">
					<label class="cb-label" for="commerce2-quote-customer-choice"><?php echo KText::_('COMMERCE2_QUOTE_CUSTOMER_DIALOG_WHO', 'The quote is for');?></label>
					<?php echo $this->customerSelectHtml;?>
				</div>

				<fieldset class="commerce2-quote-customer-details"<?php echo ($this->currentCustomerId === 0) ? ' hidden' : '';?>>
					<legend class="visually-hidden"><?php echo KText::_('COMMERCE2_QUOTE_CUSTOMER_DIALOG_DETAILS', 'Details of the customer');?></legend>

					<div class="commerce2-quote-field">
						<label class="cb-label" for="commerce2-quote-customer-kind"><?php echo KText::_('COMMERCE2_PARTNER_FIELD_CUSTOMER_TYPE', 'Customer type');?></label>
						<select class="cb-field" id="commerce2-quote-customer-kind" name="customer_kind">
							<option value="organization"<?php echo ($customer && $customer->kind === 'organization') ? ' selected' : '';?>><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_TYPE_COMPANY', 'Company');?></option>
							<option value="person"<?php echo ($customer && $customer->kind === 'person') ? ' selected' : '';?>><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_TYPE_PERSON', 'Personal account');?></option>
						</select>
					</div>

					<div class="commerce2-quote-field commerce2-quote-customer-field" data-customer-field="display_name">
						<label class="cb-label" for="commerce2-quote-customer-display-name"><?php echo KText::_('Name');?> <span class="commerce2-required" aria-hidden="true">*</span></label>
						<input class="cb-field" type="text" id="commerce2-quote-customer-display-name" name="customer_display_name" value="<?php echo hsc($customer ? $customer->display_name : '');?>" maxlength="255" autocomplete="off" required="required">
					</div>

					<?php
					$field('email', KText::_('Email'), 'email', $customer ? (string) $customer->email : '', 'off');
					$field('phone', KText::_('Phone'), 'tel', $customer ? (string) $customer->phone : '', 'off');
					$field('tax_id', KText::_('COMMERCE2_PARTNER_FIELD_TAX_ID', 'VAT ID'), 'text', $customer ? (string) $customer->tax_id : '', 'off');
					?>
				</fieldset>

				<p class="cb-hint"><?php echo KText::_('COMMERCE2_QUOTE_CUSTOMER_DIALOG_HINT_TAX', 'A change to the details applies to this customer everywhere, not only to this quote. Another customer gives the quote the address of that customer. Where that customer is taxed differently (another country, a VAT ID), the VAT and the totals are recalculated - the net prices stay.');?></p>

			</div>

			<div class="modal-footer">
				<button type="button" class="cb-btn cb-btn-outline" data-bs-dismiss="modal"><?php echo KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_CANCEL', 'Cancel');?></button>
				<button type="submit" class="cb-btn cb-btn-primary button-commerce2-quote-save-customer"><?php echo KText::_('COMMERCE2_QUOTE_CUSTOMER_DIALOG_SAVE', 'Save');?></button>
			</div>

		</form>
	</div>
</div>

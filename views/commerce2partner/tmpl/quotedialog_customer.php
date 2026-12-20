<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The part of the dialog "Add to a quote" that asks who a new quote is for: one of the customers the
 * company keeps, a new one by name, or - where the store allows it - nobody named. Left out where
 * nobody is asked (ConfigboxViewCommerce2Partner::$dialogAsksCustomer); the dialog works without it.
 *
 * @var $this ConfigboxViewCommerce2Partner
 */
?>
<div class="commerce2-quote-dialog-field">
	<label class="cb-label" for="commerce2-quote-dialog-customer"><?php echo KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_CUSTOMER', 'Who is the quote for?');?></label>
	<?php // The arrow of every searchable dropdown, also while the field is closed ?>
	<span class="cb-select commerce2-quote-dialog-customer-select"><?php echo $this->dialogCustomerSelectHtml;?><?php echo ConfigboxStorefrontIconHelper::get('chevron-down');?></span>
</div>

<div class="commerce2-quote-dialog-field commerce2-quote-dialog-customer-name"<?php echo $this->dialogHasCustomers ? ' hidden' : '';?>>
	<label class="cb-label" for="commerce2-quote-dialog-customer-name"><?php echo KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_CUSTOMER_NAME', 'Name of the new customer');?></label>
	<input class="cb-field" type="text" name="customer_name" id="commerce2-quote-dialog-customer-name" maxlength="255" autocomplete="off" aria-describedby="commerce2-quote-dialog-customer-name-hint">
	<p class="cb-hint" id="commerce2-quote-dialog-customer-name-hint"><?php echo KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_CUSTOMER_NAME_HINT', 'You can add the address and contact details later, under Customers in the partner area.');?></p>
</div>

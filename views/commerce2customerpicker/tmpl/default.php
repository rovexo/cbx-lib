<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Customerpicker
 *
 * In the cart-exit screen's "A customer": who the quote or order is for, and "Add a customer" behind a disclosure -
 * open to begin with for an agent who has none yet.
 *
 * - Nobody chosen yet: ONE searchable select of the agent's customers (ConfigboxCustomerSelectHelper, the quote
 *   dialog's), empty with "Choose a customer". Choosing one binds it at once (configbox/commerce2exit sends the bind form,
 *   busy meanwhile); without JavaScript "Use this customer" sends it.
 * - A customer chosen: the name with "Change", which opens the same select (a <details>, so it works without
 *   JavaScript too).
 */
$hasCustomers = !empty($this->customers);
$hasBound = ($this->boundCustomerPartyId > 0);
?>
<div class="commerce2-customer-picker<?php echo $hasBound ? ' has-bound-customer' : '';?>">

	<?php if (!$hasCustomers) { ?>
		<p class="cb-notice commerce2-no-customers"><?php echo KText::_('COMMERCE2_STORE_NO_CUSTOMERS');?></p>
	<?php } else { ?>

		<?php if ($hasBound) { ?>
		<details class="commerce2-change-customer">
			<summary class="commerce2-change-customer-toggle">
				<span class="commerce2-exit-bound">
					<span class="cb-hint"><?php echo KText::_('COMMERCE2_STORE_QUOTE_FOR_CUSTOMER', 'For customer');?></span>
					<strong class="cb-title commerce2-exit-bound-name"><?php echo hsc($this->boundCustomerName);?></strong>
				</span>
				<span class="cb-link commerce2-change-customer-label"><?php echo KText::_('COMMERCE2_EXIT_CHANGE_CUSTOMER', 'Change');?><?php echo ConfigboxStorefrontIconHelper::get('chevron-down');?></span>
			</summary>
		<?php } ?>

		<form method="post" action="<?php echo $this->urlBindCustomer;?>" class="commerce2-bind-customer-form" data-bound-customer-id="<?php echo (int) $this->boundCustomerPartyId;?>">
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<div class="commerce2-field">
				<label class="cb-label" for="commerce2-pick-customer"><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_NAME', 'Customer');?></label>
				<span class="cb-select">
					<?php echo $this->customerSelectHtml;?>
					<?php echo ConfigboxStorefrontIconHelper::get('chevron-down');?>
				</span>
				<?php // What the script says while the choice is applied (role=status: read out) ?>
				<p class="cb-hint commerce2-bind-customer-state" role="status" data-text-busy="<?php echo hsc(KText::_('COMMERCE2_EXIT_CUSTOMER_APPLYING', 'Choosing the customer…'));?>"></p>
			</div>
			<?php // Without JavaScript the choice is sent with this button; the script sends it as soon as a customer is chosen ?>
			<button type="submit" class="cb-btn cb-btn-primary cb-btn-lg cb-btn-block button-commerce2-bind-customer">
				<span class="cb-btn-label-idle"><?php echo KText::_('COMMERCE2_STORE_USE_CUSTOMER');?></span>
				<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_USE_CUSTOMER'));?>"></span>
			</button>
		</form>

		<?php if ($hasBound) { ?>
		</details>
		<?php } ?>

	<?php } ?>

	<?php if ($hasCustomers) { ?>
		<button type="button" class="cb-disclosure cb-disclosure-row commerce2-add-customer-toggle" aria-expanded="false" aria-controls="commerce2-add-customer"><?php echo KText::_('COMMERCE2_STORE_ADD_CUSTOMER');?></button>
	<?php } ?>

	<form method="post" action="<?php echo $this->urlAddCustomer;?>" class="commerce2-add-customer-form" id="commerce2-add-customer" novalidate="novalidate"<?php echo $hasCustomers ? ' hidden="hidden"' : '';?>>
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
		<div class="commerce2-field-row">
			<div class="commerce2-field">
				<label class="cb-label" for="commerce2-new-customer-name"><?php echo KText::_('COMMERCE2_STORE_CUSTOMER_NAME');?></label>
				<input class="cb-field" type="text" id="commerce2-new-customer-name" name="customer_display_name" value="" autocomplete="off" data-required="1" aria-required="true" aria-describedby="commerce2-new-customer-name_error" data-message-missing="<?php echo hsc(KText::_('COMMERCE2_STORE_CUSTOMER_NAME_REQUIRED'));?>" />
				<p class="cb-error-text commerce2-field-error" id="commerce2-new-customer-name_error"></p>
			</div>
			<div class="commerce2-field">
				<label class="cb-label" for="commerce2-new-customer-email"><?php echo KText::_('COMMERCE2_STORE_CUSTOMER_EMAIL');?> <span class="cb-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
				<input class="cb-field" type="email" id="commerce2-new-customer-email" name="customer_email" value="" autocomplete="off" data-validate="email" aria-describedby="commerce2-new-customer-email_error" data-message-invalid="<?php echo hsc(KText::_('COMMERCE2_FIELD_EMAIL_INVALID', 'Enter a valid e-mail address, like name@example.com.'));?>" />
				<p class="cb-error-text commerce2-field-error" id="commerce2-new-customer-email_error"></p>
			</div>
		</div>
		<label class="cb-check commerce2-anon-check">
			<input type="checkbox" name="customer_is_anonymous" value="1" />
			<span><?php echo KText::_('COMMERCE2_STORE_CUSTOMER_ANONYMOUS');?></span>
		</label>
		<div class="commerce2-exit-actions">
			<button type="submit" class="cb-btn <?php echo $hasCustomers ? 'cb-btn-outline' : 'cb-btn-primary';?> cb-btn-lg cb-btn-block button-commerce2-add-customer">
				<span class="cb-btn-label-idle"><?php echo KText::_('COMMERCE2_STORE_ADD_CUSTOMER');?></span>
				<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_ADD_CUSTOMER'));?>"></span>
			</button>
		</div>
	</form>

</div>

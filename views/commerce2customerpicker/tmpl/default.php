<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Customerpicker */
// Rendered inside the cart-exit page's agent card: fields as the checkout has them (label above, full width).
?>
<div class="commerce2-customer-picker">

	<?php if (empty($this->customers)) { ?>
		<p class="commerce2-no-customers"><?php echo KText::_('COMMERCE2_STORE_NO_CUSTOMERS');?></p>
	<?php } else { ?>
		<form method="post" action="<?php echo $this->urlBindCustomer;?>" class="commerce2-bind-customer-form">
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<div class="commerce2-field">
				<label for="commerce2-pick-customer"><?php echo KText::_('COMMERCE2_STORE_PICK_CUSTOMER');?></label>
				<select id="commerce2-pick-customer" name="customer_party_id">
					<?php foreach ($this->customers as $c) { ?>
						<option value="<?php echo (int) $c->id;?>" <?php echo ((int) $c->id === (int) $this->boundCustomerPartyId) ? 'selected="selected"' : '';?>>
							<?php echo hsc($c->display_name);?><?php echo $c->is_anonymous ? ' ('.KText::_('COMMERCE2_STORE_ANONYMOUS').')' : '';?>
						</option>
					<?php } ?>
				</select>
			</div>
			<div class="commerce2-exit-actions">
				<button type="submit" class="btn btn-outline-secondary button-commerce2-bind-customer"><span class="commerce2-exit-spinner" aria-hidden="true"></span><?php echo KText::_('COMMERCE2_STORE_USE_CUSTOMER');?></button>
			</div>
		</form>
	<?php } ?>

	<form method="post" action="<?php echo $this->urlAddCustomer;?>" class="commerce2-add-customer-form">
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
		<h3 class="commerce2-exit-subtitle"><?php echo KText::_('COMMERCE2_STORE_ADD_CUSTOMER');?></h3>
		<div class="commerce2-field">
			<label for="commerce2-new-customer-name"><?php echo KText::_('COMMERCE2_STORE_CUSTOMER_NAME');?></label>
			<input type="text" id="commerce2-new-customer-name" name="customer_display_name" value="" />
		</div>
		<div class="commerce2-field">
			<label for="commerce2-new-customer-email"><?php echo KText::_('COMMERCE2_STORE_CUSTOMER_EMAIL');?></label>
			<input type="email" id="commerce2-new-customer-email" name="customer_email" value="" />
		</div>
		<label class="commerce2-toggle commerce2-anon-check">
			<input type="checkbox" name="customer_is_anonymous" value="1" /> <span><?php echo KText::_('COMMERCE2_STORE_CUSTOMER_ANONYMOUS');?></span>
		</label>
		<div class="commerce2-exit-actions">
			<button type="submit" class="btn btn-outline-secondary button-commerce2-add-customer"><span class="commerce2-exit-spinner" aria-hidden="true"></span><?php echo KText::_('COMMERCE2_STORE_ADD_CUSTOMER');?></button>
		</div>
	</form>

</div>

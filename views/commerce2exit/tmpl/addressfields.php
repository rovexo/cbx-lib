<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Exit
 *
 * The billing and the shipping address, from $this->addresses (the person's own, then the company's, is_company_address);
 * a link to add one where there is none. configbox/commerce2exit reads the two selects by their names.
 * The links (.commerce2-add-address-link) open the customer area's Addresses tab, which leads back here after saving
 * with the new address chosen ($this->addedAddressId) and said so ($this->addedAddressNotice, .commerce2-address-added).
 */
if (empty($this->addresses)) { ?>
	<p class="cb-notice commerce2-no-addresses">
		<span><?php echo KText::_('COMMERCE2_STORE_NO_ADDRESSES');?> <?php echo KText::_('COMMERCE2_EXIT_QUOTE_WITHOUT_ADDRESS', 'You can request the quote without one.');?></span>
		<a class="cb-link commerce2-add-address-link" href="<?php echo hsc($this->urlAddAddress);?>"><?php echo KText::_('COMMERCE2_STORE_ADD_ADDRESS');?></a>
	</p>
	<?php
	return;
}

$select = function($id, $name, $label, $selectedId) {
	?>
	<div class="commerce2-field">
		<label class="cb-label" for="<?php echo $id;?>"><?php echo hsc($label);?></label>
		<span class="cb-select">
			<select class="cb-field" id="<?php echo $id;?>" name="<?php echo $name;?>">
				<?php
				$inCompanyGroup = false;
				foreach ($this->addresses as $a) {
					if ($a->is_company_address && !$inCompanyGroup) {
						$inCompanyGroup = true;
						?>
						<optgroup label="<?php echo hsc(KText::_('COMMERCE2_CUSTOMER_COMPANY_ADDRESSES_TITLE', 'Your company\'s addresses'));?>">
					<?php } ?>
					<option value="<?php echo (int) $a->id;?>"<?php echo ((int) $a->id === (int) $selectedId) ? ' selected="selected"' : '';?>><?php echo hsc($a->label ? $a->label : ($a->line1.', '.$a->city));?></option>
				<?php }
				if ($inCompanyGroup) { ?></optgroup><?php } ?>
			</select>
			<?php echo ConfigboxStorefrontIconHelper::get('chevron-down');?>
		</span>
	</div>
	<?php
};
?>
<div class="commerce2-address-fields">
	<?php if ($this->addedAddressNotice !== '') { ?>
		<p class="cb-notice commerce2-address-added" role="status"><?php echo hsc($this->addedAddressNotice);?></p>
	<?php } ?>
	<div class="commerce2-field-row">
		<?php
		$select('commerce2-exit-billing', 'billing_address_id', KText::_('COMMERCE2_STORE_BILLING_ADDRESS'), $this->defaultBillingAddressId);
		$select('commerce2-exit-shipping', 'shipping_address_id', KText::_('COMMERCE2_STORE_SHIPPING_ADDRESS'), $this->defaultShippingAddressId);
		?>
	</div>
	<a class="cb-link commerce2-manage-addresses commerce2-add-address-link" href="<?php echo hsc($this->urlAddAddress);?>"><?php echo KText::_('COMMERCE2_STORE_MANAGE_ADDRESSES');?></a>
</div>

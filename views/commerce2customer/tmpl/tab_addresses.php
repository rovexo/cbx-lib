<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2customer */

$edit = $this->editAddress;
$fields = $this->addressForm['fields'];
$place = $this->addressForm;
?>

<section class="cb-card c2p-card commerce2-customer-addresses"<?php echo $this->addressRemoved ? ' data-xhr-focus="1" tabindex="-1"' : '';?>>
	<div class="c2p-card-head">
		<h2><?php echo KText::_('COMMERCE2_STORE_ADDRESSES_TITLE', 'Your addresses');?></h2>
		<a class="cb-btn cb-btn-primary button-commerce2-customer-add-address" href="<?php echo hsc($this->urlAddAddress);?>" data-jump-to="commerce2-customer-address-form"><?php echo KText::_('COMMERCE2_CUSTOMER_ADD_ADDRESS', 'Add an address');?></a>
	</div>

	<?php if (!$this->addresses && $this->companyAddresses) { ?>
		<p class="c2p-empty commerce2-customer-addresses-empty"><?php echo KText::_('COMMERCE2_CUSTOMER_NO_OWN_ADDRESSES', 'No addresses of your own yet. Your company\'s addresses below are offered when you order - add one of your own if you need another.');?></p>
	<?php } elseif (!$this->addresses) { ?>
		<p class="c2p-empty commerce2-customer-addresses-empty"><?php echo KText::_('COMMERCE2_CUSTOMER_NO_ADDRESSES', 'No addresses yet. Add the first one below - it is offered for the invoice and the delivery when you order.');?></p>
	<?php } else { ?>
		<ul class="c2p-address-list">
			<?php foreach ($this->addresses as $address) { ?>
				<?php $isSaved = ($this->savedAddressId && $this->savedAddressId === (int) $address['addressId']); ?>
				<li class="c2p-address commerce2-customer-address<?php echo ($edit && (int) $edit['addressId'] === (int) $address['addressId']) ? ' is-edited' : '';?><?php echo $isSaved ? ($this->savedAddressIsNew ? ' is-added' : ' is-saved') : '';?>" data-address-id="<?php echo (int) $address['addressId'];?>"<?php echo $isSaved ? ' data-xhr-focus="1" tabindex="-1"' : '';?>>
					<div class="c2p-address-head">
						<strong class="commerce2-customer-address-label"><?php echo hsc($address['label'] !== '' ? $address['label'] : $address['recipientName']);?></strong>
						<?php if ($address['isDefaultBilling']) { ?><span class="cb-badge cb-badge-quiet c2p-badge commerce2-customer-address-billing"><?php echo KText::_('COMMERCE2_CUSTOMER_ADDRESS_BILLING', 'Invoice');?></span><?php } ?>
						<?php if ($address['isDefaultShipping']) { ?><span class="cb-badge cb-badge-quiet c2p-badge commerce2-customer-address-shipping"><?php echo KText::_('COMMERCE2_CUSTOMER_ADDRESS_SHIPPING', 'Delivery');?></span><?php } ?>
					</div>
					<address class="commerce2-customer-address-lines">
						<?php foreach (array_merge(ConfigboxCountryHelper::getAddressNameLines($address['recipientName'], $address['organization']), array($address['line1'], $address['line2'], trim($address['postalCode'].' '.$address['city']))) as $line) {
							if (trim((string) $line) !== '') { ?><span><?php echo hsc($line);?></span><?php }
						} ?>
						<?php if ($address['regionLine'] !== '') { ?><span class="commerce2-customer-address-region"><?php echo hsc($address['regionLine']);?></span><?php } ?>
					</address>
					<div class="c2p-address-actions">
						<a class="cb-link button-commerce2-customer-edit-address" href="<?php echo hsc($address['urlEdit']);?>"><?php echo KText::_('COMMERCE2_CUSTOMER_ADDRESS_CHANGE', 'Change');?></a>
						<?php if (!$address['isDefaultBilling'] || !$address['isDefaultShipping']) { ?>
							<form method="post" action="<?php echo hsc($address['urlDefault']);?>" class="c2p-inline-form c2p-inline-form-plain"<?php echo ConfigboxXhrFormHelper::getActionAttributes('address-default-'.(int) $address['addressId']);?>>
								<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
								<button type="submit" class="cb-link button-commerce2-customer-default-address"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('COMMERCE2_CUSTOMER_ADDRESS_MAKE_DEFAULT', 'Use by default');?></button>
							</form>
						<?php } ?>
						<form method="post" action="<?php echo hsc($address['urlDelete']);?>" class="c2p-inline-form commerce2-customer-address-delete"<?php echo ConfigboxXhrFormHelper::getActionAttributes('address-delete-'.(int) $address['addressId'], KText::_('COMMERCE2_CUSTOMER_ADDRESS_DELETE_CONFIRM', 'Remove this address? Quotes and orders keep the address they were made with.'));?>>
							<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
							<button type="submit" class="cb-link button-commerce2-customer-delete-address"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('Remove');?></button>
						</form>
					</div>
				</li>
			<?php } ?>
		</ul>
	<?php } ?>
</section>

<?php if ($this->companyAddresses) { ?>
	<section class="cb-card c2p-card commerce2-customer-company-addresses">
		<div class="c2p-card-head">
			<h2><?php echo KText::_('COMMERCE2_CUSTOMER_COMPANY_ADDRESSES_TITLE', 'Your company\'s addresses');?></h2>
		</div>
		<p class="c2p-muted"><?php echo KText::_('COMMERCE2_CUSTOMER_COMPANY_ADDRESSES_HINT', 'They belong to your company and are offered when you order or ask for a quote, as your own addresses are.');?></p>
		<ul class="c2p-address-list">
			<?php foreach ($this->companyAddresses as $address) { ?>
				<li class="c2p-address commerce2-customer-company-address" data-address-id="<?php echo (int) $address['addressId'];?>">
					<div class="c2p-address-head">
						<strong class="commerce2-customer-address-label"><?php echo hsc($address['label'] !== '' ? $address['label'] : $address['recipientName']);?></strong>
						<?php if ($address['isDefaultBilling']) { ?><span class="cb-badge cb-badge-quiet c2p-badge"><?php echo KText::_('COMMERCE2_CUSTOMER_ADDRESS_BILLING', 'Invoice');?></span><?php } ?>
						<?php if ($address['isDefaultShipping']) { ?><span class="cb-badge cb-badge-quiet c2p-badge"><?php echo KText::_('COMMERCE2_CUSTOMER_ADDRESS_SHIPPING', 'Delivery');?></span><?php } ?>
					</div>
					<address class="commerce2-customer-address-lines">
						<?php foreach (array_merge(ConfigboxCountryHelper::getAddressNameLines($address['recipientName'], $address['organization']), array($address['line1'], $address['line2'], trim($address['postalCode'].' '.$address['city']))) as $line) {
							if (trim((string) $line) !== '') { ?><span><?php echo hsc($line);?></span><?php }
						} ?>
						<?php if ($address['regionLine'] !== '') { ?><span class="commerce2-customer-address-region"><?php echo hsc($address['regionLine']);?></span><?php } ?>
					</address>
				</li>
			<?php } ?>
		</ul>
	</section>
<?php } ?>

<form method="post" action="<?php echo hsc($this->urlSaveAddress);?>" class="cb-card c2p-card c2p-form commerce2-customer-address-form<?php echo $this->showAddressForm ? ' is-wanted' : '';?>"<?php echo ConfigboxXhrFormHelper::getFormAttributes('address');?> id="commerce2-customer-address-form"<?php echo $edit ? '' : ' data-jump-in-place="1"';?>>

	<h2><?php echo $edit ? KText::_('COMMERCE2_CUSTOMER_EDIT_ADDRESS', 'Change address') : KText::_('COMMERCE2_CUSTOMER_ADD_ADDRESS', 'Add an address');?></h2>
	<p class="c2p-muted c2p-form-intro"><?php echo KText::_('COMMERCE2_CUSTOMER_ADDRESS_HINT', 'Your addresses are offered when you order or ask for a quote. Changing one does not change quotes and orders that exist.');?></p>

	<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
	<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
	<input type="hidden" name="address_id" value="<?php echo $edit ? (int) $edit['addressId'] : 0;?>" />

	<div class="c2p-grid">
		<div class="c2p-field c2p-col-4">
			<label for="commerce2-address-label"><?php echo KText::_('COMMERCE2_CUSTOMER_ADDRESS_NAME', 'Name of the address');?> <span class="c2p-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
			<input type="text" id="commerce2-address-label" name="address_label" value="<?php echo hsc($fields['label']);?>" placeholder="<?php echo hsc(KText::_('COMMERCE2_CUSTOMER_ADDRESS_NAME_HINT', 'Head office, warehouse, home'));?>" />
		</div>
		<div class="c2p-field c2p-col-4">
			<label for="commerce2-address-recipient"><?php echo KText::_('COMMERCE2_CUSTOMER_ADDRESS_RECIPIENT', 'Recipient');?></label>
			<input type="text" id="commerce2-address-recipient" name="address_recipient_name" value="<?php echo hsc($fields['recipient_name']);?>" autocomplete="name" />
		</div>
		<?php
		// Company and the second address line show, and are needed, as the store's customer fields say ("Account").
		$fieldMark = function($mode) { ?><?php if ($mode === 'required') { ?> <span class="c2p-required" aria-hidden="true">*</span><?php } else { ?> <span class="c2p-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span><?php } ?><?php };
		$modes = $this->addressFieldModes;
		if ($modes['organization'] !== 'hidden') { ?>
			<div class="c2p-field c2p-col-4<?php echo ($modes['organization'] === 'required') ? ' is-required' : '';?>">
				<label for="commerce2-address-organization"><?php echo KText::_('COMMERCE2_CUSTOMER_ADDRESS_COMPANY', 'Company');?><?php $fieldMark($modes['organization']);?></label>
				<input type="text" id="commerce2-address-organization" name="address_organization" value="<?php echo hsc($fields['organization']);?>" autocomplete="organization"<?php echo ($modes['organization'] === 'required') ? ' required="required"' : '';?> />
			</div>
		<?php } ?>
		<div class="c2p-field c2p-col-12 is-required">
			<label for="commerce2-address-line1"><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_LINE1');?> <span class="c2p-required" aria-hidden="true">*</span></label>
			<input type="text" id="commerce2-address-line1" name="address_line1" required="required" value="<?php echo hsc($fields['line1']);?>" autocomplete="address-line1" />
		</div>
		<?php if ($modes['line2'] !== 'hidden') { ?>
			<div class="c2p-field c2p-col-12<?php echo ($modes['line2'] === 'required') ? ' is-required' : '';?>">
				<label for="commerce2-address-line2"><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_LINE2');?><?php $fieldMark($modes['line2']);?></label>
				<input type="text" id="commerce2-address-line2" name="address_line2" value="<?php echo hsc($fields['line2']);?>" autocomplete="address-line2"<?php echo ($modes['line2'] === 'required') ? ' required="required"' : '';?> />
			</div>
		<?php } ?>
		<?php
		// Postal code, city, country, state, county and the city list: the shop's own searchable,
		// cascading selects, with the customer fields' say on county and city.
		// City and country are always needed - the address book keeps no address without them.
		echo ConfigboxStorefrontCommerceHelper::renderAddressPlaceFields($place, $fields['postal_code'], $fields['city'], array_merge($this->addressFieldModes, array('city' => 'required', 'country_code' => 'required')));
		// The fields the store added to the address (part address_store_fields)
		echo ConfigboxAddressStoreFields::renderFields(ConfigboxAddressStoreFields::FORM_CUSTOMER_AREA, 'address_', $fields['store_fields']);?>
	</div>

	<div class="c2p-form-actions">
		<button type="submit" class="cb-btn cb-btn-primary button-commerce2-customer-save-address">
			<?php echo KText::_('Save');?>
		</button>
		<?php if ($edit) { ?>
			<a class="cb-btn cb-btn-outline" href="<?php echo hsc($this->tabUrls['addresses']);?>"><?php echo KText::_('Cancel');?></a>
		<?php } ?>
		<?php if ($this->urlAddressReturn !== '') { ?>
			<?php /* Opened from the cart exit: saving leads back there with the new address chosen; this goes back without one */ ?>
			<a class="cb-btn cb-btn-outline commerce2-customer-address-return" href="<?php echo hsc($this->urlAddressReturn);?>"><?php echo KText::_('COMMERCE2_CUSTOMER_ADDRESS_BACK_TO_CHECKOUT', 'Back to checkout');?></a>
		<?php } ?>
	</div>
</form>

<?php $this->renderView('timezone_card'); ?>
<?php $this->renderView('buyer_reference_card'); ?>
<?php $this->renderView('currency_card'); ?>

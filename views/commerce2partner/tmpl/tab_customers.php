<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The customers tab: the filter bar (list_filters.php), the customers, and the form to add or change one (its
 * fields of the account through customer_field.php).
 *
 * @var $this ConfigboxViewCommerce2Partner
 */

$customer = $this->editCustomer;
$address = $this->editAddress;
$modes = $this->customerFieldModes;
// Without a street, no address: where the store does not ask for one, the address is
// optional as a whole - what it marks as needed is needed once an address is entered.
$showAddress = ($modes['line1'] !== 'hidden');
$addressModes = $modes;
if ($modes['line1'] !== 'required') {
	foreach ($addressModes as $field => $mode) {
		$addressModes[$field] = ($mode === 'required') ? 'optional' : $mode;
	}
}
// City and country are always there: no address is kept without them.
foreach (array('city', 'country_code') as $field) {
	$addressModes[$field] = ($addressModes[$field] === 'hidden') ? 'optional' : $addressModes[$field];
}
?>

<section class="cb-card c2p-card commerce2-partner-customers">
	<div class="c2p-card-head">
		<h2><?php echo KText::_('COMMERCE2_PARTNER_YOUR_CUSTOMERS', 'Your customers');?></h2>
		<?php // Opens the form in a dialog (configbox/formmodal); without the script it leads to the form below. ?>
		<a class="cb-btn cb-btn-primary button-commerce2-partner-add-customer" href="<?php echo hsc($this->urlAddCustomer);?>" data-form-modal="commerce2-partner-customer-form" data-modal-cancel="<?php echo hsc(KText::_('Cancel'));?>" aria-haspopup="dialog"><?php echo KText::_('COMMERCE2_PARTNER_ADD_CUSTOMER', 'Add a customer');?></a>
	</div>

	<?php if ($this->customers) { $this->filterBar = $this->getCustomerFilterBar(); $this->renderView('list_filters'); } ?>

	<?php if (!$this->customers) { ?>
		<p class="c2p-empty commerce2-partner-customers-empty"><?php echo KText::_('COMMERCE2_PARTNER_NO_CUSTOMERS', 'You have no customers yet. Add the first one below.');?></p>
	<?php } elseif (!$this->listedCustomers) { ?>
		<p class="c2p-empty commerce2-partner-customers-none-match"><?php echo KText::_('COMMERCE2_PARTNER_NO_CUSTOMERS_FILTERED', 'No customer matches these filters.');?></p>
	<?php } else { ?>
		<div class="c2p-table-wrap cb-line-cards-wrap">
			<table class="c2p-table cb-line-cards commerce2-partner-customers-table">
				<thead>
					<tr>
						<th><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_NAME', 'Customer');?></th>
						<th><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_CONTACT', 'Contact');?></th>
						<th><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_ADDRESS', 'Address');?></th>
						<th class="num"><?php echo KText::_('COMMERCE2_PARTNER_TAB_QUOTES', 'Quotes');?></th>
						<th class="num"><?php echo KText::_('COMMERCE2_PARTNER_TAB_ORDERS', 'Orders');?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($this->listedCustomers as $row) {
						$rowAddress = !empty($this->customerAddresses[$row->id]) ? $this->customerAddresses[$row->id][0] : null; ?>
						<tr class="commerce2-partner-customer-row" data-customer-id="<?php echo (int) $row->id;?>">
							<td class="commerce2-partner-customer-name"><?php echo hsc($row->display_name);?></td>
							<td data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_CUSTOMER_CONTACT', 'Contact'));?>">
								<?php foreach (array($row->email, $row->phone) as $line) { if (trim((string) $line) !== '') { ?><div><?php echo hsc($line);?></div><?php } } ?>
							</td>
							<td class="commerce2-partner-customer-address" data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_CUSTOMER_ADDRESS', 'Address'));?>">
								<?php if ($rowAddress) { echo hsc(trim($rowAddress['line1'].', '.trim($rowAddress['postalCode'].' '.$rowAddress['city']).', '.ConfigboxCountryHelper::getRegionLine($rowAddress['countryCode']), ', ')); } ?>
							</td>
							<td class="num" data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_TAB_QUOTES', 'Quotes'));?>"><a class="commerce2-partner-customer-quotes" href="<?php echo $this->customerQuoteUrls[$row->id];?>"><?php echo (int) $row->quote_count;?></a></td>
							<td class="num" data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_TAB_ORDERS', 'Orders'));?>"><a class="commerce2-partner-customer-orders" href="<?php echo $this->customerOrderUrls[$row->id];?>"><?php echo (int) $row->order_count;?></a></td>
							<td class="c2p-actions"><a class="button-commerce2-partner-edit-customer" href="<?php echo $this->editUrls[$row->id];?>" data-form-modal="commerce2-partner-customer-form" data-modal-cancel="<?php echo hsc(KText::_('Cancel'));?>" aria-haspopup="dialog"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('Edit');?></a></td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	<?php } ?>
</section>

<form method="post" action="<?php echo hsc($this->urlSaveCustomer);?>" class="cb-card c2p-card c2p-form commerce2-partner-customer-form<?php echo $this->showCustomerForm ? ' is-wanted' : '';?>"<?php echo ConfigboxXhrFormHelper::getFormAttributes('partner-customer');?> id="commerce2-partner-customer-form"<?php echo $customer ? '' : ' data-jump-in-place="1"';?>>

	<h2><?php echo $customer ? KText::_('COMMERCE2_PARTNER_EDIT_CUSTOMER', 'Change customer') : KText::_('COMMERCE2_PARTNER_ADD_CUSTOMER', 'Add a customer');?></h2>
	<p class="c2p-muted c2p-form-intro"><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_HINT', 'Your customer gets no login and no e-mail from us. The details are used on the quotes and orders you raise for them.');?></p>

	<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
	<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
	<input type="hidden" name="customer_party_id" value="<?php echo $customer ? (int) $customer->id : 0;?>" />
	<input type="hidden" name="address_id" value="<?php echo $address ? (int) $address['addressId'] : 0;?>" />

	<div class="c2p-grid">
		<div class="c2p-field c2p-col-4">
			<label for="commerce2-customer-kind"><?php echo KText::_('COMMERCE2_PARTNER_FIELD_CUSTOMER_TYPE', 'Customer type');?></label>
			<span class="cb-select">
				<select class="cb-field" id="commerce2-customer-kind" name="customer_kind">
					<option value="organization"<?php echo ($customer && $customer->kind === 'organization') ? ' selected="selected"' : '';?>><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_TYPE_COMPANY', 'Company');?></option>
					<option value="person"<?php echo ($customer && $customer->kind === 'person') ? ' selected="selected"' : '';?>><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_TYPE_PERSON', 'Personal account');?></option>
				</select>
				<?php echo ConfigboxStorefrontIconHelper::get('chevron-down');?>
			</span>
		</div>
		<div class="c2p-field c2p-col-8 is-required">
			<label for="commerce2-customer-name"><?php echo KText::_('Name');?> <span class="c2p-required" aria-hidden="true">*</span></label>
			<input type="text" id="commerce2-customer-name" name="customer_display_name" required="required" value="<?php echo hsc($customer ? $customer->display_name : '');?>" />
		</div>
		<?php
		// Which of these show, and which are needed: the store's customer fields ("Account").
		foreach (array(
			array('email', KText::_('Email'), 'email', $customer ? (string) $customer->email : '', $modes['email'], 'email'),
			array('phone', KText::_('Phone'), 'tel', $customer ? (string) $customer->phone : '', $modes['phone'], 'tel'),
			array('tax_id', KText::_('COMMERCE2_PARTNER_FIELD_TAX_ID', 'VAT ID'), 'text', $customer ? (string) $customer->tax_id : '', $modes['tax_id'], 'off'),
		) as $fieldSpec) {
			$this->customerField = array_combine(array('name', 'label', 'type', 'value', 'mode', 'autocomplete'), $fieldSpec);
			$this->renderView('customer_field');
		}
		?>
		<?php if (ConfigboxDocumentCurrency::storeHasChoice()) { ?>
			<div class="c2p-field c2p-col-4 commerce2-customer-currency">
				<label for="commerce2-customer-currency"><?php echo KText::_('CURRENCY_PREFERRED_LABEL', 'Preferred currency');?></label>
				<span class="cb-select"><?php echo ConfigboxDocumentCurrency::renderPreferenceSelect('customer_preferred_currency_id', 'commerce2-customer-currency', $customer && isset($customer->preferred_currency_id) ? $customer->preferred_currency_id : null, 'cb-field').ConfigboxStorefrontIconHelper::get('chevron-down');?></span>
			</div>
		<?php } ?>
	</div>

	<?php if ($showAddress) { ?>
		<fieldset class="c2p-section">
			<legend><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_ADDRESS', 'Address');?></legend>
			<div class="c2p-grid">
				<div class="c2p-field c2p-col-12<?php echo ($addressModes['line1'] === 'required') ? ' is-required' : '';?>">
					<label for="commerce2-address-line1"><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_LINE1');?><?php if ($addressModes['line1'] === 'required') { ?> <span class="c2p-required" aria-hidden="true">*</span><?php } ?></label>
					<input type="text" id="commerce2-address-line1" name="address_line1" value="<?php echo hsc($address ? $address['line1'] : '');?>"<?php echo ($addressModes['line1'] === 'required') ? ' required="required"' : '';?> />
				</div>
				<?php if ($addressModes['line2'] !== 'hidden') { ?>
					<div class="c2p-field c2p-col-12<?php echo ($addressModes['line2'] === 'required') ? ' is-required' : '';?>">
						<label for="commerce2-address-line2"><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_LINE2');?><?php if ($addressModes['line2'] === 'required') { ?> <span class="c2p-required" aria-hidden="true">*</span><?php } ?></label>
						<input type="text" id="commerce2-address-line2" name="address_line2" value="<?php echo hsc($address ? $address['line2'] : '');?>"<?php echo ($addressModes['line2'] === 'required') ? ' required="required"' : '';?> />
					</div>
				<?php } ?>
				<?php
				// Postal code, city, country, state, county and the city list: the shop's own
				// searchable, cascading selects, with the customer fields' say on which show.
				echo ConfigboxStorefrontCommerceHelper::renderAddressPlaceFields($this->customerAddress, $address ? $address['postalCode'] : '', $address ? $address['city'] : '', $addressModes);
				// The fields the store added to the address (part commerce2customer/address_store_fields). Where an address
				// may be left out, the browser does not insist on them; the server asks once a street is given.
				echo ConfigboxAddressStoreFields::renderFields(ConfigboxAddressStoreFields::FORM_PARTNER_AREA, 'address_', $address ? ConfigboxAddressStoreFields::getValues((int) $address['addressId']) : array(), $addressModes['line1'] === 'required');?>
			</div>
		</fieldset>
	<?php } ?>

	<div class="c2p-form-actions">
		<button type="submit" class="cb-btn cb-btn-primary button-commerce2-partner-save-customer">
			<?php echo KText::_('Save');?>
		</button>
		<?php if ($customer) { ?>
			<a class="cb-btn cb-btn-outline" href="<?php echo hsc($this->tabUrls['customers']);?>"><?php echo KText::_('Cancel');?></a>
		<?php } ?>
	</div>
</form>

<?php

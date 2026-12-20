<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One address of the account page, $this->accountAddressKind 'billing' or 'shipping'. Rows without a value are
 * left out.
 * @var $this ConfigboxViewUser
 */
$prefix = ($this->accountAddressKind === 'shipping') ? 'shipping' : 'billing';
$customer = $this->customer;
$rows = array(
	'company_name' => KText::_('Company'),
	'first_name' => KText::_('First name'),
	'last_name' => KText::_('Last name'),
	'address_line_1' => KText::_('Address 1'),
	'address_line_2' => KText::_('Address 2'),
	'postal_code' => KText::_('ZIP code'),
	'city' => KText::_('City'),
	'country_name' => KText::_('Country'),
	'state_name' => KText::_('State'),
	'email' => KText::_('Email'),
	'phone' => KText::_('Phone'),
);
?>
<div class="cb-card cb-account-address cb-account-address-<?php echo $prefix;?>">
	<h3 class="cb-account-address-title"><?php echo ($prefix === 'shipping') ? KText::_('Shipping address') : KText::_('Billing address');?></h3>
	<table class="cb-summary-table">
		<?php foreach ($rows as $field => $label) { ?>
			<?php
			$value = (string) ($customer->{$prefix.'_'.$field} ?? '');
			if ($field === 'state_name' && empty($customer->{$prefix.'_state_id'})) {
				$value = '';
			}
			if (trim($value) === '') {
				continue;
			}
			?>
			<tr class="cb-account-address-<?php echo hsc(str_replace('_', '-', $field));?>">
				<th scope="row"><?php echo hsc($label);?></th>
				<td><?php echo hsc($value);?></td>
			</tr>
		<?php } ?>
	</table>
</div>

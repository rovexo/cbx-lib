<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One field of a partner's customer in the customers tab's form (e-mail, phone, VAT ID). Reads $this->customerField:
 * name, label, type (email | tel | text), value, mode (hidden | optional | required, the store's customer fields),
 * autocomplete. Hidden: nothing is printed.
 *
 * @var $this ConfigboxViewCommerce2Partner
 */
$name = $this->customerField['name'];
$label = $this->customerField['label'];
$type = $this->customerField['type'];
$value = $this->customerField['value'];
$mode = $this->customerField['mode'];
$autocomplete = $this->customerField['autocomplete'];

if ($mode === 'hidden') {
	return;
}

$id = 'commerce2-customer-'.str_replace('_', '-', $name);
?>
<div class="c2p-field c2p-col-4 c2p-field-customer_<?php echo hsc($name);?><?php echo ($mode === 'required') ? ' is-required' : '';?>">
	<label for="<?php echo hsc($id);?>"><?php echo hsc($label);?><?php if ($mode === 'required') { ?> <span class="c2p-required" aria-hidden="true">*</span><?php } ?></label>
	<?php if ($type === 'tel') {
		// The country code follows the customer's address.
		echo ConfigboxPhoneHelper::renderField('customer_'.$name, $value, array('id' => $id, 'countryField' => 'address_country_id', 'required' => ($mode === 'required')));
	} else { ?>
		<input type="<?php echo hsc($type);?>" id="<?php echo hsc($id);?>" name="customer_<?php echo hsc($name);?>" value="<?php echo hsc($value);?>" autocomplete="<?php echo hsc($autocomplete);?>"<?php echo ($mode === 'required') ? ' required="required"' : '';?> />
	<?php } ?>
</div>

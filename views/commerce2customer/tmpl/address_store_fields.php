<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The fields a store added to the address (model_property_customization/address.php, key addressForms), below the
 * stock ones, in all three address forms: a new address in the Commerce checkout, the customer area's address form
 * and the address in the partner area's customer form. Override it to place or group them differently.
 *
 * Included by ConfigboxAddressStoreFields::renderFields(), which hands over:
 *
 * @var array[] $storeFields By field name: property (KenedoProperty), type (string, textarea, number, dropdown, radio,
 *                           boolean, phone), name (in the form: prefix and field name), label, value, choices (value =>
 *                           label), required, missing (the message for the empty field), maxLength, unit, tooltip,
 *                           autocomplete (the auto-fill token with the address's group, '' for none)
 * @var string  $form        checkout | customer_area | partner_area
 * @var string  $prefix      ship_, bill_ (checkout), address_ (the areas)
 * @var bool    $isCheckout  The checkout's form has its own markup (commerce2-field) and message lines filled by
 *                           configbox/commerce2checkout from data-message-missing; the areas' forms c2p-field
 *
 * Keep: the controls' names, data-required with data-message-missing and the line with the id <name>_error in the
 * checkout, required="required" with data-msg-required in the areas.
 */
foreach ($storeFields as $fieldName => $field) {

	$id = 'cb-'.$field['name'];
	$hintId = ($field['tooltip'] !== '') ? $id.'_hint' : '';
	$describedBy = trim(($isCheckout && $field['required'] ? $id.'_error ' : '').$hintId);

	$attributes = 'id="'.hsc($id).'" name="'.hsc($field['name']).'"'
		.($describedBy !== '' ? ' aria-describedby="'.hsc($describedBy).'"' : '')
		.($field['maxLength'] ? ' maxlength="'.(int) $field['maxLength'].'"' : '')
		.(!empty($field['autocomplete']) && $field['type'] !== 'boolean' && $field['type'] !== 'phone' ? ' autocomplete="'.hsc($field['autocomplete']).'"' : '');
	if ($field['required']) {
		$attributes .= $isCheckout
			? ' data-required="1" aria-required="true" data-message-missing="'.hsc($field['missing']).'"'
			: ' required="required" data-msg-required="'.hsc($field['missing']).'"';
	}
	$phoneAttributes = array();
	if ($field['required']) {
		$phoneAttributes = $isCheckout
			? array('data-required' => '1', 'data-message-missing' => $field['missing'])
			: array('data-msg-required' => $field['missing']);
	}
	$controlClass = $isCheckout ? ' class="cb-field"' : '';
	$mark = $field['required']
		? ($isCheckout ? '' : ' <span class="c2p-required" aria-hidden="true">*</span>')
		: ' <span class="'.($isCheckout ? 'cb-optional' : 'c2p-optional').'">'.KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional').'</span>';
	$wrapperClass = ($isCheckout ? 'commerce2-field' : 'c2p-field c2p-col-12').' cb-address-store-field cb-address-store-field-'.$fieldName.($field['required'] ? ' is-required' : '');
	?>
	<div class="<?php echo hsc($wrapperClass);?>">
		<?php if ($field['type'] === 'boolean') { ?>
			<input type="hidden" name="<?php echo hsc($field['name']);?>" value="0" />
			<label class="cb-check">
				<input type="checkbox" <?php echo $attributes;?> value="1"<?php echo ((int) $field['value']) ? ' checked="checked"' : '';?> />
				<span><?php echo hsc($field['label']);?></span>
			</label>
		<?php } else { ?>
			<label<?php echo $isCheckout ? ' class="cb-label"' : '';?> for="<?php echo hsc($id);?>"><?php echo hsc($field['label']).($field['unit'] !== '' ? ' ('.hsc($field['unit']).')' : '').$mark;?></label>
			<?php if ($field['type'] === 'textarea') { ?>
				<textarea<?php echo $controlClass;?> rows="3" <?php echo $attributes;?>><?php echo hsc($field['value']);?></textarea>
			<?php } elseif ($field['type'] === 'dropdown' || $field['type'] === 'radio') { ?>
				<span class="cb-select">
				<select class="cb-field" <?php echo $attributes;?>>
					<option value=""><?php echo KText::_('Please choose');?></option>
					<?php foreach ($field['choices'] as $choice => $choiceLabel) { ?>
						<option value="<?php echo hsc($choice);?>"<?php echo ((string) $choice === (string) $field['value']) ? ' selected="selected"' : '';?>><?php echo hsc($choiceLabel);?></option>
					<?php } ?>
				</select>
				<?php echo ConfigboxStorefrontIconHelper::get('chevron-down');?>
				</span>
			<?php } elseif ($field['type'] === 'phone') { ?>
				<?php echo ConfigboxPhoneHelper::renderField($field['name'], $field['value'], array(
					'id'           => $id,
					'countryField' => $isCheckout ? $prefix.'country_code' : 'address_country_id',
					'required'     => $field['required'],
					'attributes'   => $phoneAttributes,
				));?>
			<?php } else { ?>
				<input type="text"<?php echo $controlClass;?> <?php echo $attributes;?> value="<?php echo hsc($field['value']);?>"<?php echo ($field['type'] === 'number') ? ' inputmode="decimal"' : '';?> />
			<?php } ?>
		<?php } ?>
		<?php if ($hintId !== '') { ?><p class="cb-hint" id="<?php echo hsc($hintId);?>"><?php echo hsc($field['tooltip']);?></p><?php } ?>
		<?php if ($isCheckout) { ?><p class="cb-error-text commerce2-field-error" id="<?php echo hsc($id);?>_error"></p><?php } ?>
	</div>
	<?php
}

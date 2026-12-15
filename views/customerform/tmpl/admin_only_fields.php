<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCustomerform */
?>
<div class="admin-only-fields">

	<div class="customer-field customer-field-platform_user_id">
		<div class="form-field form-floating">
			<input class="form-control" type="text" id="platform_user_id" name="platform_user_id" placeholder="<?php echo KText::_('Platform User ID');?>" value="<?php echo intval($this->customerData->platform_user_id);?>" />
			<label for="platform_user_id"><?php echo KText::_('Platform User ID');?></label>
			<div class="invalid-feedback"></div>
		</div>
	</div>

	<div class="customer-field customer-field-group_id">
		<div class="form-field form-floating">
			<?php echo $this->groupDropDownHtml;?>
			<label for="group_id"><?php echo KText::_('Customer group');?></label>
			<div class="invalid-feedback"></div>
		</div>
	</div>

	<div class="customer-field customer-field-agent_use">
		<div class="form-field form-floating">
			<select class="form-select" id="agent_use" name="agent_use">
				<?php
				$agentUse = ConfigboxAgentAccess::normaliseOverride(isset($this->customerData->agent_use) ? $this->customerData->agent_use : null);
				$choices = ConfigboxAgentAccess::getUseChoices();
				// "As the level above" says what the levels above say, the chain shows under the field -
				// the property's inheritedValue.
				$inherited = ConfigboxInheritedValues::agentUse($this->customerData, null);
				$choices[$inherited['choice']] = $inherited['choiceLabel'];
				foreach ($choices as $value => $label) { ?>
					<option value="<?php echo hsc($value);?>"<?php echo ($agentUse === $value) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
				<?php } ?>
			</select>
			<label for="agent_use"><?php echo KText::_('AGENT_USE_LABEL', 'AI agent use');?></label>
			<?php echo KenedoProperty::renderInheritedHint($inherited);?>
			<div class="invalid-feedback"></div>
		</div>
	</div>

	<div class="customer-field customer-field-custom_1">
		<div class="form-field form-floating">
			<input class="form-control" type="text" id="custom_1" name="custom_1" placeholder="<?php echo KText::_('Custom field 1');?>" value="<?php echo hsc($this->customerData->custom_1);?>" />
			<label for="custom_1"><?php echo KText::_('Custom field 1');?></label>
			<div class="invalid-feedback"></div>
		</div>
	</div>

	<div class="customer-field customer-field-custom_2">
		<div class="form-field form-floating">
			<input class="form-control" type="text" id="custom_2" name="custom_2" placeholder="<?php echo KText::_('Custom field 2');?>" value="<?php echo hsc($this->customerData->custom_2);?>" />
			<label for="custom_2"><?php echo KText::_('Custom field 2');?></label>
			<div class="invalid-feedback"></div>
		</div>
	</div>

	<div class="customer-field customer-field-custom_3">
		<div class="form-field form-floating">
			<input class="form-control" type="text" id="custom_3" name="custom_3" placeholder="<?php echo KText::_('Custom field 3');?>" value="<?php echo hsc($this->customerData->custom_3);?>" />
			<label for="custom_3"><?php echo KText::_('Custom field 3');?></label>
			<div class="invalid-feedback"></div>
		</div>
	</div>

	<div class="customer-field customer-field-custom_4">
		<div class="form-field form-floating">
			<input class="form-control" type="text" id="custom_4" name="custom_4" placeholder="<?php echo KText::_('Custom field 4');?>" value="<?php echo hsc($this->customerData->custom_4);?>" />
			<label for="custom_4"><?php echo KText::_('Custom field 4');?></label>
			<div class="invalid-feedback"></div>
		</div>
	</div>

</div>

<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCustomerform */
?>
<div class="admin-only-fields">

	<?php
	echo $this->getTextFieldHtml('platform_user_id', KText::_('Platform User ID'), 'text', (int) $this->customerData->platform_user_id);
	echo $this->getFieldHtml('group_id', KText::_('Customer group'), $this->groupDropDownHtml);
	?>

	<div class="customer-field customer-field-agent_use">
		<div class="form-field">
			<label class="form-label" for="agent_use"><?php echo KText::_('AGENT_USE_LABEL', 'AI agent use');?></label>
			<select class="form-select" id="agent_use" name="agent_use" aria-describedby="agent_use_error">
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
			<?php echo KenedoProperty::renderInheritedHint($inherited);?>
			<p class="cb-error-text invalid-feedback" id="agent_use_error"></p>
		</div>
	</div>

	<?php
	echo $this->getTextFieldHtml('custom_1', KText::_('Custom field 1'));
	echo $this->getTextFieldHtml('custom_2', KText::_('Custom field 2'));
	echo $this->getTextFieldHtml('custom_3', KText::_('Custom field 3'));
	echo $this->getTextFieldHtml('custom_4', KText::_('Custom field 4'));
	?>

</div>

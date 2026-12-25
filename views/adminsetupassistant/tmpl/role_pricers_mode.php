<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Who prices requested quotes (the field quote_pricers_mode), asked once: as a switch inside the "Prices for quotes
 * that wait for prices" row of part role - "The sales partner’s regional sales manager first", else the people of the
 * row. The roles step names this part for the field in fieldsInPart, so the field list leaves it out; the row draws
 * it ($this->inRoleRow). Posted as quote_pricers_mode, manager or accounts.
 *
 * Hooks: .cb-sa-role-mode, input[name=quote_pricers_mode].
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
if (empty($this->inRoleRow) || !isset($this->properties['quote_pricers_mode'])) {
	return;
}
$property = $this->properties['quote_pricers_mode'];
$property->setData($this->record);
if ($property->isVisible() == false || $property->applies($this->record) == false) {
	return;
}
$isManager = ((string) $this->record->quote_pricers_mode === ConfigboxQuotePricing::MODE_MANAGER);
$disabled = $this->mayAct ? '' : ' disabled';
?>
<div class="form-check form-switch cb-sa-role-mode cb-sa-field" data-property="quote_pricers_mode">
	<input type="hidden" name="quote_pricers_mode" value="<?php echo hsc(ConfigboxQuotePricing::MODE_ACCOUNTS);?>"<?php echo $disabled;?>>
	<input class="form-check-input" type="checkbox" role="switch" id="cb-sa-pricers-mode" name="quote_pricers_mode" value="<?php echo hsc(ConfigboxQuotePricing::MODE_MANAGER);?>"<?php echo $isManager ? ' checked' : '';?><?php echo $disabled;?> aria-describedby="cb-sa-pricers-mode-hint">
	<label class="form-check-label" for="cb-sa-pricers-mode"><?php echo KText::_('SETUP_PRICERS_MANAGER_FIRST', 'The sales partner’s regional sales manager first');?></label>
	<p class="form-text" id="cb-sa-pricers-mode-hint"><?php echo KText::_('SETUP_PRICERS_MANAGER_FIRST_HINT', 'Where a quote’s sales partner has a regional sales manager who may price quotes, they get it; the people here get the others.');?></p>
	<div class="cb-sa-field-error text-danger" role="alert"></div>
</div>

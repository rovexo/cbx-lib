<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Where do you deliver?" - the labels depend on the country (helpers/data/compliance_rules.php, `delivery`), so this
 * part is swapped together with the result list when the country changes.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$compliance = $this->compliance;
?>
<fieldset class="cb-sa-choice-group cb-sa-delivery">
	<legend><?php echo KText::_('SETUP_ASSISTANT_DELIVERY_LABEL', 'Where do you deliver?');?></legend>
	<?php foreach ($compliance['deliveryLabels'] as $area => $label) { if ($label === '') { continue; } ?>
		<div class="form-check">
			<input class="form-check-input cb-sa-compliance-answer" type="checkbox" name="delivery_areas[]" id="cb-sa-area-<?php echo hsc($area);?>" value="<?php echo hsc($area);?>"<?php echo in_array($area, $compliance['areas'], true) ? ' checked' : '';?> />
			<label class="form-check-label" for="cb-sa-area-<?php echo hsc($area);?>"><?php echo hsc($label);?></label>
		</div>
	<?php } ?>
</fieldset>

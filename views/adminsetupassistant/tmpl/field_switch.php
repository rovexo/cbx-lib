<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A Yes/No setting of a step as a switch, its label beside it and its line under it ($this->switchField: name, value,
 * label, hint, badge, offWarning, errorId, shownFor, hidden) - the step's fieldSwitches instead of the Settings screen's
 * Yes/No buttons. shownFor (field, values): shown only while that field has one of the values (setupAssistant.js).
 * offWarning shows while the switch is off, as on the country step. A hidden 0 goes before the switch, so switching
 * off is posted too.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$field = $this->switchField;
$id = 'cb-sa-switch-'.$field['name'];
?>
<div class="cb-sa-field cb-sa-switch" data-property="<?php echo hsc($field['name']);?>" data-label="<?php echo hsc($field['label']);?>"<?php if (!empty($field['shownFor'])) { ?> data-shown-for="<?php echo hsc($field['shownFor'][0]);?>" data-shown-for-values="<?php echo hsc(json_encode($field['shownFor'][1]));?>"<?php } ?><?php echo !empty($field['hidden']) ? ' hidden' : '';?>>
	<input type="hidden" name="<?php echo hsc($field['name']);?>" value="0">
	<div class="form-check form-switch">
		<input class="form-check-input" type="checkbox" role="switch" name="<?php echo hsc($field['name']);?>" id="<?php echo hsc($id);?>" value="1"<?php echo ($field['value'] === '1') ? ' checked' : '';?><?php echo ($field['hint'] !== '') ? ' aria-describedby="'.hsc($id).'-hint"' : '';?>>
		<label class="form-check-label cb-sa-switch-label" for="<?php echo hsc($id);?>"><?php echo hsc($field['label']);?></label>
		<?php if ($field['badge'] !== '') { ?><span class="badge rounded-pill cb-sa-pill-required"><?php echo hsc($field['badge']);?></span><?php } ?>
		<?php if ($field['hint'] !== '') { ?><div class="form-text cb-sa-switch-hint" id="<?php echo hsc($id);?>-hint"><?php echo hsc($field['hint']);?></div><?php } ?>
	</div>
	<?php if (!empty($field['offWarning'])) { ?>
		<p class="cb-sa-result-warning" data-cb-sa-required-off<?php echo ($field['value'] === '1') ? ' hidden' : '';?>><span class="fa fa-exclamation-triangle" aria-hidden="true"></span> <?php echo hsc($field['offWarning']);?></p>
	<?php } ?>
	<div class="cb-sa-field-error text-danger" id="<?php echo hsc($field['errorId']);?>" role="alert"></div>
</div>

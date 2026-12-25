<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Your licence ($this->stepData, ConfigboxSetupStepLicence::prepare()). A working key: the green box with its end
 * and "Replace". Otherwise the key field; a key the server refuses gets its reason under the field.
 *
 * Hooks: input[name=license_key], .cb-sa-licence-replace.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$data = $this->stepData;
$disabled = $this->mayAct ? '' : ' disabled';
?>
<div class="cb-sa-licence" data-works="<?php echo $data['works'] ? '1' : '0';?>">

	<?php if ($data['works'] && $data['isDemo']) { ?>
		<div class="cb-sa-success" role="status">
			<span class="fa fa-check" aria-hidden="true"></span>
			<div>
				<p class="cb-sa-success-title"><?php echo KText::_('SETUP_STEP_LICENCE_DEMO_ACTIVE', 'Your demo licence is active');?></p>
				<p class="cb-sa-success-text">
					<?php if ($data['addons']) { ?><?php echo hsc(sprintf(KText::_('SETUP_STEP_LICENCE_DEMO_ADDONS', 'Every add-on is included – %s.'), implode(', ', $data['addons'])));?><?php } ?>
					<?php if ($data['termEndLong'] !== '') { ?><?php echo str_replace('{date}', '<strong>'.hsc($data['termEndLong']).'</strong>', hsc(KText::_('SETUP_STEP_LICENCE_DEMO_UNTIL', 'The demo runs until {date}.')));?><?php } ?>
				</p>
				<p class="cb-sa-success-note"><?php echo KText::_('SETUP_STEP_LICENCE_DEMO_KEEP', 'To keep the store afterwards, enter a licence key here. Everything you set up stays.');?></p>
			</div>
		</div>
		<button type="button" class="btn btn-link cb-disclosure cb-sa-licence-replace" aria-expanded="false" aria-controls="cb-sa-licence-key-field">
			<?php echo KText::_('SETUP_STEP_LICENCE_ENTER_KEY_TOGGLE', 'Enter a licence key');?>
		</button>
	<?php } elseif ($data['works']) { ?>
		<div class="cb-sa-licence-stored">
			<p class="property-label"><?php echo KText::_('SETUP_STEP_LICENCE_KEY', 'Licence key');?></p>
			<div class="cb-sa-licence-stored-line">
				<span class="form-control cb-sa-licence-stored-value"><span class="fa fa-lock" aria-hidden="true"></span> <?php echo hsc(str_replace('{ending}', $data['keyEnding'], KText::_('SETUP_STEP_LICENCE_STORED', 'Stored – ends in …{ending}')));?></span>
				<button type="button" class="btn btn-sm btn-outline-secondary cb-sa-licence-replace" aria-expanded="false" aria-controls="cb-sa-licence-key-field"><?php echo KText::_('SETUP_REPLACE', 'Replace');?></button>
			</div>
			<p class="form-text">
				<?php echo hsc($data['addons'] ? sprintf(KText::_('SETUP_STEP_LICENCE_BASE_WITH', 'Base licence with the add-ons %s.'), implode(', ', $data['addons'])) : KText::_('SETUP_STEP_LICENCE_BASE', 'Base licence, no add-ons.'));?>
				<?php if ($data['termEnd'] !== '') { ?><?php echo hsc(str_replace('{date}', $data['termEnd'], KText::_('SETUP_STEP_LICENCE_VALID_UNTIL_SENTENCE', 'Valid until {date}.')));?><?php } ?>
			</p>
		</div>
	<?php } ?>

	<div class="cb-sa-field" id="cb-sa-licence-key-field" data-property="license_key" data-label="<?php echo hsc(KText::_('SETUP_STEP_LICENCE_KEY', 'Licence key'));?>"<?php echo $data['works'] ? ' hidden' : '';?>>
		<label class="form-label property-label" for="cb-sa-licence-key"><?php echo KText::_('SETUP_STEP_LICENCE_KEY', 'Licence key');?></label>
		<input class="form-control cb-sa-licence-input" type="text" name="license_key" id="cb-sa-licence-key" autocomplete="off" spellcheck="false" aria-describedby="cb-sa-error-license_key cb-sa-licence-help"<?php echo $disabled;?>>
		<div class="cb-sa-field-error text-danger" id="cb-sa-error-license_key" role="alert"><?php echo ($data['hasKey'] && !$data['works']) ? hsc($data['stateText']) : '';?></div>
		<p class="form-text" id="cb-sa-licence-help"><?php echo KText::_('SETUP_STEP_LICENCE_HELP', 'Save and continue checks the key with the licence server for this website.');?></p>
	</div>

</div>

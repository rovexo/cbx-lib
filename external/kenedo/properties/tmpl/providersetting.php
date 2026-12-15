<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyProvidersetting
 */
$settingType = (string) $this->getPropertyDefinition('settingType', 'text');
$settingName = (string) $this->getPropertyDefinition('settingName');
// The INPUT name is provider-namespaced: appliesWhen only hides other providers' rows, their
// inputs still post — same-named fields (three providers declare test_mode) would clobber each
// other in the request without the prefix. The blob keys stay plain.
$inputName = hsc($this->getInputPrefix()).hsc((string) $this->getPropertyDefinition('providerKey')).'_'.hsc($settingName);
$value = $this->getFormValue();
$fieldId = 'pfield-'.hsc($settingName);
$helpText = (string) $this->getPropertyDefinition('helpText', '');

switch ($settingType) {

	case 'select': ?>
		<select class="form-select" name="<?php echo $inputName;?>" id="<?php echo $fieldId;?>">
			<?php foreach ((array) $this->getPropertyDefinition('choices', array()) as $choice => $title) { ?>
				<option value="<?php echo hsc($choice);?>"<?php echo ((string) $choice === $value) ? ' selected' : '';?>><?php echo hsc($title);?></option>
			<?php } ?>
		</select>
		<?php break;

	case 'toggle': ?>
		<select class="form-select" name="<?php echo $inputName;?>" id="<?php echo $fieldId;?>">
			<option value="1"<?php echo $value ? ' selected' : '';?>><?php echo KText::_('Yes');?></option>
			<option value="0"<?php echo $value ? '' : ' selected';?>><?php echo KText::_('No');?></option>
		</select>
		<?php break;

	case 'secret':
		// The secret never reaches this template: the form value is a PRESENCE FLAG ('1' stored, ''
		// empty - ConfigboxProviderSettings::readBlobForForm), and the field is the secret type's
		// (stored: "ends in ‧‧‧‧1234" + Replace). Blank or not posted = unchanged.
		echo KenedoPropertySecret::renderSecretInput($fieldId, $inputName, ($value !== '') ? $this->getSecretFormState() : null);
		break;

	case 'info':
		// A note, not an input: the helpText IS the content. Never stored (buildBlob skips info
		// fields), never posted - purely something the provider wants the admin to read.
		if ($helpText !== '') { ?>
			<div class="alert alert-info cbx-provider-note mb-0"><?php echo hsc($helpText);?></div>
		<?php }
		break;

	case 'status':
		// The provider's or adapter's own verdict on its configuration — evaluated on DECRYPTED,
		// SAVED settings. The wrapper names the settings' input prefix so admin.js can retire the
		// verdict the moment one of them is edited: a green "is set up" next to a field just
		// cleared would be a lie until the save.
		$statusPrefix = hsc($this->getInputPrefix()).hsc((string) $this->getPropertyDefinition('providerKey')).'_';
		try {
			$verdict = $this->getConfigurationProblem();
			?>
			<div class="cbx-provider-status" data-settings-prefix="<?php echo $statusPrefix;?>" data-stale-text="<?php echo hsc(KText::_('Changed - save to check these settings.'));?>">
			<?php if ($verdict['problem'] !== '') { ?>
				<div class="alert alert-warning cbx-provider-problem"><?php echo hsc($verdict['problem']);?></div>
			<?php } else { ?>
				<div class="alert alert-success cbx-provider-ready"><?php echo hsc($verdict['ready']);?></div>
			<?php } ?>
			</div>
			<?php
		}
		catch (Exception $e) { ?>
			<div class="alert alert-danger"><?php echo hsc($e->getMessage());?></div>
		<?php }
		break;

	case 'actions':
		// The part source's actions: kenedo form tasks (configbox/adminPartSources registers the
		// handlers), so each posts the record id, shows a busy state, and lands its answer in the
		// form's message area like a save does. Only once the record exists - a source has to be
		// saved before it can be tried.
		if (!empty($this->data->id)) {
			$buttons = array(
				array('syncFull',        'btn-outline-primary',   KText::_('Import every part now'), KText::_('Importing…')),
				array('syncIncremental', 'btn-outline-secondary', KText::_('Import what changed'),   KText::_('Importing…')),
				array('testConnection',  'btn-outline-secondary', KText::_('Test the connection'),   KText::_('Testing…')),
			);
			?>
			<div class="cb-part-source-actions">
				<?php foreach ($buttons as $button) { ?>
					<button type="button" class="btn btn-sm <?php echo $button[1];?> trigger-kenedo-form-task" data-task="<?php echo $button[0];?>">
						<span class="cb-idle"><?php echo hsc($button[2]);?></span>
						<span class="cb-busy-label"><?php echo hsc($button[3]);?></span>
					</button>
				<?php } ?>
			</div>
			<div class="form-text"><?php echo KText::_('A full import also marks the parts the source no longer delivers as obsolete. An import of what changed cannot see what disappeared, so it never does.');?></div>
			<?php
		}
		else { ?>
			<div class="form-text"><?php echo KText::_('Save the source first, then test it and import from it here.');?></div>
		<?php }
		break;

	default: ?>
		<input type="text" class="form-control" name="<?php echo $inputName;?>" id="<?php echo $fieldId;?>" value="<?php echo hsc($value);?>">

<?php }

if ($helpText !== '' && $settingType !== 'status' && $settingType !== 'info' && $settingType !== 'actions') { ?>
	<div class="form-text"><?php echo hsc($helpText);?></div>
<?php } ?>

<?php
defined('CB_VALID_ENTRY') or die();
/**
 * An AI provider's key on the AI assistant step (fields.php, $this->keyField): stored, it shows its ending with
 * Replace; replaced or new, an input with "Check the key". The key is checked when the field is left and with the
 * button (adminconfig.checkAiKey) - never on every keystroke. The answer shows under it: "The key works" or what the
 * provider said. Posted under the setting's own name; an empty input keeps the stored key.
 *
 * Hooks: .cb-sa-key[data-provider], .cb-sa-key-replace, .cb-sa-key-input, .cb-sa-key-check, .cb-sa-key-result.
 * Event (bubbling, on .cb-sa-key): cbx:setup-key-checked  detail {provider, ok, message}
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$field = $this->keyField;
$stored = ($field['state'] !== null);
$inputId = 'cb-sa-key-'.$field['name'];
?>
<div class="cb-sa-key<?php echo $stored ? ' is-stored' : '';?>" data-provider="<?php echo hsc($field['provider']);?>"
	data-text-works="<?php echo hsc(KText::_('SETUP_AI_KEY_WORKS', 'The key works. Checked just now.'));?>">
	<?php if ($stored) { ?>
		<div class="cb-sa-key-stored">
			<span class="cb-sa-key-stored-text"><span class="fa fa-lock" aria-hidden="true"></span> <?php echo hsc(($field['state'] === '') ? KText::_('SETUP_AI_KEY_STORED', 'Stored') : sprintf(KText::_('SETUP_AI_KEY_STORED_ENDING', 'Stored – ends in …%s'), $field['state']));?></span>
			<button type="button" class="btn btn-outline-secondary btn-sm cb-sa-key-replace" aria-controls="<?php echo hsc($inputId);?>"><?php echo KText::_('SETUP_AI_KEY_REPLACE', 'Replace');?></button>
		</div>
	<?php } ?>
	<div class="cb-sa-key-entry"<?php echo $stored ? ' hidden' : '';?>>
		<input type="password" class="form-control cb-sa-key-input" id="<?php echo hsc($inputId);?>" name="<?php echo hsc($field['name']);?>" value="" autocomplete="new-password" spellcheck="false" aria-label="<?php echo hsc($field['label']);?>" aria-describedby="<?php echo hsc($field['errorId']);?> <?php echo hsc($inputId);?>-result"<?php echo $stored ? ' disabled' : '';?>>
		<button type="button" class="btn btn-outline-secondary cb-sa-key-check">
			<span class="cb-sa-idle"><?php echo KText::_('SETUP_AI_KEY_CHECK', 'Check the key');?></span>
			<span class="cb-sa-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('SETUP_AI_KEY_CHECKING', 'Checking…');?></span>
		</button>
	</div>
	<div class="cb-sa-key-result" id="<?php echo hsc($inputId);?>-result" role="status" aria-live="polite"></div>
	<p class="form-text cb-sa-key-note"><?php echo hsc($field['note']);?></p>
	<?php if (!$stored) { ?>
		<p class="form-text cb-sa-key-get"><a href="<?php echo hsc($field['consoleUrl']);?>" target="_blank" rel="noopener"><?php echo hsc(sprintf(KText::_('SETUP_AI_KEY_GET', 'No key yet? Make one in your %s account'), $field['providerName']));?> <span class="fa fa-external-link-alt" aria-hidden="true"></span><span class="visually-hidden"> <?php echo KText::_('SETUP_OPENS_NEW_TAB', '(opens in a new tab)');?></span></a></p>
	<?php } ?>
</div>

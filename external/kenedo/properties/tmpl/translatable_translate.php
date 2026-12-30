<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The button that fills in the translations of a field with the store's own AI, what came of it, and the way back.
 * Nothing is saved before the form is. Only there when the store translates with AI (FormTranslator::isOn()).
 *
 * Hooks of configbox/translateField: .cb-translate-field (data-lang-type, data-title-field, data-texts),
 * .cb-translate-field-text, -hint, -result, -error, -undo.
 *
 * @var $this KenedoPropertyTranslatable
 * @var array $values langType, titleField (name of the record's title in the default language), mainLanguage, isMainEmpty
 */
$texts = array(
	'idle' => KText::_('CBX_TRANSLATED_BUTTON', 'Translate'),
	'busy' => KText::_('CBX_TRANSLATED_BUSY', 'Translating…'),
	'again' => KText::_('CBX_TRANSLATED_AGAIN', 'Translate again'),
	'retry' => KText::_('CBX_TRANSLATED_TRY_AGAIN', 'Try again'),
	'one' => KText::_('CBX_TRANSLATED_DONE_ONE', '1 translation filled in. It is saved with the form.'),
	'more' => KText::_('CBX_TRANSLATED_DONE', '%s translations filled in. They are saved with the form.'),
);
?>
<span class="cb-translate-field-hint"<?php echo $values['isMainEmpty'] ? '' : ' hidden';?>><?php echo hsc(sprintf(KText::_('CBX_TRANSLATED_FIRST', 'Fill in %s first.'), $values['mainLanguage']));?></span>
<button type="button" class="btn cb-translate-field"<?php echo $values['isMainEmpty'] ? ' disabled' : '';?> data-lang-type="<?php echo (int) $values['langType'];?>" data-title-field="<?php echo hsc($values['titleField']);?>" data-texts="<?php echo hsc(json_encode($texts));?>">
	<svg class="cb-translate-field-icon" aria-hidden="true" width="16" height="16" viewBox="0 0 16 16"><path d="M6.5 1.5l1.3 3.7 3.7 1.3-3.7 1.3-1.3 3.7-1.3-3.7L1.5 6.5l3.7-1.3zM12.5 9.5l.7 1.8 1.8.7-1.8.7-.7 1.8-.7-1.8-1.8-.7 1.8-.7z" fill="currentColor"/></svg>
	<span class="spinner-border spinner-border-sm cb-translate-field-busy" aria-hidden="true" hidden></span>
	<span class="cb-translate-field-text"><?php echo hsc($texts['idle']);?></span>
</button>
<div class="cb-translate-field-messages">
	<p class="cb-translate-field-result" role="status" hidden>
		<span class="cb-translate-field-count"></span>
		<button type="button" class="btn btn-link cb-translate-field-undo"><?php echo hsc(KText::_('CBX_TRANSLATED_UNDO', 'Undo'));?></button>
	</p>
	<p class="cb-translate-field-error" role="alert" hidden>
		<span class="cb-translate-field-reason"></span>
		<?php if (ConfigboxBackOfficePermissions::canEditSettings()) { ?>
			<a href="<?php echo hsc(\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Catalog\Translation\Form\FormTranslator::class)->getSettingsUrl());?>"><?php echo hsc(KText::_('CBX_TRANSLATED_SETTINGS', 'AI settings'));?></a>
		<?php } ?>
	</p>
</div>
<template class="cb-translate-field-billed-template"><?php echo $this->renderPart('billed');?></template>

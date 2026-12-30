<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Which model translates the fields of a form, who pays for it, and where to change it. configbox/translateField puts it
 * once at the end of the form.
 *
 * @var $this KenedoPropertyTranslatable
 */
$translator = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Catalog\Translation\Form\FormTranslator::class);
?>
<p class="cb-translate-field-billed">
	<?php echo hsc(sprintf(KText::_('CBX_TRANSLATED_WITH', 'The button Translate uses %s on the AI key of your store, billed by tokens.'), $translator->getModelName()));?>
	<?php if (ConfigboxBackOfficePermissions::canEditSettings()) { ?>
		<a href="<?php echo hsc($translator->getSettingsUrl());?>"><?php echo hsc(KText::_('CBX_TRANSLATE_CHANGE_MODEL', 'Change the model'));?></a>
	<?php } ?>
</p>

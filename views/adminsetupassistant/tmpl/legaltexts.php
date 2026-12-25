<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The legal step: the store's legal texts ($this->legalTexts, ConfigboxSetupLegalTexts::getRows()), each written and
 * edited in a dialog over the step (part legaltext_dialog). The rows are the part legaltexts_rows - saving a text
 * renders it again.
 *
 * Hooks: .cb-sa-legal-rows (replaced after a save), .cb-sa-legal-edit[data-legal-text] (opens the dialog).
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
?>
<section class="cb-sa-legal" aria-labelledby="cb-sa-legal-heading">
	<h3 class="cb-sa-legal-heading" id="cb-sa-legal-heading"><?php echo KText::_('SETUP_ASSISTANT_LEGAL_TEXTS_TITLE', 'Your legal texts');?></h3>
	<div class="cb-sa-legal-rows">
		<?php $this->renderView('legaltexts_rows'); ?>
	</div>
</section>
<?php $this->renderView('legaltext_dialog'); ?>

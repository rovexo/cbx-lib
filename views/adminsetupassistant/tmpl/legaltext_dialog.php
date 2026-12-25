<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The legal step's editor dialog, filled by configbox/setupLegalTexts from the task getLegalText: a tab per language
 * (with "Missing" where the text is not written in it), the editor with its toolbar, the version it will be saved as
 * (and, once saved, the version it was saved as), and beside it "Start from" (the template, part legaltemplate_<key>),
 * "Insert" (the store's name, address, …) and "Let the assistant draft it" (only where the back-office assistant works:
 * $this->hasAssistantTab). "Save the text" sends every language (task storeLegalText); the places still to fill in
 * ([fill in]) are highlighted whenever the text is opened.
 *
 * Hooks: .cb-sa-legal-dialog, .cb-sa-legal-tabs, .cb-sa-legal-editor[data-lang], .cb-sa-legal-tool[data-command],
 * .cb-sa-legal-template, .cb-sa-legal-inserts, .cb-sa-legal-draft, .cb-sa-legal-save, .cb-sa-legal-dismiss, .cb-sa-legal-error,
 * .cb-sa-legal-gaps (the warning after a save that left the template's places to fill in in the text).
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
?>
<div class="modal fade cb-sa-legal-dialog" tabindex="-1" aria-labelledby="cb-sa-legal-dialog-title" aria-hidden="true"
	data-text-missing="<?php echo hsc(KText::_('SETUP_ASSISTANT_LEGAL_MISSING', 'Missing'));?>"
	data-text-version="<?php echo hsc(KText::_('SETUP_LEGAL_VERSION_NEXT', 'Saving makes this version %s. Customers keep the version they accepted with their order.'));?>"
	data-text-version-saved="<?php echo hsc(KText::_('SETUP_LEGAL_VERSION_SAVED', 'Saved as version %s. Customers keep the version they accepted with their order.'));?>"
	data-text-cancel="<?php echo hsc(KText::_('SETUP_CANCEL', 'Cancel'));?>"
	data-text-close="<?php echo hsc(KText::_('SETUP_ASSISTANT_CLOSE', 'Close'));?>"
	data-gap-markers="<?php echo hsc(json_encode(array_values(array_unique(array(KText::_('SETUP_LEGAL_FILL_IN', '[fill in]'), '[fill in]')))));?>"
	data-text-draft="<?php echo hsc(KText::_('SETUP_LEGAL_DRAFT_ASK', 'Draft the %1$s of my store in %2$s. Use what you know about the store, and mark what I must fill in.'));?>"
	data-text-link="<?php echo hsc(KText::_('SETUP_LEGAL_LINK_PROMPT', 'Address of the link'));?>">
	<div class="modal-dialog modal-xl modal-dialog-scrollable">
		<div class="modal-content">
			<div class="modal-header">
				<h2 class="modal-title fs-5" id="cb-sa-legal-dialog-title"></h2>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('SETUP_ASSISTANT_CLOSE', 'Close'));?>"></button>
			</div>
			<div class="modal-body">
				<div class="cb-sa-legal-loading" role="status">
					<span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('SETUP_LEGAL_LOADING', 'Opening the text…');?>
				</div>
				<div class="cb-sa-legal-body" hidden>
					<ul class="nav nav-tabs cb-sa-legal-tabs" role="tablist"></ul>
					<p class="cb-sa-legal-note" hidden></p>
					<div class="cb-sa-legal-grid">
						<div class="cb-sa-legal-main">
							<div class="cb-sa-legal-toolbar" role="toolbar" aria-label="<?php echo hsc(KText::_('SETUP_LEGAL_TOOLBAR', 'Format'));?>">
								<button type="button" class="btn btn-sm btn-outline-secondary cb-sa-legal-tool" data-command="bold" title="<?php echo hsc(KText::_('SETUP_LEGAL_BOLD', 'Bold'));?>"><strong>B</strong></button>
								<button type="button" class="btn btn-sm btn-outline-secondary cb-sa-legal-tool" data-command="italic" title="<?php echo hsc(KText::_('SETUP_LEGAL_ITALIC', 'Italic'));?>"><em>I</em></button>
								<button type="button" class="btn btn-sm btn-outline-secondary cb-sa-legal-tool" data-command="heading" title="<?php echo hsc(KText::_('SETUP_LEGAL_HEADING', 'Heading'));?>">H</button>
								<button type="button" class="btn btn-sm btn-outline-secondary cb-sa-legal-tool" data-command="insertUnorderedList" title="<?php echo hsc(KText::_('SETUP_LEGAL_LIST', 'List'));?>"><span class="fa fa-list-ul" aria-hidden="true"></span></button>
								<button type="button" class="btn btn-sm btn-outline-secondary cb-sa-legal-tool" data-command="createLink" title="<?php echo hsc(KText::_('SETUP_LEGAL_LINK', 'Link'));?>"><span class="fa fa-link" aria-hidden="true"></span></button>
							</div>
							<div class="cb-sa-legal-editors"></div>
							<p class="cb-sa-legal-version"></p>
						</div>
						<aside class="cb-sa-legal-side">
							<section class="cb-sa-legal-card cb-sa-legal-template" hidden>
								<h3 class="cb-sa-legal-card-title"><?php echo KText::_('SETUP_LEGAL_START_FROM', 'Start from');?></h3>
								<p class="cb-sa-legal-template-text"></p>
								<button type="button" class="btn btn-sm btn-outline-secondary cb-sa-legal-use-template"></button>
							</section>
							<section class="cb-sa-legal-card cb-sa-legal-inserts" hidden>
								<h3 class="cb-sa-legal-card-title"><?php echo KText::_('SETUP_LEGAL_INSERT', 'Insert');?></h3>
								<div class="cb-sa-legal-insert-list"></div>
							</section>
							<?php // Only with the back-office assistant at work: the AI add-on, switched on, with a key (as the step's "Ask the assistant") ?>
							<?php if ($this->hasAssistantTab) { ?>
								<button type="button" class="btn btn-sm btn-outline-secondary cb-sa-legal-draft"><span class="fa fa-magic" aria-hidden="true"></span> <?php echo KText::_('SETUP_LEGAL_DRAFT', 'Let the assistant draft it');?></button>
							<?php } ?>
						</aside>
					</div>
				</div>
				<p class="cb-sa-legal-error text-danger" role="alert" hidden></p>
				<p class="cb-sa-legal-gaps alert alert-warning mb-0" role="status" hidden></p>
			</div>
			<div class="modal-footer">
				<?php // "Cancel" until the text is saved, "Close" after (configbox/setupLegalTexts) ?>
				<button type="button" class="btn btn-outline-secondary cb-sa-legal-dismiss" data-bs-dismiss="modal"><?php echo KText::_('SETUP_CANCEL', 'Cancel');?></button>
				<button type="button" class="btn btn-primary cb-sa-legal-save" disabled>
					<span class="cb-sa-idle"><?php echo KText::_('SETUP_LEGAL_SAVE', 'Save the text');?></span>
					<span class="cb-sa-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('SETUP_SAVING', 'Saving…');?></span>
				</button>
			</div>
		</div>
	</div>
</div>

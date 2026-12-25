<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The rows of the legal step's table of texts: name (with "New" for a text the store has not seen), state and what it
 * says, and the button that opens the editor dialog. Rendered again after a save (task storeLegalText). An optional
 * text (the imprint) shows "Optional" while empty, and once written the link to its page (pageUrl) - for the site's
 * own footer or menu. A text saved with the template's places to fill in still in it shows "Has gaps" and how many.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$states = array(
	'written' => array('class' => 'text-bg-success', 'label' => KText::_('SETUP_ASSISTANT_LEGAL_WRITTEN', 'Written')),
	// Saved with the template's places to fill in still in it (ConfigboxSetupLegalTexts::getGapCount())
	'gaps' => array('class' => 'text-bg-warning', 'label' => KText::_('SETUP_ASSISTANT_LEGAL_GAPS', 'Has gaps')),
	'missing' => array('class' => 'text-bg-danger', 'label' => KText::_('SETUP_ASSISTANT_LEGAL_MISSING', 'Missing')),
	'optional' => array('class' => 'text-bg-secondary', 'label' => KText::_('SETUP_ASSISTANT_LEGAL_OPTIONAL', 'Optional')),
	'statutory' => array('class' => 'text-bg-secondary', 'label' => KText::_('SETUP_ASSISTANT_LEGAL_STATUTORY', 'Official EU form')),
	'site' => array('class' => 'text-bg-success', 'label' => KText::_('SETUP_ASSISTANT_LEGAL_WRITTEN', 'Written')),
);
$actions = array(
	'edit' => KText::_('SETUP_LEGAL_EDIT', 'Edit'),
	'change' => KText::_('SETUP_LEGAL_CHANGE', 'Change'),
	'writeown' => KText::_('SETUP_LEGAL_WRITE_OWN', 'Write your own'),
	'write' => KText::_('SETUP_ASSISTANT_LEGAL_WRITE', 'Write it'),
);
?>
<ul class="cb-sa-legal-list">
	<?php foreach ($this->legalTexts as $text) { $state = isset($states[$text['state']]) ? $states[$text['state']] : $states['missing']; ?>
		<li class="cb-sa-legal-row" data-legal-text="<?php echo hsc($text['key']);?>" data-state="<?php echo hsc($text['state']);?>">
			<span class="cb-sa-legal-name">
				<?php echo hsc($text['label']);?>
				<?php if (!empty($text['isNew'])) { ?><span class="badge rounded-pill cb-sa-badge cb-sa-badge--new"><?php echo KText::_('SETUP_STATE_NEW', 'New');?></span><?php } ?>
			</span>
			<span class="cb-sa-legal-state">
				<span class="badge <?php echo hsc($state['class']);?>"><?php echo hsc($state['label']);?></span>
				<?php if ($text['detail'] !== '') { ?><span class="cb-sa-legal-detail"><?php echo hsc($text['detail']);?></span><?php } ?>
				<?php if (!empty($text['pageUrl'])) { ?><a class="cb-sa-legal-page-link" href="<?php echo hsc($text['pageUrl']);?>" target="_blank" rel="noopener"><?php echo KText::_('SETUP_LEGAL_OPEN_PAGE', 'Open the page');?><span class="visually-hidden">: <?php echo hsc($text['label']);?></span> <span class="fa fa-external-link-alt" aria-hidden="true"></span></a><?php } ?>
			</span>
			<span class="cb-sa-legal-action">
				<?php if ($this->mayAct) { ?>
					<button type="button" class="btn btn-sm <?php echo ($text['action'] === 'write' && $text['state'] !== 'optional') ? 'btn-primary' : 'btn-outline-secondary';?> cb-sa-legal-edit" data-legal-text="<?php echo hsc($text['key']);?>">
						<span class="fa fa-pencil-alt" aria-hidden="true"></span> <?php echo hsc($actions[$text['action']] ?? $actions['edit']);?><span class="visually-hidden">: <?php echo hsc($text['label']);?></span>
					</button>
				<?php } ?>
			</span>
		</li>
	<?php } ?>
</ul>

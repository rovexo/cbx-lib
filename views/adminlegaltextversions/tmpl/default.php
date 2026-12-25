<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewAdminlegaltextversions
 *
 * Under a legal text's editor: "Version of <date> · Version history", the history folded away (part 'list').
 */
?>
<div class="cb-legal-versions" data-cb-legal-versions="<?php echo hsc($this->textKey);?>">
	<?php if (!$this->current) { ?>
		<p class="form-text cb-legal-versions-none"><?php echo hsc(KText::_('LEGAL_VERSIONS_NONE', 'No version kept yet – one is kept each time you save a change.'));?></p>
	<?php } else { ?>
		<details class="cb-fold cb-legal-versions-fold">
			<summary class="cb-fold-summary form-text cb-legal-versions-summary" aria-expanded="false">
				<span class="cb-legal-versions-current"><?php echo hsc(sprintf(KText::_('LEGAL_VERSIONS_CURRENT', 'Version of %s'), $this->current->date));?></span>
				·
				<span class="cb-legal-versions-toggle"><span class="cb-fold-chevron" aria-hidden="true"></span><?php echo hsc(KText::_('LEGAL_VERSIONS_HISTORY', 'Version history'));?></span>
			</summary>
			<?php $this->renderView('list'); ?>
		</details>
	<?php } ?>
</div>

<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The "Data protection" card of a customer screen. Parts: inventory, requests, download, anonymise - and, once the
 * person was anonymised, done in their place - each can be overridden alone (templates/adminprivacycard/<part>.php).
 * Behaviour: configbox/adminPrivacy.
 *
 * @var ConfigboxViewAdminprivacycard $this
 */
if (!$this->subject) {
	return;
}
?>
<div class="card mt-3 cb-privacy-card" data-subject-param="<?php echo hsc($this->subjectParam);?>" data-subject-id="<?php echo (int) $this->subjectId;?>">
	<div class="card-body">
		<h2 class="h6 cb-privacy-card-title"><?php echo KText::_('PRIVACY_CARD_TITLE', 'Data protection');?></h2>
		<p class="small text-body-secondary mb-2 cb-privacy-card-intro"><?php echo KText::_('PRIVACY_CARD_INTRO', 'When this person asks what you keep about them, download it for them. When they ask you to delete it, anonymise them. Nothing here happens by itself.');?></p>

		<?php if ($this->isAnonymised()) { ?>

			<?php $this->renderView('done'); ?>

		<?php } else { ?>

			<?php $this->renderView('inventory'); ?>

			<?php $this->renderView('requests'); ?>

			<div class="mt-2 cb-privacy-download-row">
				<?php $this->renderView('download'); ?>
			</div>

			<?php $this->renderView('anonymise'); ?>

		<?php } ?>
	</div>
</div>

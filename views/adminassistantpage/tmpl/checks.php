<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminassistantpage $this */
?>
<section class="cb-assistant-page-card cb-assistant-page-checks" data-ready="<?php echo $this->page['isReady'] ? '1' : '0';?>">
	<div class="cb-assistant-page-head">
		<h2><?php echo hsc(KText::_('ASSISTANT_PAGE_CHECKS', 'Is everything ready?'));?></h2>
		<button type="button" class="btn btn-outline-secondary btn-sm cb-assistant-page-check-again"><?php echo hsc(KText::_('ASSISTANT_PAGE_CHECK_AGAIN', 'Check again'));?></button>
	</div>
	<ul>
		<?php foreach ($this->page['checks'] as $check) { ?>
		<li data-check="<?php echo hsc($check['key']);?>" data-state="<?php echo hsc($check['state']);?>">
			<span class="cb-assistant-page-check-icon" role="img" aria-label="<?php echo hsc($check['state'] === ConfigboxAssistantPages::STATE_OK ? KText::_('ASSISTANT_PAGE_STATE_OK', 'In order') : ($check['state'] === ConfigboxAssistantPages::STATE_MISSING ? KText::_('ASSISTANT_PAGE_STATE_MISSING', 'Missing') : KText::_('ASSISTANT_PAGE_STATE_NOTE', 'Note')));?>"><?php echo ConfigboxViewAdminassistant::getIcon($check['state'] === ConfigboxAssistantPages::STATE_OK ? 'check' : ($check['state'] === ConfigboxAssistantPages::STATE_MISSING ? 'alert' : 'info'));?></span>
			<div class="cb-assistant-page-check-text">
				<strong><?php echo hsc($check['title']);?></strong>
				<p class="cb-assistant-page-note"><?php echo hsc($check['text']);?></p>
			</div>
			<div class="cb-assistant-page-links"><?php echo $this->getLinksHtml($check['links']);?></div>
		</li>
		<?php } ?>
	</ul>
</section>

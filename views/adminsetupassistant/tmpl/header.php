<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The assistant's header: "Set up {store}", how many steps are done and how many required ones are left, the
 * assistant (where the back office has one) and "Close – continue later".
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$requiredLeft = count($this->progress['requiredLeft']);
?>
<header class="cb-sa-header">
	<div class="cb-sa-header-text">
		<h1 class="cb-sa-header-title"><?php echo hsc(str_replace('{store}', $this->storeName, KText::_('SETUP_HEADER_TITLE', 'Set up {store}')));?></h1>
		<p class="cb-sa-header-count">
			<span class="cb-sa-count-done"><?php echo hsc(sprintf(KText::_('SETUP_HEADER_DONE', '%1$d of %2$d done'), $this->progress['done'], $this->progress['total']));?></span>
			<?php if ($requiredLeft) { ?>
				· <span class="cb-sa-count-required"><?php echo hsc(sprintf(KText::_('SETUP_HEADER_REQUIRED_LEFT', '%d required left'), $requiredLeft));?></span>
			<?php } elseif ($this->progress['readyToSell']) { ?>
				· <span class="cb-sa-count-ready"><?php echo KText::_('SETUP_HEADER_READY', 'ready to sell');?></span>
			<?php } ?>
		</p>
	</div>
	<div class="cb-sa-header-actions">
		<?php if ($this->hasAssistantTab) { ?>
			<button type="button" class="btn btn-outline-secondary cb-sa-ask" data-ask="<?php echo hsc(KText::_('SETUP_ASK_GENERAL', 'Help me set up my store.'));?>">
				<span class="fa fa-magic" aria-hidden="true"></span> <?php echo KText::_('SETUP_ASK_ASSISTANT', 'Ask the assistant');?>
			</button>
		<?php } ?>
		<a class="btn btn-outline-secondary cb-sa-close" href="<?php echo hsc($this->urlDashboard);?>"><?php echo KText::_('SETUP_CLOSE_LATER', 'Close – continue later');?></a>
	</div>
</header>

<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewAdmintrackingevent
 */
?>
<div <?php echo $this->getViewAttributes();?>>

	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo hsc($this->getPageTitle());?>
			<?php if ($this->statusLabel !== '') { ?><span class="badge text-bg-<?php echo hsc($this->statusBadge);?> cb-tracking-status"><?php echo hsc($this->statusLabel);?></span><?php } ?>
		</h1>
		<div class="cb-task-buttons">
			<?php if ($this->canSendAgain) { ?>
				<button type="button" class="btn btn-primary trigger-tracking-send-again" data-id="<?php echo (int) $this->event->id;?>">
					<span class="cb-tracking-idle"><?php echo hsc(KText::_('TRACKING_SEND_AGAIN', 'Send again'));?></span>
					<span class="cb-tracking-busy" hidden="hidden"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span><?php echo hsc(KText::_('TRACKING_SENDING', 'Sending…'));?></span>
				</button>
			<?php } ?>
			<a class="btn btn-outline-secondary" href="<?php echo hsc($this->urlList);?>"><?php echo hsc(KText::_('TRACKING_BACK_TO_LIST', 'Back to the list'));?></a>
		</div>
	</div>

	<?php if (!$this->event) { ?>
		<p><?php echo hsc(KText::_('TRACKING_EVENT_GONE', 'This event does not exist any more.'));?></p>
	<?php } else {
		$this->renderView('sending');
		$this->renderView('summary');
		$this->renderView('items');
		$this->renderView('raw');
	} ?>

</div>

<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * Conversations the analysis has read that are not in the list yet, with the button that brings them in.
 */
?>
<div class="cbr-note cbr-note--info" data-cadv-pending="<?php echo (int) $this->pendingCount;?>">
	<span class="cbr-note-icon fa fa-comment" aria-hidden="true"></span>
	<div class="cbr-note-text">
		<strong><?php echo hsc(($this->pendingCount === 1)
			? KText::_('RECOMMENDATIONS_FOLD_IN_ONE', 'One analysed conversation is not in the list yet.')
			: sprintf(KText::_('RECOMMENDATIONS_FOLD_IN_MANY', '%s analysed conversations are not in the list yet.'), $this->pendingCount));?></strong>
		<p class="cbr-bad" role="alert" data-cbr-foldin-error hidden></p>
	</div>
	<?php if ($this->canCompose) { ?>
		<?php echo $this->getBusyButton(KText::_('RECOMMENDATIONS_FOLD_IN', 'Bring them in now'), array('type' => 'button', 'class' => 'btn btn-outline-secondary cbr-button', 'data-cadv-reconcile' => ''), '', KText::_('Working…'));?>
	<?php } ?>
</div>

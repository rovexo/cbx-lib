<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * What can be done with it now, the next step first. A change that asks something first opens its dialog (part
 * `dialogs`); the others save at once. Under it: what a save said.
 */
$rec = $this->detail;
$id = (int) $rec->id;
$isVendor = ($rec->stakeholder === ConfigboxRecommendationWorkflow::AUDIENCE_VENDOR);
$allowed = $this->allowedStatuses;

// The next step on its way stands out; dismissing stands apart.
$first = '';
foreach (array(ConfigboxRecommendationWorkflow::STATUS_IN_PROGRESS, ConfigboxRecommendationWorkflow::STATUS_COMPLETED, ConfigboxRecommendationWorkflow::STATUS_REVIEW) as $status) {
	$isBackwards = ($status === ConfigboxRecommendationWorkflow::STATUS_IN_PROGRESS && $rec->status !== ConfigboxRecommendationWorkflow::STATUS_OPEN);
	if (in_array($status, $allowed, true) && !$isBackwards) {
		$first = $status;
		break;
	}
}
if ($first !== '') {
	$allowed = array_merge(array($first), array_diff($allowed, array($first)));
}
$dismissed = ConfigboxRecommendationWorkflow::STATUS_DISMISSED;
$showsVendor = $isVendor && $this->vendorPending && $this->mayManage;
?>
<div class="cbr-actions" data-cbr-actions>

	<?php if ($showsVendor) { ?>
		<?php echo $this->getBusyButton(KText::_('RECOMMENDATION_VENDOR_SEND', 'Send to the software vendor'), array('type' => 'submit', 'form' => 'cbr-vendor-form', 'class' => 'btn btn-primary cbr-button', 'data-cbr-task' => 'vendorSendAjax'), 'fa-paper-plane', KText::_('RECOMMENDATION_VENDOR_SENDING', 'Sending…'));?>
		<?php echo $this->getBusyButton(KText::_('RECOMMENDATION_VENDOR_SAVE', 'Save the changes'), array('type' => 'submit', 'form' => 'cbr-vendor-form', 'class' => 'btn btn-outline-secondary cbr-button', 'data-cbr-task' => 'vendorReviseAjax'));?>
		<button type="button" class="btn btn-link cbr-button cbr-button--danger" data-cbr-dialog="#cbr-dialog-keep"><?php echo KText::_('RECOMMENDATION_VENDOR_KEEP_OPEN', 'Keep it back…');?></button>
	<?php } ?>

	<?php if ($this->canTake) { ?>
		<form data-cbr-form="assignAjax" class="cbr-inline">
			<input type="hidden" name="user_id" value="<?php echo (int) $this->currentUserId;?>" />
			<?php echo $this->getBusyButton(KText::_('RECOMMENDATION_TAKE', 'Take it'), array('type' => 'submit', 'class' => 'btn btn-primary cbr-button', 'data-cbr-take' => ''));?>
		</form>
	<?php } ?>

	<?php foreach ($allowed as $index => $status) {
		if ($status === $dismissed) {
			continue;
		}
		$class = 'btn cbr-button '.(($status === $first && !$this->canTake) ? 'btn-primary' : 'btn-outline-secondary');
		$label = $this->getStatusActionLabel($status, $rec);
		?>
		<?php if ($this->getStatusDialog($status, $rec)) { ?>
			<button type="button" class="<?php echo $class;?>" data-cbr-status="<?php echo hsc($status);?>" data-cbr-dialog="#cbr-dialog-<?php echo hsc($status);?>"><?php echo hsc($label);?></button>
		<?php } else { ?>
			<form data-cbr-form="statusAjax" class="cbr-inline">
				<input type="hidden" name="status" value="<?php echo hsc($status);?>" />
				<?php echo $this->getBusyButton($label, array('type' => 'submit', 'class' => $class, 'data-cbr-status' => $status));?>
			</form>
		<?php } ?>
		<?php if ($index === 0 && $this->assistantAvailable && $this->isActive($rec)) { ?>
			<button type="button" class="btn btn-outline-secondary cbr-button" data-cbr-assistant data-cb-assistant-prompt="<?php echo hsc($this->getAgentPromptFor('#'.$id));?>"><span class="fa fa-magic" aria-hidden="true"></span> <?php echo KText::_('RECOMMENDATION_ASSISTANT', 'Let the assistant do it');?></button>
		<?php } ?>
	<?php } ?>

	<?php if (in_array($dismissed, $allowed, true) && !$showsVendor) { ?>
		<button type="button" class="btn btn-link cbr-button cbr-button--danger" data-cbr-status="<?php echo hsc($dismissed);?>" data-cbr-dialog="#cbr-dialog-<?php echo hsc($dismissed);?>"><?php echo hsc($this->getStatusActionLabel($dismissed, $rec));?></button>
	<?php } ?>

	<?php if (!$allowed && !$showsVendor && !$this->canTake && !$this->mayWork) { ?>
		<p class="cbr-read-only"><?php echo ($rec->assigned_to_id !== null && $this->isActive($rec))
			? hsc(sprintf(KText::_('RECOMMENDATION_READ_ONLY_WHO', 'You can read this one. %s is working on it.'), $rec->assigned_to_name))
			: KText::_('RECOMMENDATION_READ_ONLY_NOBODY', 'You can read this one.');?></p>
	<?php } ?>

</div>

<p class="cbr-note cbr-note--danger" role="alert" data-cbr-detail-error hidden></p>
<p class="cbr-note cbr-note--success" role="status" data-cbr-detail-message hidden></p>

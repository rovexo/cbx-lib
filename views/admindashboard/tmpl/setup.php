<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The dashboard's Store setup card. It reads the setup assistant's own states ($this->setupProgress,
 * ConfigboxSetupAssistant::getProgress()) and groups them like the assistant's end screen: Needed for selling, Can
 * wait, and what is done behind "Show what is done". A checklist item (ConfigboxSetupChecks) is shown under the step
 * it belongs to (part setup_step, then setup_check); items of no open step come last. Amber while the store cannot
 * sell yet.
 *
 * Hooks: .cb-dash-setup[data-ready], .cb-dash-setup-group[data-group], .cb-dash-setup-step[data-step-key],
 * .cb-dash-setup-continue, .cb-dash-setup-done-toggle.
 *
 * @var $this ConfigboxViewAdmindashboard
 */
$progress = $this->setupProgress;
$ready = $progress['readyToSell'];
$requiredLeft = count($progress['requiredLeft']);
$canWait = count($progress['open']);
$setupOpenCount = count($this->setupChecks) - $this->setupChecksIgnored;

if ($ready) {
	$status = sprintf(KText::_('SETUP_CARD_READY', 'Ready to sell · %1$d of %2$d done · %3$d can wait'), $progress['done'], $progress['total'], $canWait);
}
elseif ($requiredLeft === 1) {
	$status = KText::_('SETUP_CARD_ONE_BEFORE', '1 thing before you can sell');
}
elseif ($requiredLeft > 1) {
	$status = sprintf(KText::_('SETUP_CARD_MANY_BEFORE', '%d things before you can sell'), $requiredLeft);
}
else {
	$status = KText::_('SETUP_CARD_NOT_STARTED', 'Not set up yet');
}
?>
<div class="cb-dash-card cb-dash-setup<?php echo $ready ? '' : ' cb-dash-setup--not-ready';?>" data-ready="<?php echo $ready ? '1' : '0';?>" data-form-token="<?php echo hsc(ConfigboxFormTokenHelper::getToken());?>" data-text-show-ignored="<?php echo hsc(sprintf(KText::_('SETUP_CHECKS_SHOW_IGNORED', 'Show ignored (%s)'), (int) $this->setupChecksIgnored));?>" data-text-hide-ignored="<?php echo hsc(KText::_('SETUP_CHECKS_HIDE_IGNORED', 'Hide ignored'));?>" data-text-failed="<?php echo hsc(KText::_('SETUP_CHECK_FAILED', 'That did not work. Please try again.'));?>">
	<div class="cb-dash-card-header cb-dash-setup-header">
		<?php echo ConfigboxSetupAssistant::getRingHtml($progress['done'], $progress['total'], $ready);?>
		<div class="cb-dash-setup-heading">
			<h2 class="cb-dash-card-title">
				<?php echo KText::_('SETUP_CHECKS_TITLE', 'Store setup');?>
			</h2>
			<p class="cb-dash-setup-status"><?php echo hsc($status);?></p>
		</div>
		<?php if ($this->setupMayAct) { ?>
			<p class="cb-dash-setup-assistant">
				<?php if ($ready) { ?>
					<a class="btn btn-sm btn-outline-primary cb-dash-setup-continue" href="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminsetupassistant', false));?>"><?php echo KText::_('SETUP_ASSISTANT_RUN', 'Open the setup assistant');?></a>
				<?php } else { ?>
					<a class="btn btn-sm btn-primary cb-dash-setup-continue" href="<?php echo hsc($this->urlSetupContinue);?>"><?php echo KText::_('SETUP_CARD_CONTINUE', 'Continue setup');?> <span class="fa fa-arrow-right" aria-hidden="true"></span></a>
				<?php } ?>
			</p>
		<?php } ?>
	</div>

	<?php if ($this->setupChecksIgnored) { ?>
		<button type="button" class="btn btn-link btn-sm cb-dash-card-more cb-dash-setup-toggle-ignored" aria-expanded="false"><?php echo hsc(sprintf(KText::_('SETUP_CHECKS_SHOW_IGNORED', 'Show ignored (%s)'), (int) $this->setupChecksIgnored));?></button>
	<?php } ?>

	<?php if ($setupOpenCount == 0 && !$requiredLeft && !$canWait) { ?>
		<div class="cb-dash-allclear cb-dash-setup-allclear"><span class="fa fa-check-circle" aria-hidden="true"></span> <?php echo KText::_('SETUP_CHECKS_ALL_DONE', 'Everything is set up.');?></div>
	<?php } ?>

	<?php foreach (array('needed' => $progress['requiredLeft'], 'wait' => $progress['open']) as $group => $stepKeys) {
		if (!$stepKeys) {
			continue;
		}
		?>
		<section class="cb-dash-setup-group" data-group="<?php echo hsc($group);?>">
			<h3 class="cb-dash-setup-group-title"><?php echo ($group === 'needed') ? KText::_('SETUP_NEEDED_TITLE', 'Needed for selling') : KText::_('SETUP_CAN_WAIT_TITLE', 'Can wait');?></h3>
			<ul class="cb-dash-setup-steps">
				<?php foreach ($stepKeys as $stepKey) {
					$this->setupStepKey = $stepKey;
					$this->renderView('setup_step');
				} ?>
			</ul>
		</section>
	<?php } ?>

	<?php if (!empty($this->setupChecksByStep[''])) { ?>
		<section class="cb-dash-setup-group" data-group="other">
			<h3 class="cb-dash-setup-group-title"><?php echo KText::_('SETUP_CARD_OTHER', 'Also worth a look');?></h3>
			<ul class="cb-dash-issue-list cb-dash-setup-list">
				<?php foreach ($this->setupChecksByStep[''] as $check) {
					$this->setupCheck = $check;
					$this->renderView('setup_check');
				} ?>
			</ul>
		</section>
	<?php } ?>

	<?php if ($this->setupDoneSteps) { ?>
		<button type="button" class="cb-disclosure btn btn-link btn-sm cb-dash-setup-done-toggle" aria-expanded="false" aria-controls="cb-dash-setup-done">
			<?php echo hsc(sprintf(KText::_('SETUP_CARD_SHOW_DONE', 'Show what is done (%d)'), count($this->setupDoneSteps)));?>
		</button>
		<ul class="cb-dash-setup-steps cb-dash-setup-done" id="cb-dash-setup-done" hidden>
			<?php foreach ($this->setupDoneSteps as $stepKey) {
				$this->setupStepKey = $stepKey;
				$this->renderView('setup_step');
			} ?>
		</ul>
	<?php } ?>
</div>

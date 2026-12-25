<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One step of the setup assistant on the dashboard's Store setup card ($this->setupStepKey): its state as the
 * assistant says it, a link into the step, and the checklist items that belong to it (part setup_check).
 *
 * @var $this ConfigboxViewAdmindashboard
 */
$stepKey = $this->setupStepKey;
if (!isset($this->setupAssistantSteps[$stepKey], $this->setupProgress['states'][$stepKey])) {
	return;
}
$step = $this->setupAssistantSteps[$stepKey];
$state = $this->setupProgress['states'][$stepKey];
$phases = ConfigboxSetupAssistant::getPhases();
$checks = isset($this->setupChecksByStep[$stepKey]) ? $this->setupChecksByStep[$stepKey] : array();
// A reminder that only repeats the step's own name (a check named like the step) says nothing the row does not
$checks = array_filter($checks, function ($check) use ($step) {
	return mb_strtolower(trim(strip_tags((string) $check->title))) !== mb_strtolower(trim((string) $step['title']));
});
?>
<li class="cb-dash-setup-step" data-step-key="<?php echo hsc($stepKey);?>" data-step-state="<?php echo hsc($state['state']);?>" data-badge="<?php echo hsc($state['badgeType']);?>">
	<a class="cb-dash-setup-step-link" href="<?php echo hsc(ConfigboxViewAdminsetupassistant::getStepUrl($stepKey));?>">
		<span class="cb-dash-setup-step-mark cb-dash-setup-step-mark--<?php echo hsc($state['badgeType']);?>" aria-hidden="true"><?php if ($state['state'] === ConfigboxSetupAssistant::STEP_DONE) { ?><span class="fa fa-check"></span><?php } ?></span>
		<span class="cb-dash-setup-step-text">
			<span class="cb-dash-setup-step-title"><?php echo hsc($step['title']);?></span>
			<span class="cb-dash-setup-step-state">· <?php echo hsc($state['isNew'] ? KText::_('SETUP_STATE_NEW', 'New') : $state['badge']);?><?php if (isset($phases[$step['phase']])) { ?> · <?php echo hsc($phases[$step['phase']]['title']);?><?php } ?></span>
		</span>
		<span class="fa fa-chevron-right cb-dash-setup-step-chevron" aria-hidden="true"></span>
	</a>
	<?php if ($checks) { ?>
		<ul class="cb-dash-issue-list cb-dash-setup-list">
			<?php foreach ($checks as $check) {
				$this->setupCheck = $check;
				$this->renderView('setup_check');
			} ?>
		</ul>
	<?php } ?>
</li>

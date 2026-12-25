<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One item of the Store setup checklist (ConfigboxSetupChecks), drawn under the assistant step it belongs to: what is
 * wrong, why it matters, its fix, "Finish in the assistant", Ignore. $this->setupCheck is the item.
 *
 * Hooks: li.cb-dash-setup-item[data-setup-check][data-setup-level], .cb-dash-setup-fix[data-task], .cb-dash-setup-ignore.
 *
 * @var $this ConfigboxViewAdmindashboard
 */
$check = $this->setupCheck;
$isImportant = ($check->level === ConfigboxSetupChecks::LEVEL_IMPORTANT);
$mayFix = ($check->fixTask === 'createPlatformGroups') ? $this->setupMayCreateGroups : $this->setupMayAct;
?>
<li class="cb-dash-issue cb-dash-toggle cb-dash-setup-item <?php echo $isImportant ? 'cb-dash-issue--warning' : 'cb-dash-issue--tip';?><?php echo $check->ignored ? ' cb-dash-setup-ignored' : '';?>" data-setup-check="<?php echo hsc($check->key);?>" data-setup-level="<?php echo hsc($check->level);?>">
	<?php $detailId = 'cb-dash-detail-'.spl_object_id($check); ?>
	<h3 class="cb-dash-issue-title cb-dash-toggle-handle">
		<span class="fa <?php echo $isImportant ? 'fa-exclamation-triangle' : 'fa-lightbulb';?>" aria-hidden="true"></span>
		<button type="button" class="cb-heading-toggle cb-dash-toggle-button cb-dash-setup-title" aria-expanded="false" aria-controls="<?php echo $detailId;?>"><?php echo hsc($check->title);?></button>
		<span class="badge <?php echo $isImportant ? 'text-bg-warning' : 'text-bg-info';?> cb-dash-setup-level"><?php echo $isImportant ? KText::_('SETUP_CHECK_LEVEL_IMPORTANT', 'Important') : KText::_('SETUP_CHECK_LEVEL_RECOMMENDED', 'Recommended');?></span>
		<?php if ($check->ignored) { ?><span class="badge text-bg-secondary cb-dash-setup-ignored-badge"><?php echo KText::_('SETUP_CHECK_IGNORED', 'Ignored');?></span><?php } ?>
		<?php if (!empty($check->skippedInAssistant)) { ?><span class="badge text-bg-secondary cb-dash-setup-skipped-badge"><?php echo KText::_('SETUP_CHECK_SKIPPED_IN_ASSISTANT', 'Skipped in the setup assistant');?></span><?php } ?>
	</h3>
	<div class="cb-dash-issue-details cb-dash-toggle-content" id="<?php echo $detailId;?>">
		<h4><?php echo KText::_('SETUP_CHECK_WHAT', 'What is wrong');?></h4>
		<div class="cb-dash-issue-problem"><?php echo hsc($check->problem);?></div>
		<?php if (!empty($check->problemItems)) { ?>
			<ul class="cb-dash-issue-items">
				<?php foreach ($check->problemItems as $itemKey => $problemItem) { ?>
					<li data-issue-item="<?php echo hsc($itemKey);?>"><strong><?php echo hsc($problemItem['label']);?></strong> - <?php echo hsc($problemItem['text']);?></li>
				<?php } ?>
			</ul>
		<?php } ?>
		<h4><?php echo KText::_('SETUP_CHECK_WHY', 'Why it matters');?></h4>
		<div class="cb-dash-setup-why"><?php echo hsc($check->why);?></div>
		<div class="cb-dash-setup-actions">
			<?php if ($check->fixTask !== '' && $mayFix) { ?>
				<button type="button" class="btn btn-sm btn-primary cb-dash-setup-fix" data-task="<?php echo hsc($check->fixTask);?>">
					<span class="cb-dash-setup-idle"><?php echo hsc($check->fixLabel);?></span>
					<span class="cb-dash-setup-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('SETUP_CHECK_WORKING', 'Working...');?></span>
				</button>
			<?php } elseif ($check->fixTask !== '' || ($check->fixLink === '' && $check->fixLabel !== '')) { ?>
				<p class="cb-dash-setup-nofix"><?php echo ($check->fixTask === 'createPlatformGroups') ? KText::_('SETUP_CHECK_GROUPS_SUPER_USER', 'Only a Super User can create user groups.') : KText::_('SETUP_CHECK_NOT_PERMITTED', 'Only somebody who may change the settings can do this.');?></p>
			<?php } ?>
			<?php if ($check->fixLink !== '') { ?>
				<a class="btn btn-sm btn-primary cb-dash-setup-link" href="<?php echo hsc($check->fixLink);?>"><?php echo hsc($check->fixLabel);?></a>
			<?php } ?>
			<?php if ($this->setupMayAct && !empty($check->step) && isset($this->setupAssistantSteps[ConfigboxSetupAssistant::resolveKey($check->step)])) { ?>
				<a class="btn btn-sm btn-primary cb-dash-setup-assistant-step" href="<?php echo hsc(ConfigboxViewAdminsetupassistant::getStepUrl($check->step));?>"><?php echo KText::_('SETUP_CHECK_FINISH_IN_ASSISTANT', 'Finish in the assistant');?></a>
			<?php } ?>
			<?php if ($this->setupMayAct) { ?>
				<button type="button" class="btn btn-sm btn-outline-secondary cb-dash-setup-ignore" data-ignored="<?php echo $check->ignored ? '0' : '1';?>"><?php echo $check->ignored ? KText::_('SETUP_CHECK_UNIGNORE', 'Show it again') : KText::_('SETUP_CHECK_IGNORE', 'Ignore');?></button>
			<?php } ?>
		</div>
		<div class="cb-dash-setup-error text-danger" role="alert"></div>
	</div>
</li>

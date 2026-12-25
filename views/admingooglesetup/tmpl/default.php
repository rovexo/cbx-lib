<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewAdmingooglesetup
 */
?>
<div <?php echo $this->getViewAttributes();?>>

	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo hsc($this->getPageTitle());?></h1>
		<div class="cb-task-buttons">
			<a class="btn btn-outline-secondary" href="<?php echo hsc($this->urlSettings);?>"><?php echo hsc(KText::_('TRACKING_BUTTON_SETTINGS', 'Settings'));?></a>
		</div>
	</div>

	<?php echo ConfigboxViewAdmintrackingtabs::render('admingooglesetup');?>

	<div class="cb-google-setup" data-texts="<?php echo hsc(json_encode($this->getScriptTexts()));?>" data-connected="<?php echo $this->isConnected ? '1' : '0';?>" data-has-targets="<?php echo $this->hasTargets ? '1' : '0';?>" data-finished="<?php echo $this->isFinished ? '1' : '0';?>" data-changing="<?php echo $this->isChanging ? '1' : '0';?>" data-just-published="<?php echo ($this->result === 'published') ? '1' : '0';?>">

		<?php if (!$this->isFinished && !$this->hasEnded) { ?><p class="cb-google-setup-intro"><?php echo hsc(KText::_('GOOGLE_SETUP_INTRO', 'Google only reports on customer groups and sales partners once these fields are registered there. Connect your account and your store creates them, or follow the instructions and do it by hand.'));?></p><?php } ?>

		<?php if ($this->resultText !== '') { ?>
			<div class="alert alert-<?php echo hsc($this->resultColor);?> cb-google-setup-result" role="status"><?php echo hsc($this->resultText);?></div>
		<?php } ?>
		<div class="alert alert-danger cb-google-setup-error" role="alert" hidden="hidden"></div>

		<?php if ($this->isFinished || $this->hasEnded) {
			$this->renderView($this->isFinished ? 'finished' : 'ended');
		} else { ?>
		<div class="btn-group mb-4" role="group" aria-label="<?php echo hsc(KText::_('GOOGLE_SETUP_WAY', 'How to set it up'));?>">
			<button type="button" class="btn btn-primary" data-google-way="auto" aria-pressed="true"><?php echo hsc(KText::_('GOOGLE_SETUP_WAY_AUTO', 'Let the store do it'));?></button>
			<button type="button" class="btn btn-outline-primary" data-google-way="manual" aria-pressed="false"><?php echo hsc(KText::_('GOOGLE_SETUP_WAY_MANUAL', 'Do it by hand'));?></button>
		</div>

		<ol class="cb-google-steps" data-google-panel="auto">
			<li class="cb-google-step<?php echo $this->isConnected ? ' is-done' : ' is-current';?>" data-google-step="connect"><?php $this->renderView('connect');?></li>
			<li class="cb-google-step<?php echo $this->hasTargets ? ' is-done' : ($this->isConnected ? ' is-current' : '');?>" data-google-step="targets"><?php $this->renderView('targets');?></li>
			<li class="cb-google-step<?php echo $this->hasTargets ? ' is-current' : '';?>" data-google-step="entries"><?php $this->renderView('entries');?></li>
			<li class="cb-google-step" data-google-step="publish"><?php $this->renderView('publish');?></li>
		</ol>

		<div data-google-panel="manual" hidden="hidden"><?php $this->renderView('manual');?></div>
		<?php } ?>

	</div>

</div>

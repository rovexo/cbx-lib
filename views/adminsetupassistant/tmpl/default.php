<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The setup assistant. Every region is a part of its own, so a store's customization folder can replace one
 * (templates/adminsetupassistant/<part>.php) without copying the rest:
 *
 *   welcome         first visit, or an upgrade that brought new steps ($this->mode first | upgrade)
 *   overview        all phases and steps, with the next open one ($this->mode overview)
 *   shell           a step: header, phase_strip, step_list and the step card (step_header, step_more, step_readonly,
 *                   step_validation, step_missing, step_body, step_footer), and the dialog dialog_leave
 *
 * The page is swapped by XHR when a step is saved or another one is opened (configbox/setupAssistant), so every part
 * must work after an injection too. data-step and data-step-type are the hooks of the step's script and the tests.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
?>
<div <?php echo $this->getViewAttributes();?> data-mode="<?php echo hsc($this->mode);?>" data-step="<?php echo hsc($this->mode === 'step' ? $this->currentKey : '');?>" data-step-type="<?php echo hsc($this->mode === 'step' ? $this->step['type'] : $this->mode);?>" data-form-token="<?php echo hsc($this->formToken);?>" data-text-failed="<?php echo hsc(KText::_('SETUP_CHECK_FAILED', 'That did not work. Please try again.'));?>" data-text-copied="<?php echo hsc(KText::_('SETUP_ASSISTANT_COPIED', 'Copied'));?>" data-text-saved-open="<?php echo hsc(KText::_('SETUP_ASSISTANT_SAVED_STILL_OPEN', 'Saved. This is still missing:'));?>" data-text-new-tab="<?php echo hsc(KText::_('SETUP_ASSISTANT_NEW_TAB', '(opens in a new tab)'));?>" data-texts="<?php echo hsc(json_encode($this->jsTexts));?>" data-inline-items="<?php echo hsc(json_encode($this->inlineItems));?>" data-has-assistant="<?php echo $this->hasAssistantTab ? '1' : '0';?>">

	<?php if ($this->mode === 'first' || $this->mode === 'upgrade') { ?>
		<?php $this->renderView('welcome'); ?>
	<?php } elseif ($this->mode === 'overview') { ?>
		<?php $this->renderView('overview'); ?>
	<?php } else { ?>
		<?php $this->renderView('shell'); ?>
	<?php } ?>

</div>

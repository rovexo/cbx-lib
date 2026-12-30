<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The back-office assistant's panel: the launcher, the window, and its parts (see ConfigboxViewAdminassistant for the
 * list). All behaviour is in assets/javascript/adminassistant.js; everything the panel says is rendered here or in the
 * parts - the component translates in PHP, never in JavaScript - as data attributes or <template>s the script fills.
 *
 * Overriding: the whole panel with templates/adminassistant/default.php in the customization folder, or one part
 * (templates/adminassistant/<part>.php). Keep the hooks: .cb-assistant, .cb-assistant-toggle, .cb-assistant-window,
 * .cb-assistant-transcript, .cb-assistant-input, .cb-assistant-send, .cb-assistant-message-assistant.
 *
 * "Not set up" (no usable model) is .cb-assistant-unconnected with data-connected="0" on .cb-assistant; the transcript
 * then holds the part choose (an administrator who may connect an own Claude app: two ways, the provider form folded in)
 * or connect (the provider form). Check for the state there, not for one part's classes.
 *
 * Events (bubbling, on .cb-assistant), see docs/customization/com_configbox_back_office_screens.md:
 *   cbx:assistant-open / cbx:assistant-close, cbx:assistant-send {text, context}, cbx:assistant-turn-done {turnId},
 *   cbx:assistant-proposal {field, action: accept|undo}, cbx:assistant-draft-inserted {text, language}
 *
 * @var ConfigboxViewAdminassistant $this
 */
?>
<div class="cb-assistant<?php echo $this->isInBuilder ? ' cb-assistant-in-builder' : '';?><?php echo $this->isConnected ? '' : ' cb-assistant-unconnected';?><?php echo $this->ownApps ? ' cb-assistant-has-app' : '';?>"
	data-screen="<?php echo hsc($this->screen);?>" data-follow-along="<?php echo $this->followAlong ? '1' : '0';?>"
	data-connected="<?php echo $this->isConnected ? '1' : '0';?>"
	<?php // How this platform writes back-office addresses (ConfigboxBackOfficeMap::getAddressForm()); the panel reads links with it ?>
	<?php if ($this->backOfficeAddress) { ?>data-cb-backoffice-address="<?php echo hsc(json_encode($this->backOfficeAddress));?>"<?php } ?>
	<?php // In the builder: the administrator's back-office scheme (light, dark, auto), never the shop's ?>
	<?php if ($this->isInBuilder) { ?>data-cb-scheme="<?php echo hsc($this->builderScheme);?>"<?php } ?>
	data-label-thinking="<?php echo hsc(KText::_('Working…'));?>"
	data-label-error="<?php echo hsc(KText::_('That did not work'));?>"
	data-label-stopped="<?php echo hsc(KText::_('Paused after a long run'));?>"
	data-label-created="<?php echo hsc(KText::_('Created'));?>"
	data-label-updated="<?php echo hsc(KText::_('Updated'));?>"
	data-label-deleted="<?php echo hsc(KText::_('Deleted'));?>"
	data-label-opened="<?php echo hsc(KText::_('Opened'));?>"
	data-label-checked="<?php echo hsc(KText::_('Checked'));?>"
	data-label-pill="<?php echo hsc(KText::_('ASSISTANT_PILL', '%1$s steps · %2$s'));?>"
	data-label-pill-one="<?php echo hsc(KText::_('ASSISTANT_PILL_ONE', '%1$s step · %2$s'));?>"
	data-label-show="<?php echo hsc(KText::_('Show me'));?>"
	data-label-show-short="<?php echo hsc(KText::_('ASSISTANT_SHOW', 'Show'));?>"
	data-label-more="<?php echo hsc(KText::_('ASSISTANT_MORE_STEPS', '+ %s more'));?>"
	data-label-restore="<?php echo hsc(KText::_('Restore this'));?>"
	data-label-delete="<?php echo hsc(KText::_('Delete'));?>"
	data-label-confirm-delete="<?php echo hsc(KText::_('Delete for good?'));?>"
	data-label-cancel="<?php echo hsc(KText::_('Keep'));?>"
	data-label-running="<?php echo hsc(KText::_('working'));?>"
	data-label-turn="<?php echo hsc(KText::_('message'));?>"
	data-label-turns="<?php echo hsc(KText::_('messages'));?>"
	data-label-today="<?php echo hsc(KText::_('ASSISTANT_TODAY', 'Today'));?>"
	data-label-no-conversations="<?php echo hsc(KText::_('Nothing yet. What you build with the assistant shows up here.'));?>"
	data-label-retention="<?php echo hsc(KText::_('Conversations are kept for %s days after their last message.'));?>"
	data-label-no-matches="<?php echo hsc(KText::_('No conversation of yours mentions that.'));?>"
	data-label-remove-image="<?php echo hsc(KText::_('Remove this image'));?>"
	data-label-too-many-images="<?php echo hsc(KText::_('A message can carry up to %s images.'));?>"
	data-label-sees="<?php echo hsc(KText::_('ASSISTANT_SEES', 'Sees: %s'));?>"
	data-label-this-screen="<?php echo hsc(KText::_('ASSISTANT_THIS_SCREEN', 'This screen: %s'));?>"
	data-label-conversations="<?php echo hsc(KText::_('Your conversations'));?>"
	data-label-continue-prompt="<?php echo hsc(KText::_('ASSISTANT_CONTINUE_PROMPT', 'Carry on where you stopped.'));?>"
	data-label-draft-other="<?php echo hsc(KText::_('ASSISTANT_DRAFT_OTHER_PROMPT', 'Draft the %1$s in %2$s too.'));?>"
	data-label-undone="<?php echo hsc(KText::_('ASSISTANT_UNDONE', 'Undone: %s changes.'));?>"
	data-label-not-undone="<?php echo hsc(KText::_('ASSISTANT_NOT_UNDONE', 'Not undone: %s'));?>"
	data-label-copied="<?php echo hsc(KText::_('ASSISTANT_COPIED', 'Copied'));?>"
	data-label-proposals-waiting="<?php echo hsc(KText::_('ASSISTANT_PROPOSALS_WAITING', '%s proposals waiting'));?>"
	data-label-changes-unsaved="<?php echo hsc(KText::_('ASSISTANT_CHANGES_UNSAVED', '%s changes not saved'));?>"
	data-label-accept-all="<?php echo hsc(KText::_('ASSISTANT_ACCEPT_ALL', 'Accept all %s'));?>"
	data-label-gaps-left="<?php echo hsc(KText::_('ASSISTANT_GAPS_LEFT', '%s gaps left'));?>"
	data-label-empty="<?php echo hsc(KText::_('ASSISTANT_EMPTY', 'empty'));?>"
	data-label-leave-out="<?php echo hsc(KText::_('ASSISTANT_LEAVE_OUT', 'Leave this screen out of the next message'));?>"
	data-languages="<?php echo hsc(json_encode($this->languages));?>"
	data-locale="<?php echo hsc(KText::getLanguageTag());?>"
	data-legal-step-url="<?php echo hsc($this->legalStepUrl);?>"
	data-max-images="<?php echo (int) ConfigboxAdminAssistantHelper::MAX_IMAGES_PER_MESSAGE;?>">

	<?php $this->renderView('launcher'); ?>

	<?php // A dialog, explicitly not a modal one: the assistant's whole job is to change the screen
	      // behind it, so the admin must stay free to work there. Nothing traps focus. ?>
	<?php // hidden until its stylesheet applies (adminassistant.js removes it): unstyled, the window would sit in the page ?>
	<aside class="cb-assistant-window" id="cb-assistant-window" role="dialog" aria-modal="false" hidden
		aria-label="<?php echo hsc(KText::_('ASSISTANT_NAME', 'Assistant'));?>">

		<?php // In the builder on a tablet or phone the panel is a sheet: the grip folds it down to one live line and up again ?>
		<?php if ($this->isInBuilder) { ?>
		<button type="button" class="cb-assistant-grip" aria-expanded="true" aria-controls="cb-assistant-window"
			data-label-fold="<?php echo hsc(KText::_('ASSISTANT_FOLD_DOWN', 'Fold the assistant down'));?>"
			data-label-unfold="<?php echo hsc(KText::_('ASSISTANT_PULL_UP', 'Pull the assistant up'));?>"
			aria-label="<?php echo hsc(KText::_('ASSISTANT_FOLD_DOWN', 'Fold the assistant down'));?>"><span class="cb-assistant-grip-bar"></span></button>
		<?php } ?>

		<?php $this->renderView('header'); ?>

		<div class="cb-assistant-body">

			<?php if ($this->mayConnectApp) { $this->renderView('ownapp'); } ?>

			<div class="cb-assistant-transcript" role="log" aria-live="polite" aria-relevant="additions">
				<?php $this->renderView($this->isConnected ? 'intro' : ($this->mayConnectApp ? 'choose' : 'connect')); ?>
			</div>

			<?php // Back to the end of the conversation, when the admin has scrolled up to read ?>
			<button type="button" class="cb-assistant-latest" hidden>
				<?php echo ConfigboxViewAdminassistant::getIcon('down');?>
				<span><?php echo hsc(KText::_('ASSISTANT_LATEST', 'Latest'));?></span>
			</button>

			<?php $this->renderView('history'); ?>

		</div>

		<?php if ($this->isConnected) { $this->renderView('composer'); } ?>

	</aside>

	<?php // The running turn's last line: whether the screen moves along, and Stop. ONE element, which the script moves
	      // into the turn that runs and back here when it ends. ?>
	<div class="cb-assistant-status-home" hidden>
		<div class="cb-assistant-status" hidden>
			<span class="cb-assistant-follow-text" data-label-on="<?php echo hsc(KText::_('ASSISTANT_FOLLOWING', 'Your screen moves along'));?>" data-label-off="<?php echo hsc(KText::_('ASSISTANT_NOT_FOLLOWING', 'Your screen stays where it is'));?>"><?php echo $this->followAlong ? hsc(KText::_('ASSISTANT_FOLLOWING', 'Your screen moves along')) : hsc(KText::_('ASSISTANT_NOT_FOLLOWING', 'Your screen stays where it is'));?></span>
			<?php if (!$this->isInBuilder) { ?>
			<button type="button" class="cb-assistant-link cb-assistant-follow<?php echo $this->followAlong ? ' cb-assistant-follow-on' : '';?>" aria-pressed="<?php echo $this->followAlong ? 'true' : 'false';?>"
				data-label-on="<?php echo hsc(KText::_('ASSISTANT_STOP_FOLLOWING', 'Stop following'));?>"
				data-label-off="<?php echo hsc(KText::_('ASSISTANT_FOLLOW', 'Follow along'));?>"><?php echo $this->followAlong ? hsc(KText::_('ASSISTANT_STOP_FOLLOWING', 'Stop following')) : hsc(KText::_('ASSISTANT_FOLLOW', 'Follow along'));?></button>
			<?php } ?>
			<button type="button" class="cb-assistant-btn cb-assistant-btn-outline cb-assistant-btn-sm cb-assistant-stop"
				data-label-stop="<?php echo hsc(KText::_('Stop'));?>"
				data-label-stopping="<?php echo hsc(KText::_('Stopping…'));?>"><?php echo ConfigboxViewAdminassistant::getIcon('stop');?><span><?php echo hsc(KText::_('Stop'));?></span></button>
		</div>
	</div>

	<?php if ($this->mayConnectApp) { $this->renderView('connectapp'); } ?>
	<?php $this->renderView('cards'); ?>
	<?php $this->renderView('icons'); ?>

</div>

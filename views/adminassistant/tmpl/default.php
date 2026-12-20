<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The authoring assistant panel. All behaviour lives in assets/javascript/adminassistant.js; this is
 * the shell, plus every string it needs - the component translates in PHP, never in JavaScript, so
 * anything the panel says at runtime is rendered here as a data attribute or a hidden template.
 *
 * Overriding it: `data/customization/templates/adminassistant/default.php`.
 *
 * @var ConfigboxViewAdminassistant $this
 */
?>
<div class="cb-assistant" data-screen="<?php echo hsc($this->screen);?>" data-follow-along="<?php echo $this->followAlong ? '1' : '0';?>"
	data-label-thinking="<?php echo hsc(KText::_('Working…'));?>"
	data-label-error="<?php echo hsc(KText::_('That did not work'));?>"
	data-label-stopped="<?php echo hsc(KText::_('Paused after a long run'));?>"
	data-label-created="<?php echo hsc(KText::_('Created'));?>"
	data-label-updated="<?php echo hsc(KText::_('Updated'));?>"
	data-label-deleted="<?php echo hsc(KText::_('Deleted'));?>"
	data-label-opened="<?php echo hsc(KText::_('Opened'));?>"
	data-label-checked="<?php echo hsc(KText::_('Checked'));?>"
	data-label-steps="<?php echo hsc(KText::_('steps'));?>"
	data-label-show="<?php echo hsc(KText::_('Show me'));?>"
	data-label-restore="<?php echo hsc(KText::_('Restore this'));?>"
	data-label-delete="<?php echo hsc(KText::_('Delete'));?>"
	data-label-confirm-delete="<?php echo hsc(KText::_('Delete for good?'));?>"
	data-label-cancel="<?php echo hsc(KText::_('Keep'));?>"
	data-label-running="<?php echo hsc(KText::_('working'));?>"
	data-label-turn="<?php echo hsc(KText::_('message'));?>"
	data-label-turns="<?php echo hsc(KText::_('messages'));?>"
	data-label-no-conversations="<?php echo hsc(KText::_('Nothing yet. What you build with the assistant shows up here.'));?>"
	data-label-retention="<?php echo hsc(KText::_('Conversations are kept for %s days after their last message.'));?>"
	data-label-no-matches="<?php echo hsc(KText::_('No conversation of yours mentions that.'));?>"
	data-label-remove-image="<?php echo hsc(KText::_('Remove this image'));?>"
	data-label-too-many-images="<?php echo hsc(KText::_('A message can carry up to %s images.'));?>"
	data-max-images="<?php echo (int) ConfigboxAdminAssistantHelper::MAX_IMAGES_PER_MESSAGE;?>">

	<?php // Disabled until adminassistant.js binds its handlers - a click before that silently does
	      // nothing, which reads as a broken button to a fast human and to a test runner alike. The
	      // same guard the storefront panel's toggle carries, for the same reason. ?>
	<button type="button" class="cb-assistant-toggle" disabled
		aria-expanded="false" aria-controls="cb-assistant-window"
		title="<?php echo hsc(KText::_('Build and edit your catalog by describing it'));?>">
		<span class="cb-assistant-toggle-icon fa fa-magic" aria-hidden="true"></span>
		<span class="cb-assistant-toggle-label"><?php echo hsc(KText::_('Assistant'));?></span>
	</button>

	<?php // A dialog, explicitly not a modal one: the assistant's whole job is to change the screen
	      // behind it, so the admin must stay free to work there. Nothing traps focus. ?>
	<aside class="cb-assistant-window" id="cb-assistant-window" role="dialog" aria-modal="false"
		aria-label="<?php echo hsc(KText::_('Authoring assistant'));?>">

		<header class="cb-assistant-header">

			<span class="cb-assistant-heading">
				<span class="cb-assistant-heading-icon fa fa-magic" aria-hidden="true"></span>
				<span class="cb-assistant-heading-text"><?php echo hsc(KText::_('Authoring assistant'));?></span>
			</span>

			<div class="cb-assistant-header-actions">

				<?php // Both of these toggle, so each carries both labels and the JS swaps them - this
				      // component cannot translate a string in JavaScript. ?>
				<button type="button" class="cb-assistant-follow" aria-pressed="<?php echo $this->followAlong ? 'true' : 'false';?>"
					data-label-on="<?php echo hsc(KText::_('Following along — your screen moves with the assistant'));?>"
					data-label-off="<?php echo hsc(KText::_('Not following — the assistant works without moving your screen'));?>">
					<span class="fa fa-location-arrow" aria-hidden="true"></span>
					<span class="cb-assistant-follow-text"><?php echo hsc(KText::_('Follow along'));?></span>
				</button>

				<?php // The way back to a conversation whose browser state is gone - a logout, another
				      // machine, a tab closed last week. The journal has held every word of it the
				      // whole time; this is what reaches it. ?>
				<button type="button" class="cb-assistant-history" aria-expanded="false"
					title="<?php echo hsc(KText::_('Your conversations'));?>"
					aria-label="<?php echo hsc(KText::_('Your conversations'));?>">
					<span class="fa fa-history" aria-hidden="true"></span>
				</button>

				<button type="button" class="cb-assistant-restart" title="<?php echo hsc(KText::_('Start a new conversation'));?>"
					aria-label="<?php echo hsc(KText::_('Start a new conversation'));?>">
					<span class="fa fa-refresh" aria-hidden="true"></span>
				</button>

				<button type="button" class="cb-assistant-close" title="<?php echo hsc(KText::_('Close'));?>"
					aria-label="<?php echo hsc(KText::_('Close'));?>">
					<span class="fa fa-times" aria-hidden="true"></span>
				</button>

			</div>

		</header>

		<div class="cb-assistant-transcript" role="log" aria-live="polite" aria-relevant="additions">

			<?php // The empty state. It has to answer "what do I type?" - an empty chat box in a back
			      // office is a blank sheet, and the honest answer to what this thing does is three
			      // examples of it doing something. ?>
			<div class="cb-assistant-intro">

				<p class="cb-assistant-intro-lead"><?php echo hsc(KText::_('Describe what you want and I will build it — pages, questions, answers, rules and prices.'));?></p>

				<p class="cb-assistant-intro-note"><?php echo KText::sprintf('I can change %s. I work in your live store, so I show you each step and take a backup before I change anything that already exists.', '<strong>'.hsc($this->reachLabel).'</strong>');?></p>

				<div class="cb-assistant-suggestions">
					<button type="button" class="cb-assistant-suggestion"><?php echo hsc(KText::_('Build a product for a made-to-measure oak desk: size, wood finish and a cable outlet option.'));?></button>
					<button type="button" class="cb-assistant-suggestion"><?php echo hsc(KText::_('Add a question that only appears when the customer picks steel.'));?></button>
					<button type="button" class="cb-assistant-suggestion"><?php echo hsc(KText::_('Check my newest product actually works and tell me what is wrong with it.'));?></button>
				</div>

			</div>

		</div>

		<?php // The conversations list, over the transcript rather than beside it: the panel is 460px
		      // wide and this is a thing you come to, use once and leave. Empty until it is opened -
		      // the rows are built by adminassistant.js from what the endpoint answers. ?>
		<section class="cb-assistant-history-panel" hidden aria-label="<?php echo hsc(KText::_('Your conversations'));?>">

			<header class="cb-assistant-history-head">

				<button type="button" class="cb-assistant-history-back">
					<span class="fa fa-arrow-left" aria-hidden="true"></span>
					<span><?php echo hsc(KText::_('Back to the conversation'));?></span>
				</button>

				<?php // Over everything said in a conversation, both sides - the words an admin remembers
				      // are as often in the fourth message as in the first. ?>
				<div class="cb-assistant-history-search">
					<span class="fa fa-search" aria-hidden="true"></span>
					<input type="search" class="cb-assistant-history-query" autocomplete="off"
						placeholder="<?php echo hsc(KText::_('Search your conversations'));?>"
						aria-label="<?php echo hsc(KText::_('Search your conversations'));?>">
				</div>

			</header>

			<ul class="cb-assistant-history-list"></ul>

			<p class="cb-assistant-history-note" hidden></p>

		</section>

		<?php // The live step counter, shown only while a turn runs. It sits outside the transcript
		      // so a long build does not push the composer off the bottom of the panel. ?>
		<div class="cb-assistant-status" hidden>
			<span class="cb-assistant-spinner" aria-hidden="true"></span>
			<span class="cb-assistant-status-text"><?php echo hsc(KText::_('Working…'));?></span>
			<?php // Shown only while there is somewhere to jump TO - see updateJumpVisibility(). ?>
			<button type="button" class="cb-assistant-status-jump" hidden><?php echo hsc(KText::_('Show steps'));?></button>

			<?php // A build runs for minutes, and until now the only way out of one was closing the
			      // tab - which does not stop it, because the endpoint deliberately survives that. ?>
			<button type="button" class="cb-assistant-stop"
				data-label-stop="<?php echo hsc(KText::_('Stop'));?>"
				data-label-stopping="<?php echo hsc(KText::_('Stopping…'));?>"><?php echo hsc(KText::_('Stop'));?></button>
		</div>

		<?php // The box and the button are ONE field, not two controls in a row. Separately they
		      // never lined up: the textarea grows to fit what is typed (fitComposer) and a
		      // fixed-height button beside it can be bottom-aligned or centred, and looks wrong
		      // either way as the box grows. Inside, the button has a corner to sit in. ?>
		<form class="cb-assistant-composer" method="post">

			<label class="visually-hidden" for="cb-assistant-input"><?php echo hsc(KText::_('Message to the assistant'));?></label>

			<?php // Images waiting to go with the next message. They are uploaded the moment they are
			      // added, so a file the assistant cannot use is refused while the admin is still
			      // looking at it - not minutes later inside a turn. ?>
			<ul class="cb-assistant-attachments" hidden aria-label="<?php echo hsc(KText::_('Images for your next message'));?>"></ul>

			<div class="cb-assistant-composer-box">

				<button type="button" class="cb-assistant-attach"
					title="<?php echo hsc(KText::_('Add an image - or paste one, or drop it on the panel'));?>"
					aria-label="<?php echo hsc(KText::_('Add an image'));?>">
					<span class="fa fa-paperclip" aria-hidden="true"></span>
				</button>

				<?php // The formats getimagesize() can read. Whether a particular FIELD takes one is
				      // checked when the assistant puts it there, by that field's own list. ?>
				<input type="file" class="cb-assistant-file" hidden multiple
					accept="image/jpeg,image/png,image/gif,image/webp,image/bmp,image/tiff">

				<textarea id="cb-assistant-input" class="cb-assistant-input" rows="2"
					placeholder="<?php echo hsc(KText::_('Describe a product, a rule, a price…'));?>"></textarea>

				<button type="submit" class="cb-assistant-send" title="<?php echo hsc(KText::_('Send'));?>"
					aria-label="<?php echo hsc(KText::_('Send'));?>">
					<span class="fa fa-paper-plane" aria-hidden="true"></span>
				</button>

			</div>

		</form>

	</aside>

</div>

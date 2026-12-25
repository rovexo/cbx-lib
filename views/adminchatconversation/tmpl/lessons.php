<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversation $this */

/*
 * What the conversation taught us, on its own so that it can be put back alone: reading it once more is an AJAX call,
 * and what comes back is THIS TEMPLATE. So one place knows what a conversation looks like that was learned from.
 */

$conversation = $this->conversation;
$isRead = (bool) $conversation->lessons_learned;
$isStale = ($isRead && $conversation->lessons_learned_at < $conversation->updated_at);
$failure = ConfigboxChatReviewAttemptsHelper::getState((int) $conversation->id);
$label = $failure ? KText::_('CHAT_REVIEW_TRY_AGAIN', 'Try again') : ($isStale ? KText::_('CHAT_LESSONS_READ_AGAIN', 'Read it again') : KText::_('CHAT_LESSONS_READ_NOW', 'Read it now'));
?>
<section class="cbc-learned cadv-lessons-panel" data-cadv-lessons>

	<h2 class="cbc-learned-title"><?php echo KText::_('CHAT_LESSONS_TITLE', 'What it taught us');?></h2>

	<?php if ($failure) { ?>
		<p class="cbc-flag cbc-flag--danger" data-cadv-review-failed="<?php echo $failure['givenUp'] ? 'given-up' : 'waiting';?>">
			<?php echo hsc($failure['givenUp']
				? sprintf(KText::_('CHAT_REVIEW_GIVEN_UP', 'The review failed %s times and is not tried again automatically.'), $failure['attempts'])
				: KText::_('CHAT_REVIEW_WAITING', 'The last review failed. The scheduled analysis tries again later.'));?>
			<?php echo hsc($failure['reason']);?>
		</p>
	<?php } ?>

	<?php if ($isRead) { ?>

		<?php if ($this->lessons !== null) { ?>
			<?php $this->renderView('lessonsread');?>
		<?php } else { ?>
			<?php // From before the findings were sorted by who can act on them: shown as it was written ?>
			<div class="cadv-lessons-text"><?php echo ConfigboxChatAdvisorHelper::renderModelText($conversation->lessons_learned);?></div>
		<?php } ?>

		<?php if (in_array($conversation->satisfaction, array('negative', 'mixed'), true)) { ?>
			<p class="cbc-muted cadv-satisfaction"><?php echo hsc(implode(' · ', array_filter(array(ConfigboxChatAdvisorHelper::getSatisfactionLabel($conversation->satisfaction), (string) $conversation->satisfaction_note))));?></p>
		<?php } ?>
		<?php if ($isStale && !$failure) { ?>
			<p data-cadv-lessons-stale><?php echo KText::_('CHAT_LESSONS_STALE', 'The conversation went on after this was written.');?></p>
		<?php } ?>

	<?php } elseif (!$failure) { ?>
		<p><?php echo KText::_('CHAT_LESSONS_NOT_YET', 'Nothing yet. The scheduled run reads it, or do it now. It takes about half a minute.');?></p>
	<?php } ?>

	<?php // The address names controller and task, too: wp-admin opens an empty page without them. A click before the
	      // script listens is an ordinary submit. ?>
	<?php if (!$isRead || $isStale || $failure) { ?>
		<form method="post" action="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminchatconversations&task=analyze', false));?>" data-cadv-analyze-form>
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<input type="hidden" name="option" value="com_configbox">
			<input type="hidden" name="controller" value="adminchatconversations">
			<input type="hidden" name="task" value="analyze">
			<input type="hidden" name="id" value="<?php echo (int) $conversation->id;?>">
			<?php if ($this->returnParam !== '') { ?>
				<input type="hidden" name="return" value="<?php echo hsc($this->returnParam);?>">
			<?php } ?>
			<button type="submit" class="btn btn-outline-secondary cbc-button cadv-analyze-submit">
				<span class="cbc-idle"><?php echo hsc($label);?></span>
				<span class="cbc-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('CHAT_LESSONS_READING', 'Reading the conversation…');?></span>
			</button>
		</form>
		<p class="cbc-muted cbc-busy" role="status"><?php echo KText::_('CHAT_LESSONS_READING_HINT', 'You can go on reading. The result appears here.');?></p>
	<?php } ?>
	<p class="cbc-flag cbc-flag--danger cadv-analyze-error" role="alert"></p>

</section>

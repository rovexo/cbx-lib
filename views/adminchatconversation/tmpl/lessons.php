<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversation $this */

/*
 * The lessons-learned panel, on its own so it can be re-rendered alone.
 *
 * The analysis used to be a plain POST that reloaded the whole page: the visitor lost their place
 * in a long timeline and the result arrived as a Joomla system message above a fresh render. It is
 * an AJAX call now, and this is what comes back - THE SAME TEMPLATE the page rendered in the first
 * place, so there is exactly one place that knows what an analysed conversation looks like.
 * Rendering it client-side from JSON would have been a second one to keep honest, which is the
 * argument the Recommendations screen settles by reloading; here the partial makes that unnecessary.
 */

$conversation = $this->conversation;
$isStale = ($conversation->lessons_learned && $conversation->lessons_learned_at < $conversation->updated_at);
$failure = ConfigboxChatReviewAttemptsHelper::getState((int) $conversation->id);
?>
<div class="cadv-lessons <?php echo $conversation->lessons_learned ? '' : 'cadv-lessons-empty';?> <?php echo $isStale ? 'cadv-lessons-stale' : '';?> <?php echo $failure ? 'cadv-lessons-failed' : '';?>" data-cadv-lessons>

	<div class="cadv-lessons-header">
		<h2><?php echo KText::_('CHAT_LESSONS_HEADING', 'Lessons learned');?></h2>
		<?php // Both labels ship server-side; the module only toggles .cadv-running. ?>
		<?php // The address names controller and task, too: wp-admin opens an empty page without them. A click before the
		      // script listens is an ordinary submit. ?>
		<form method="post" action="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminchatconversations&task=analyze', false));?>" id="cadv-analyze-form" data-cadv-analyze-form>
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<input type="hidden" name="option" value="com_configbox">
			<input type="hidden" name="controller" value="adminchatconversations">
			<input type="hidden" name="task" value="analyze">
			<input type="hidden" name="id" value="<?php echo (int) $conversation->id;?>">
			<?php if ($this->returnParam !== '') { ?>
				<input type="hidden" name="return" value="<?php echo hsc($this->returnParam);?>">
			<?php } ?>
			<button type="submit" class="btn btn-primary cadv-analyze-submit">
				<span class="cadv-spinner" aria-hidden="true"></span>
				<span class="cadv-analyze-idle"><?php echo $conversation->lessons_learned ? KText::_('Re-analyze') : KText::_('Analyze');?></span>
				<span class="cadv-analyze-busy"><?php echo KText::_('Analyzing');?>&hellip;</span>
			</button>
		</form>
	</div>

	<?php // On screen only while the call is out. ?>
	<p class="cadv-analyze-note" role="status"><?php echo KText::_('Reading the whole conversation and writing up the lessons. This takes a few seconds.');?></p>

	<?php // Whatever went wrong, said here rather than as a system message on a page the visitor
	      // has to find their place in again. ?>
	<p class="cadv-analyze-error" role="alert"></p>

	<?php // A review that failed: why, whether it is tried again on its own, and the way to try now
	      // (the one button then: the header's shows up only while the analysis runs) ?>
	<?php if ($failure) { ?>
		<div class="cadv-lessons-staleness cadv-review-failed" data-cadv-review-failed="<?php echo $failure['givenUp'] ? 'given-up' : 'waiting';?>">
			<span>
				<?php echo hsc($failure['givenUp']
					? sprintf(KText::_('CHAT_REVIEW_GIVEN_UP', 'The review failed %s times and is not tried again automatically.'), $failure['attempts'])
					: KText::_('CHAT_REVIEW_WAITING', 'The last review failed. The scheduled analysis tries again later.'));?>
				<?php echo hsc($failure['reason']);?>
			</span>
			<button type="submit" form="cadv-analyze-form" class="cadv-button-quiet"><?php echo KText::_('CHAT_REVIEW_TRY_AGAIN', 'Try again');?></button>
		</div>
	<?php } ?>

	<?php if ($conversation->lessons_learned) { ?>

		<?php // OUT OF DATE, AND SOMETHING TO DO ABOUT IT. This used to be a bold sentence telling
		      // the reader to re-analyse, with the control that does it in the header above and no
		      // hint that they were the same thing. It is a banner with the button in it now. ?>
		<?php if ($isStale && !$failure) { ?>
			<div class="cadv-lessons-staleness">
				<span><?php echo KText::_('The conversation carried on after this review, so it does not describe the whole of it.');?></span>
				<button type="button" class="cadv-button-quiet" data-cadv-analyze-again>
					<?php echo KText::_('Review it again');?>
				</button>
			</div>
		<?php } ?>

		<?php if ($conversation->satisfaction) { ?>
			<div class="cadv-satisfaction">
				<?php if ($conversation->satisfaction === 'no-indication') { ?>
					<span class="cadv-muted"><?php echo KText::_('Visitor tone');?>: <?php echo KText::_('no indication possible');?></span>
				<?php } else { ?>
					<span class="cadv-chip cadv-hue-<?php echo hsc($conversation->satisfaction);?>"><?php echo hsc(ConfigboxChatAdvisorHelper::getSatisfactionLabel($conversation->satisfaction));?></span>
				<?php } ?>
				<?php if ($conversation->satisfaction_note) { ?>
					<span class="cadv-muted"><?php echo hsc($conversation->satisfaction_note);?></span>
				<?php } ?>
			</div>
		<?php } ?>

		<?php if ($this->lessons !== null) { ?>

			<?php // THE REVIEW BY CATEGORY: what happened in two sentences, then what was learned,
			      // filed under the team that can act on it - the same groups, in the same order,
			      // as the tabs of the Recommendations screen. ?>
			<p class="cadv-lessons-summary"><?php echo hsc($this->lessons['summary']);?></p>

			<?php if (!count($this->lessons['categories'])) { ?>
				<p class="cadv-muted cadv-lessons-none"><?php echo KText::_('CHAT_LESSONS_NO_FINDINGS', 'Nothing to act on came out of this conversation.');?></p>
			<?php } ?>

			<?php foreach ($this->lessons['categories'] as $key => $category) { ?>
				<section class="cadv-lesson-category" data-cadv-lesson-category="<?php echo hsc($key);?>">

					<h3 class="cadv-lesson-category-head">
						<span class="cadv-lesson-category-title"><?php echo hsc($category['title']);?></span>
						<span class="cadv-lesson-category-count"><?php echo (int) count($category['findings']);?></span>
					</h3>

					<ul class="cadv-lesson-findings">
						<?php foreach ($category['findings'] as $finding) { ?>
							<li class="cadv-lesson-finding">
								<strong class="cadv-lesson-headline"><?php echo hsc($finding['headline']);?></strong>
								<?php if (!empty($finding['detail'])) { ?>
									<p class="cadv-lesson-detail"><?php echo hsc($finding['detail']);?></p>
								<?php } ?>
								<?php if (!empty($finding['quote'])) { ?>
									<blockquote class="cadv-lesson-quote">&ldquo;<?php echo hsc($finding['quote']);?>&rdquo;</blockquote>
								<?php } ?>
								<?php if ($finding['recommendation']) { ?>
									<a class="cadv-lesson-recommendation" href="<?php echo hsc($finding['recommendation']['url']);?>"><?php echo hsc(sprintf(KText::_('CHAT_LESSONS_FED_RECOMMENDATION', 'Recommendation: %s'), $finding['recommendation']['title']));?></a>
								<?php } ?>
							</li>
						<?php } ?>
					</ul>

					<?php if (count($category['recommendations'])) { ?>
						<p class="cadv-lesson-category-recommendations">
							<span class="cadv-muted"><?php echo KText::_('CHAT_LESSONS_FED_RECOMMENDATIONS', 'Recommendations this conversation counts towards');?>:</span>
							<?php foreach ($category['recommendations'] as $recommendation) { ?>
								<a class="cadv-lesson-recommendation" href="<?php echo hsc($recommendation['url']);?>"><?php echo hsc($recommendation['title']);?></a>
							<?php } ?>
						</p>
					<?php } ?>

				</section>
			<?php } ?>

		<?php } else { ?>

			<?php // A REVIEW FROM BEFORE REVIEWS HAD CATEGORIES. Shown as it was written, under a
			      // heading that claims no more than that; "Re-analyze" sorts it into categories. ?>
			<h3 class="cadv-lesson-category-head cadv-lessons-notes-head"><?php echo KText::_('CHAT_LESSONS_NOTES', 'Review notes');?></h3>
			<div class="cadv-lessons-text"><?php echo ConfigboxChatAdvisorHelper::renderModelText($conversation->lessons_learned);?></div>

		<?php } ?>

		<div class="cadv-muted cadv-lessons-stamp">
			<?php echo KText::_('Analyzed');?>: <?php echo hsc($conversation->lessons_learned_at);?>
		</div>

	<?php } else { ?>
		<p class="cadv-muted"><?php echo KText::_('Not analyzed yet. The analysis reads the whole conversation (including capability wishes) and writes what the next iteration should learn from it.');?></p>
	<?php } ?>

</div>

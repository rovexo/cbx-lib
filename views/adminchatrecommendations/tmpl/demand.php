<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * The demand ledger - one of the sections under the backlog. Came over from the Conversation
 * Insights screen when that was merged into this one.
 */
?>
	<?php // The demand ledger: the RAW feed under the curated backlog above. Straight SQL over the
	      // wish events the assistant filed mid-conversation - no analysis run, no cron, no tokens -
	      // so it is current the moment a visitor asks for something the shop cannot do. ?>
	<div class="cadv-panel cadv-demand">

		<div class="cadv-panel-head">
			<p class="cadv-panel-hint"><?php echo KText::_('Live from the conversations, in the visitors\' own words - each line is a real request the assistant could not fulfil. Identical gaps stack into one line with a count; the same demand phrased differently shows as separate lines here and is merged by the analysis into one recommendation. This is the raw feed - the curated version is the list of recommendations above.');?></p>
		</div>

		<div class="cadv-demand-toolbar">
			<?php foreach (array(30 => KText::_('Last 30 days'), 90 => KText::_('Last 90 days'), 0 => KText::_('All time')) as $days => $label) { ?>
				<a class="cadv-window-option <?php echo ($this->demand['days'] === $days) ? 'cadv-window-active' : '';?>"
				   <?php echo ($this->demand['days'] === $days) ? 'aria-current="true"' : '';?>
				   href="<?php echo hsc($this->getScreenUrl('&section=demand&days='.$days).'#cadv-section-demand');?>"><?php echo hsc($label);?></a>
			<?php } ?>
			<span class="cadv-muted cadv-demand-totals">
				<?php echo hsc(KText::sprintf('%s requests in %s conversations', (int) $this->demand['total'], (int) $this->demand['conversationCount']));?>
			</span>
		</div>

		<?php if (!count($this->demand['categories'])) { ?>

			<p class="cadv-empty"><?php echo KText::_('Nothing in this window - every request the assistant heard, it could serve.');?></p>

		<?php } else { ?>

			<?php foreach ($this->demand['categories'] as $category) { ?>

				<div class="cadv-demand-category">

					<h3 class="cadv-demand-category-title">
						<?php echo hsc($this->getDemandCategoryLabel($category['key']));?>
						<span class="cadv-muted">(<?php echo (int) $category['total'];?>)</span>
					</h3>

					<?php foreach ($category['groups'] as $group) { ?>

						<details class="cadv-demand-item">

							<summary>
								<span class="cadv-chip <?php echo ($group['count'] > 1) ? 'cadv-hue-wish' : 'cadv-hue-neutral';?> cadv-demand-count"><?php echo hsc(KText::sprintf('asked %sx', (int) $group['count']));?></span>
								<span class="cadv-demand-title"><?php echo hsc($group['title']);?></span>
								<span class="cadv-demand-products cadv-muted"><?php echo hsc(implode(', ', array_keys($group['products'])));?></span>
								<span class="cadv-act-toggle">
									<span class="cadv-act-toggle-show"><?php echo KText::_('Details');?></span>
									<span class="cadv-act-toggle-hide"><?php echo KText::_('Hide');?></span>
								</span>
							</summary>

							<div class="cadv-demand-body">
								<?php foreach ($group['quotes'] as $quote) { ?>
									<figure class="cadv-customer-question">
										<figcaption><?php echo KText::_('A visitor asked');?> <span class="cadv-muted">(<?php echo hsc($quote['reference']);?>)</span></figcaption>
										<blockquote>&ldquo;<?php echo hsc($quote['text']);?>&rdquo;</blockquote>
									</figure>
								<?php } ?>
								<div class="cadv-finding-refs">
									<span class="cadv-muted"><?php echo KText::_('Conversations');?>:</span>
									<?php foreach (array_keys($group['conversations']) as $reference) { ?>
										<a class="cadv-reference" href="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminchatconversations'.'&search='.urlencode($reference), false));?>"><?php echo hsc($reference);?></a>
									<?php } ?>
								</div>
							</div>

						</details>

					<?php } ?>

				</div>

			<?php } ?>

		<?php } ?>

	</div>

<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * The tab "What visitors asked for": the wishes the assistant wrote down while it talked, straight from the
 * conversations - current without an analysis run.
 */
?>
<p class="cbr-lead"><?php echo KText::_('RECOMMENDATIONS_DEMAND_LEAD', 'What visitors wanted and the assistant could not do, in their own words and as it happens. The analysis turns these into recommendations.');?></p>

<?php echo $this->sourceSwitchHtml;?>

<div class="cbr-pills" role="group" aria-label="<?php echo hsc(KText::_('Period'));?>">
	<div class="cbr-pills-list">
		<?php foreach (array(30 => KText::_('Last 30 days'), 90 => KText::_('Last 90 days'), 0 => KText::_('All time')) as $days => $label) {
			$isActive = ($this->demand['days'] === $days); ?>
			<a class="cbr-pill<?php echo $isActive ? ' cbr-pill--active' : '';?>"<?php echo $isActive ? ' aria-current="true"' : '';?> href="<?php echo hsc($this->getScreenUrl(array('section' => 'demand', 'days' => $days)));?>"><?php echo hsc($label);?></a>
		<?php } ?>
	</div>
	<span class="cbr-muted"><?php echo hsc(KText::sprintf('%s requests in %s conversations', (int) $this->demand['total'], (int) $this->demand['conversationCount']));?></span>
</div>

<div class="cbr-list" data-cbr-wishes>
	<?php if (!count($this->demand['categories'])) { ?>
		<div class="cbr-empty"><p class="cbr-empty-title"><?php echo KText::_('RECOMMENDATIONS_DEMAND_NONE', 'No unmet wishes in this period');?></p></div>
	<?php } ?>
	<?php foreach ($this->demand['categories'] as $category) { ?>
		<section class="cbr-group">
			<div class="cbr-group-head">
				<h2 class="cbr-group-title"><?php echo hsc($this->getDemandCategoryLabel($category['key']));?></h2>
				<span class="cbr-muted"><?php echo (int) $category['total'];?></span>
			</div>
			<?php foreach ($category['groups'] as $group) { ?>
				<details class="cbr-wish" data-cbr-wish>
					<summary>
						<span class="fa fa-chevron-right cbr-chevron" aria-hidden="true"></span>
						<span class="cbr-wish-title"><?php echo hsc($group['title']);?></span>
						<span class="cbr-muted"><?php echo hsc(implode(', ', array_keys($group['products'])));?></span>
						<span class="cbr-wish-count" data-cbr-asked="<?php echo (int) $group['count'];?>"><?php echo hsc(((int) $group['count'] === 1) ? KText::_('RECOMMENDATIONS_ASKED_ONCE', 'Asked once') : sprintf(KText::_('RECOMMENDATIONS_ASKED_TIMES', 'Asked %s times'), (int) $group['count']));?></span>
					</summary>
					<div class="cbr-wish-body">
						<?php foreach ($group['quotes'] as $quote) { ?>
							<figure class="cbr-quote">
								<blockquote><?php echo hsc(sprintf(KText::_('CHAT_JOURNAL_QUOTED', '“%s”'), $quote['text']));?></blockquote>
								<figcaption><?php echo (strpos($quote['reference'], 'AGNT-') === 0) ? KText::_('RECOMMENDATION_SAID_AGENT', 'A customer\'s AI agent') : KText::_('RECOMMENDATION_SAID_VISITOR', 'A visitor');?> · <a class="cbr-conversation" href="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminchatconversations&search='.urlencode($quote['reference']), false));?>"><?php echo hsc(sprintf(KText::_('RECOMMENDATION_CONVERSATION_REF', 'Conversation %s'), $quote['reference']));?></a></figcaption>
							</figure>
						<?php } ?>
						<?php $others = array_diff(array_keys($group['conversations']), array_column($group['quotes'], 'reference')); ?>
						<?php if ($others) { ?>
							<p class="cbr-muted cbr-conversations"><?php echo KText::_('RECOMMENDATION_ALSO_FROM', 'It also comes from these conversations:');?>
								<?php foreach ($others as $reference) { ?>
									<a class="cadv-reference" href="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminchatconversations&search='.urlencode($reference), false));?>"><?php echo hsc($reference);?></a>
								<?php } ?>
							</p>
						<?php } ?>
					</div>
				</details>
			<?php } ?>
		</section>
	<?php } ?>
</div>

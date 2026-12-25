<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * The tab "How the assistant is doing": its last 30 days in words, the same against earlier months, whether the
 * tone it reads says anything, and how the list moved. Shares rather than totals: a total only says how busy
 * the shop was. A share of nothing is unknown, not zero.
 */
$current = count($this->scorecard) ? $this->scorecard[0] : null;
$texts = $this->getFigureTexts();
$movement = array(
	array('new',       KText::_('RECOMMENDATIONS_MOVED_NEW', 'new'),             (int) $this->digest['newCount'], ''),
	array('resolved',  KText::_('RECOMMENDATIONS_MOVED_DONE', 'completed'),      (int) $this->digest['doneCount'], ''),
	array('regressed', KText::_('RECOMMENDATIONS_MOVED_BACK', 'came back'),      (int) $this->digest['regressedCount'], KText::_('RECOMMENDATIONS_MOVED_BACK_HINT', 'Completed, then asked about again')),
);
?>
<?php echo $this->sourceSwitchHtml;?>

<section class="cbr-block cbr-scorecard">
	<h2 class="cbr-block-title"><?php echo KText::_('Last 30 days');?></h2>

	<?php if (!$current || !$current['conversations']) { ?>
		<p class="cbr-muted"><?php echo KText::_('No conversations in this period yet.');?></p>
	<?php } else { ?>
		<p class="cbr-muted"><?php echo hsc(($current['analyzedRate'] === null)
			? sprintf(KText::_('RECOMMENDATION_CONVERSATIONS', '%s conversations'), (int) $current['conversations'])
			: sprintf(KText::_('ASSISTANT_FIGURES_BASE', '%1$s conversations, %2$s%% of them analysed'), (int) $current['conversations'], (int) $current['analyzedRate']));?></p>
		<div class="cbr-figures">
			<?php foreach ($texts as $key => $text) { ?>
				<div class="cbr-figure" data-cbr-figure="<?php echo hsc($key);?>">
					<p class="cbr-figure-number"><?php echo ($current[$key] === null) ? '&ndash;' : (int) $current[$key].'%';?></p>
					<p class="cbr-figure-label"><?php echo hsc($text['label']);?></p>
					<?php if ($text['hint'] !== '') { ?><p class="cbr-muted"><?php echo hsc($text['hint']);?></p><?php } ?>
				</div>
			<?php } ?>
		</div>
	<?php } ?>
</section>

<?php if (count($this->scorecard)) { ?>
	<details class="cbr-fold">
		<summary><span class="fa fa-chevron-right cbr-chevron" aria-hidden="true"></span> <?php echo KText::_('ASSISTANT_FIGURES_COMPARE', 'Compare with earlier months');?></summary>
		<div class="cbr-fold-body cadv-table-scroll">
			<table class="cadv-table cadv-scorecard-table">
				<thead>
					<tr>
						<th><?php echo KText::_('Period');?></th>
						<th class="cadv-number"><?php echo KText::_('Conversations');?></th>
						<th class="cadv-number"><?php echo KText::_('Turns');?></th>
						<?php foreach ($texts as $text) { ?><th class="cadv-number"><?php echo hsc($text['column']);?></th><?php } ?>
						<th class="cadv-number"><?php echo KText::_('Reviewed');?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($this->scorecard as $index => $period) { ?>
						<tr class="<?php echo ($index === 0) ? 'cadv-scorecard-current' : '';?>">
							<td><?php echo hsc($period['label']);?></td>
							<td class="cadv-number"><?php echo (int) $period['conversations'];?></td>
							<td class="cadv-number"><?php echo (int) $period['turns'];?></td>
							<?php foreach (array_merge(array_keys($texts), array('analyzedRate')) as $key) { ?>
								<td class="cadv-number"><?php echo ($period[$key] === null) ? '&ndash;' : (int) $period[$key].'%';?></td>
							<?php } ?>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	</details>
<?php } ?>

<?php if (count($this->satisfactionOutcomes)) { ?>
	<section class="cbr-block">
		<div>
			<h2 class="cbr-block-title"><?php echo KText::_('ASSISTANT_TONE_TITLE', 'Does the tone tell you who buys?');?></h2>
			<p class="cbr-muted cbr-lead"><?php echo KText::_('ASSISTANT_TONE_TEXT', 'How many conversations of each tone reached the cart, over 90 days. The assistant reads the tone itself; this checks it against what the visitor did.');?></p>
		</div>
		<div class="cbr-bars">
			<?php foreach ($this->satisfactionOutcomes as $row) { ?>
				<div class="cbr-bar" data-cbr-tone="<?php echo hsc($row['satisfaction']);?>">
					<span class="cbr-bar-name"><?php echo hsc($this->getToneLabel($row['satisfaction']));?></span>
					<progress class="cbr-bar-track" max="100" value="<?php echo (int) $row['cartRate'];?>" aria-hidden="true"></progress>
					<span><strong><?php echo (int) $row['cartRate'];?>%</strong> <span class="cbr-muted"><?php echo hsc(sprintf(KText::_('RECOMMENDATION_POSITION', '%1$s of %2$s'), (int) $row['carts'], (int) $row['conversations']));?></span></span>
				</div>
			<?php } ?>
		</div>
	</section>
<?php } ?>

<section class="cbr-block" data-cadv-band>
	<h2 class="cbr-block-title"><?php echo KText::_('RECOMMENDATIONS_MOVED_TITLE', 'Your recommendations, last 30 days');?></h2>
	<div class="cbr-figures">
		<?php foreach ($movement as $figure) { ?>
			<div class="cbr-figure" data-cadv-band-figure="<?php echo hsc($figure[0]);?>">
				<p class="cbr-figure-number"><?php echo $figure[2];?></p>
				<p class="cbr-figure-label"><?php echo hsc($figure[1]);?></p>
				<?php if ($figure[3] !== '') { ?><p class="cbr-muted"><?php echo hsc($figure[3]);?></p><?php } ?>
			</div>
		<?php } ?>
	</div>
</section>

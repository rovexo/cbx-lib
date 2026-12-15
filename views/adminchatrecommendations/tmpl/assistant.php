<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * How the assistant itself is doing - one of the sections under the backlog. Came over from the
 * Conversation Insights screen when that was merged into this one.
 */
?>
	<?php // HOW THE ASSISTANT ITSELF IS DOING. Everything else on this page is about the backlog -
	      // what the conversations say the TEAM should act on. Nothing measured the assistant, so a
	      // regression in its behaviour had no number anywhere.
	      //
	      // Rates rather than totals: a total only says how busy the shop was, and two months are
	      // not comparable that way. Each row is one 30-day window so the columns can be read down. ?>
	<div class="cadv-panel cadv-scorecard">

		<div class="cadv-panel-head">
			<p class="cadv-panel-hint"><?php echo KText::_('Shares of the conversations and turns in each window, so periods stay comparable however much traffic they saw. Lower is better everywhere except "reached the cart".');?></p>
		</div>

		<?php if (!count($this->scorecard) || !$this->scorecard[0]['conversations']) { ?>
			<p class="cadv-muted"><?php echo KText::_('No conversations in this period yet.');?></p>
		<?php } else { ?>

			<div class="cadv-table-scroll">
				<table class="cadv-table cadv-scorecard-table">
					<thead>
						<tr>
							<th><?php echo KText::_('Period');?></th>
							<th class="cadv-number"><?php echo KText::_('Conversations');?></th>
							<th class="cadv-number"><?php echo KText::_('Turns');?></th>
							<th class="cadv-number"><?php echo KText::_('Reached cart');?></th>
							<th class="cadv-number"><?php echo KText::_('Unhappy');?></th>
							<th class="cadv-number"><?php echo KText::_('Refused');?></th>
							<th class="cadv-number"><?php echo KText::_('Did not stick');?></th>
							<th class="cadv-number"><?php echo KText::_('Ignored a cue');?></th>
							<th class="cadv-number"><?php echo KText::_('Errored');?></th>
							<th class="cadv-number"><?php echo KText::_('Reviewed');?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($this->scorecard as $index => $period) { ?>
							<tr class="<?php echo ($index === 0) ? 'cadv-scorecard-current' : '';?>">
								<td><?php echo hsc($period['label']);?></td>
								<td class="cadv-number"><?php echo (int) $period['conversations'];?></td>
								<td class="cadv-number"><?php echo (int) $period['turns'];?></td>
								<?php
								// A rate with no denominator is not zero, it is unknown - an empty
								// period reading "0%" everywhere would look like a perfect month.
								$columns = array(
									array('cartRate', 'cadv-hue-cart'),
									array('unhappyRate', 'cadv-hue-negative'),
									array('refusalRate', 'cadv-hue-refusal'),
									array('stuckRate', 'cadv-hue-confirm'),
									array('cueMissRate', 'cadv-hue-unfulfilled'),
									array('errorRate', 'cadv-hue-error'),
									array('analyzedRate', 'cadv-hue-analyzed'),
								);
								?>
								<?php foreach ($columns as $column) { ?>
									<td class="cadv-number">
										<?php if ($period[$column[0]] === null) { ?>
											<span class="cadv-muted">&mdash;</span>
										<?php } else { ?>
											<span class="cadv-rate <?php echo ((int) $period[$column[0]] > 0) ? hsc($column[1]) : '';?>"><?php echo (int) $period[$column[0]];?>%</span>
										<?php } ?>
									</td>
								<?php } ?>
							</tr>
						<?php } ?>
					</tbody>
				</table>
			</div>

			<?php // DOES THE MODEL'S READ OF THE MOOD AGREE WITH WHAT THE VISITOR DID? `satisfaction`
			      // is the assistant judging its own transcript, which is the kind of number that gets
			      // quoted for years without anyone checking it. The cart is the nearest thing to an
			      // outcome this data has. If "positive" does not reach it appreciably more often than
			      // "negative", the judgement is decoration and should be read as such. ?>
			<?php if (count($this->satisfactionOutcomes)) { ?>
				<div class="cadv-satisfaction-check">
					<h3><?php echo KText::_('Does the tone reading predict anything?');?></h3>
					<p class="cadv-panel-hint"><?php echo KText::_('How often each tone the assistant read ended up in the cart, over 90 days. The tone is the model judging its own transcript; this is the only thing here that checks it against what the visitor actually did.');?></p>
					<div class="cadv-satisfaction-bars">
						<?php foreach ($this->satisfactionOutcomes as $row) { ?>
							<?php // The hue class goes on BOTH the row and the chip, which looks redundant and
							      // is not. The row carries it so the bar can read it; the chip needs its own
							      // because the neutral fallback is declared ON .cadv-chip - and a declaration
							      // on the element beats an inherited value whatever its specificity, so a
							      // :where() fallback still wins against inheritance. Putting it only on the
							      // row greyed every chip; only on the chip greyed every bar. ?>
							<div class="cadv-satisfaction-row cadv-hue-<?php echo hsc($row['satisfaction']);?>">
								<span class="cadv-chip cadv-hue-<?php echo hsc($row['satisfaction']);?>"><?php echo hsc($row['satisfaction']);?></span>
								<span class="cadv-satisfaction-bar" aria-hidden="true">
									<span style="width: <?php echo (int) $row['cartRate'];?>%"></span>
								</span>
								<span class="cadv-satisfaction-figure">
									<?php echo (int) $row['cartRate'];?>% <span class="cadv-muted"><?php echo KText::sprintf('(%s of %s reached the cart)', (int) $row['carts'], (int) $row['conversations']);?></span>
								</span>
							</div>
						<?php } ?>
					</div>
				</div>
			<?php } ?>

		<?php } ?>

	</div>

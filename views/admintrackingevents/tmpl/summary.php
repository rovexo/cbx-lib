<?php
defined('CB_VALID_ENTRY') or die();
/**
 * From the first look to the order, sales partners beside direct customers. A number opens its events.
 *
 * @var $this ConfigboxViewAdmintrackingevents
 */
if (!$this->summary) {
	return;
}
?>
<section class="card cb-tracking-summary" aria-labelledby="cb-tracking-summary-title"><div class="card-body">
	<h2 class="h6" id="cb-tracking-summary-title"><?php echo hsc(sprintf(KText::_('TRACKING_SUMMARY_TITLE', '%s, by who sold'), $this->periodText));?></h2>
	<table class="table">
		<thead><tr>
			<th scope="col"><?php echo hsc(KText::_('GOOGLE_SETUP_DIM_SALES_CHANNEL', 'Sold by'));?></th>
			<?php foreach ($this->summarySteps as $label) { ?>
				<th scope="col"><?php echo hsc($label);?></th>
			<?php } ?>
			<th scope="col"><?php echo hsc(KText::_('TRACKING_SUMMARY_VALUE', 'Net value of orders'));?></th>
		</tr></thead>
		<tbody>
			<?php foreach ($this->summary as $channel => $line) { ?>
				<tr data-cb-tracking-channel="<?php echo hsc($channel);?>">
					<th scope="row"><?php echo ConfigboxModelTrackingevents::getChannelHtml($channel);?></th>
					<?php foreach ($this->summarySteps as $event => $label) { ?>
						<td data-label="<?php echo hsc($label);?>" data-cb-tracking-step="<?php echo hsc($event);?>">
							<?php if ($line['counts'][$event]) { ?>
								<a href="<?php echo hsc($this->getSummaryUrl($channel, $event));?>"><?php echo (int) $line['counts'][$event];?></a>
							<?php } else { ?>
								<span class="text-body-secondary">0</span>
							<?php } ?>
						</td>
					<?php } ?>
					<td data-label="<?php echo hsc(KText::_('TRACKING_SUMMARY_VALUE', 'Net value of orders'));?>" class="cb-tracking-summary-value">
						<?php foreach ($line['values'] as $currency => $value) { ?>
							<span><?php echo hsc(ConfigboxModelTrackingevents::formatValue($value, $currency));?></span>
						<?php } ?>
						<?php if (!$line['values']) { ?><span class="text-body-secondary">–</span><?php } ?>
					</td>
				</tr>
			<?php } ?>
		</tbody>
	</table>
</div></section>

<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2dashboard */

$panel = $this->panel;

$formatMoney = function ($value) use ($panel) {
	// Where the symbol goes and which marks separate the digits are the language's
	return ConfigboxCurrencyHelper::getFormattedWithSymbol($value, hsc($panel->currencySymbol), 0);
};

$tileGroups = array(
	'quotes' => array('title' => KText::_('DASHBOARD_C2_QUOTES_TITLE', 'Quotes'), 'tiles' => $panel->quoteTiles, 'more' => ConfigboxCommerce2Dashboard::getListLink('quotes', 'ConfigboxModelQuote', array()), 'moreLabel' => KText::_('DASHBOARD_C2_ALL_QUOTES', 'All quotes')),
	'orders' => array('title' => KText::_('DASHBOARD_C2_ORDERS_TITLE', 'Orders'), 'tiles' => $panel->orderTiles, 'more' => ConfigboxCommerce2Dashboard::getListLink('salesorders', 'ConfigboxModelSalesOrder', array()), 'moreLabel' => KText::_('DASHBOARD_C2_ALL_ORDERS', 'All orders')),
);
?>
<!-- Commerce: quotes and orders by status, their trend, the latest of them (ConfigboxCommerce2Dashboard) -->
<div class="cb-dash-card cb-c2dash"
	 data-trends="<?php echo hsc($this->trendsJson);?>"
	 data-texts="<?php echo hsc($this->textsJson);?>"
	 data-currency-symbol="<?php echo hsc($panel->currencySymbol);?>"
	 data-currency-pattern="<?php echo hsc(ConfigboxCurrencyHelper::getCurrencyPattern());?>"
	 data-show-split="<?php echo $panel->showSplit ? '1' : '0';?>"
	 data-build-ms="<?php echo (int) $panel->milliseconds;?>">

	<div class="cb-dash-card-header">
		<h2 class="cb-dash-card-title"><?php echo KText::_('DASHBOARD_C2_TITLE', 'Commerce');?></h2>
		<span class="cb-c2dash-basis"><?php echo hsc($this->valueBasis);?> <?php echo hsc(sprintf(KText::_('DASHBOARD_C2_ZONE', 'Days are counted in the time zone %s.'), $panel->zone));?></span>
	</div>

	<div class="cb-c2dash-status">
		<?php foreach ($tileGroups as $groupKey => $group) { ?>
			<div class="cb-c2dash-status-group cb-c2dash-<?php echo $groupKey;?>">
				<div class="cb-c2dash-status-head">
					<h3 class="cb-c2dash-subtitle"><?php echo hsc($group['title']);?></h3>
					<a class="cb-dash-card-more cb-c2dash-all-<?php echo $groupKey;?>" href="<?php echo hsc($group['more']);?>"><?php echo hsc($group['moreLabel']);?></a>
				</div>
				<div class="cb-c2dash-tiles">
					<?php foreach ($group['tiles'] as $tile) { ?>
						<?php $hint = isset($tile->hint) ? (string) $tile->hint : ''; ?>
						<a class="cb-c2dash-tile<?php echo $tile->attention ? ' cb-c2dash-tile--attention' : '';?><?php echo $tile->number ? '' : ' cb-c2dash-tile--zero';?>" href="<?php echo hsc($tile->url);?>" data-tile="<?php echo hsc($groupKey.'-'.$tile->key);?>" data-number="<?php echo (int) $tile->number;?>" data-value="<?php echo hsc(number_format((float) $tile->value, 2, '.', ''));?>"<?php echo ($hint !== '') ? ' title="'.hsc($hint).'"' : '';?>>
							<span class="cb-c2dash-tile-label"><?php echo hsc($tile->label);?><?php if ($hint !== '') { ?> <span class="fa fa-info-circle cb-c2dash-tile-hint-icon" aria-hidden="true"></span><span class="visually-hidden cb-c2dash-tile-hint"><?php echo hsc($hint);?></span><?php } ?></span>
							<span class="cb-c2dash-tile-number"><?php echo (int) $tile->number;?></span>
							<span class="cb-c2dash-tile-value"><?php echo $tile->number ? $formatMoney($tile->value) : '&nbsp;';?></span>
							<?php if ($tile->note !== '') { ?><span class="cb-c2dash-tile-note"><?php echo hsc($tile->note);?></span><?php } ?>
						</a>
					<?php } ?>
				</div>
			</div>
		<?php } ?>
	</div>

	<!-- The trend: the range switch scopes the figures, both charts and the table below it -->
	<div class="cb-c2dash-trend">
		<div class="cb-c2dash-trend-head">
			<h3 class="cb-c2dash-subtitle"><?php echo KText::_('DASHBOARD_C2_TREND_TITLE', 'Trend');?></h3>
			<div class="btn-group btn-group-sm cb-c2dash-range" role="group" aria-label="<?php echo hsc(KText::_('DASHBOARD_C2_RANGE_LABEL', 'Period shown'));?>">
				<?php foreach (array('days' => KText::_('DASHBOARD_C2_RANGE_DAYS', '30 days'), 'weeks' => KText::_('DASHBOARD_C2_RANGE_WEEKS', '12 weeks'), 'months' => KText::_('DASHBOARD_C2_RANGE_MONTHS', '12 months')) as $range => $label) { ?>
					<button type="button" class="btn btn-outline-secondary cb-c2dash-range-<?php echo $range;?><?php echo ($range === 'days') ? ' active' : '';?>" data-range="<?php echo $range;?>" aria-pressed="<?php echo ($range === 'days') ? 'true' : 'false';?>"><?php echo hsc($label);?></button>
				<?php } ?>
			</div>
			<button type="button" class="btn btn-link btn-sm cb-c2dash-table-toggle" aria-expanded="false" data-text-show="<?php echo hsc(KText::_('DASHBOARD_C2_SHOW_TABLE', 'Show as table'));?>" data-text-hide="<?php echo hsc(KText::_('DASHBOARD_C2_HIDE_TABLE', 'Hide the table'));?>"><?php echo KText::_('DASHBOARD_C2_SHOW_TABLE', 'Show as table');?></button>
		</div>

		<div class="cb-c2dash-kpis"></div>

		<div class="cb-c2dash-charts">
			<figure class="cb-c2dash-chart cb-c2dash-chart-value" data-chart="value">
				<figcaption class="cb-c2dash-chart-title"></figcaption>
				<div class="cb-c2dash-legend"></div>
				<div class="cb-c2dash-plot"></div>
			</figure>
			<figure class="cb-c2dash-chart cb-c2dash-chart-quotes" data-chart="quotes">
				<figcaption class="cb-c2dash-chart-title"></figcaption>
				<div class="cb-c2dash-legend"></div>
				<div class="cb-c2dash-plot"></div>
			</figure>
		</div>

		<div class="cb-c2dash-table-wrap" hidden></div>
		<p class="cb-c2dash-footnote"><?php echo KText::_('DASHBOARD_C2_TREND_NOTE', 'Counted by the day a quote or order was created. Cancelled orders are left out. Quotes became orders when they were turned into one, at any time since.');?></p>
	</div>

	<!-- The latest quotes and orders -->
	<div class="cb-c2dash-recent">
		<h3 class="cb-c2dash-subtitle"><?php echo KText::_('DASHBOARD_C2_RECENT_TITLE', 'Latest quotes and orders');?></h3>
		<?php if (count($panel->recent)) { ?>
			<table class="table cb-dash-orders cb-c2dash-recent-table">
				<thead>
					<tr>
						<th><?php echo KText::_('DASHBOARD_C2_RECENT_DOCUMENT', 'Document');?></th>
						<th><?php echo KText::_('Customer');?></th>
						<th><?php echo KText::_('Date');?></th>
						<th><?php echo KText::_('Status');?></th>
						<th class="cb-dash-orders-net"><?php echo $panel->showsNet ? KText::_('Net value') : KText::_('DASHBOARD_C2_GROSS_VALUE', 'Gross value');?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($panel->recent as $item) { ?>
						<tr class="cb-c2dash-recent-item" data-kind="<?php echo hsc($item->kind);?>" data-id="<?php echo (int) $item->id;?>">
							<td><span class="badge text-bg-secondary cb-c2dash-kind"><?php echo hsc($item->kindLabel);?></span> <a class="cb-c2dash-recent-link" href="<?php echo hsc($item->url);?>" data-modal-url="<?php echo hsc($item->modalUrl);?>" data-modal-title="<?php echo hsc($item->title);?>" aria-haspopup="dialog"><?php echo hsc($item->number);?></a></td>
							<td><?php echo hsc((string) $item->customer_name);?><?php if ($item->partner_name) { ?> <span class="cb-c2dash-via"><?php echo hsc(sprintf(KText::_('DASHBOARD_C2_VIA', 'via %s'), $item->partner_name));?></span><?php } ?></td>
							<td class="cb-dash-orders-date"><?php echo hsc(KenedoTimeHelper::getFormatted($item->created_at, 'date'));?></td>
							<td><span class="cb-dash-status"><?php echo hsc($item->statusLabel);?></span></td>
							<td class="cb-dash-orders-net"><?php echo ($item->currency === $panel->currency) ? $formatMoney($item->value) : ConfigboxCurrencyHelper::getFormattedWithSymbol($item->value, hsc($item->currency), 0);?></td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		<?php } else { ?>
			<div class="cb-dash-empty"><?php echo KText::_('DASHBOARD_C2_RECENT_EMPTY', 'No quotes or orders yet. They show up here as they come in.');?></div>
		<?php } ?>
	</div>

</div>

<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The dashboard's pulse band: the classic checkout's last 30 days (orders, net value), customers, published
 * products, and the 12-week rhythm of carts, quotations and orders. Shown only where Commerce is off
 * (ConfigboxViewAdmindashboard::$showClassicPanels).
 *
 * @var $this ConfigboxViewAdmindashboard
 */

// Pulse chart data (plain HTML/CSS grouped bars, no library). All three series count events per
// ISO week and share one scale; empty weeks render 2px stubs so the timeline stays legible.
$chartWeeks = $this->weeklyActivity;
$chartMax = 0;
foreach ($chartWeeks as $week) {
	$chartMax = max($chartMax, $week->carts, $week->quotations, $week->orders);
}
$hasChartData = ($chartMax > 0);

$chartSeries = array(
	'carts'      => KText::_('Carts'),
	'quotations' => KText::_('Quotations'),
	'orders'     => KText::_('Orders'),
);

$deltaOrders = $this->storeKpis->ordersLast30 - $this->storeKpis->ordersPrev30;
?>
	<!-- Pulse band: the store's last 30 days at a glance, with the 12-week order rhythm beside it -->
	<div class="cb-dash-card cb-dash-pulse">

		<div class="cb-dash-card-header cb-dash-pulse-header">
			<h2 class="cb-dash-card-title"><?php echo KText::_('DASHBOARD_PULSE_TITLE');?></h2>
		</div>

		<div class="cb-dash-kpis">

			<div class="cb-dash-kpi">
				<div class="cb-dash-kpi-label"><?php if (ConfigboxCommerce2Settings::hostOwnsCheckout()) { echo KText::_('DASHBOARD_PULSE_HOST_ORDERS', 'Shop orders with configured products - last 30 days'); } else { echo ($this->commerceHtml !== '') ? KText::_('DASHBOARD_PULSE_CLASSIC_ORDERS', 'Classic checkout orders - last 30 days') : KText::_('Orders — last 30 days'); } ?></div>
				<div class="cb-dash-kpi-value"><?php echo (int)$this->storeKpis->ordersLast30;?></div>
				<div class="cb-dash-kpi-note">
					<?php if ($deltaOrders > 0) { ?>
						<span class="cb-dash-kpi-delta cb-dash-kpi-delta--up"><span class="fa fa-arrow-up" aria-hidden="true"></span> <?php echo (int)$deltaOrders;?></span>
					<?php } elseif ($deltaOrders < 0) { ?>
						<span class="cb-dash-kpi-delta cb-dash-kpi-delta--down"><span class="fa fa-arrow-down" aria-hidden="true"></span> <?php echo abs($deltaOrders);?></span>
					<?php } else { ?>
						<span class="cb-dash-kpi-delta">&plusmn;0</span>
					<?php } ?>
					<?php echo KText::_('vs. previous 30 days');?>
				</div>
			</div>

			<div class="cb-dash-kpi">
				<div class="cb-dash-kpi-label"><?php echo ($this->commerceHtml !== '') ? KText::_('DASHBOARD_PULSE_CLASSIC_VALUE', 'Classic checkout, net - last 30 days') : KText::_('Order value (net) — last 30 days');?></div>
				<div class="cb-dash-kpi-value"><?php echo ConfigboxCurrencyHelper::getFormattedWithSymbol($this->storeKpis->netValueLast30, hsc($this->currencySymbol), 2);?></div>
				<div class="cb-dash-kpi-note"><?php echo KText::sprintf('previous 30 days: %s', ConfigboxCurrencyHelper::getFormattedWithSymbol($this->storeKpis->netValuePrev30, hsc($this->currencySymbol), 2));?></div>
			</div>

			<div class="cb-dash-kpi">
				<div class="cb-dash-kpi-label"><?php echo KText::_('Customers');?></div>
				<div class="cb-dash-kpi-value"><?php echo (int)$this->storeKpis->customersTotal;?></div>
				<div class="cb-dash-kpi-note"><a href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=admincustomers');?>"><?php echo KText::_('Open customers');?></a></div>
			</div>

			<div class="cb-dash-kpi">
				<div class="cb-dash-kpi-label"><?php echo KText::_('Published products');?></div>
				<div class="cb-dash-kpi-value"><?php echo (int)$this->storeKpis->productsPublished;?></div>
				<div class="cb-dash-kpi-note"><?php echo KText::sprintf('of %s total', (int)$this->catalogCounts->products);?></div>
			</div>

		</div>

		<div class="cb-dash-trend">

			<div class="cb-dash-trend-header">
				<div class="cb-dash-kpi-label"><?php echo KText::_('Activity — last 12 weeks');?></div>
				<div class="cb-dash-trend-legend">
					<?php foreach ($chartSeries as $seriesKey => $seriesLabel) { ?>
						<span class="cb-dash-trend-key cb-dash-trend-key--<?php echo $seriesKey;?>"><?php echo hsc($seriesLabel);?></span>
					<?php } ?>
				</div>
			</div>

			<?php if ($hasChartData) { ?>
				<div class="cb-dash-trend-plot" role="img" aria-label="<?php echo hsc(KText::_('Carts, quotations and orders per week, last 12 weeks'));?>">
					<?php foreach ($chartWeeks as $week) { ?>
						<div class="cb-dash-trend-group">
							<?php foreach ($chartSeries as $seriesKey => $seriesLabel) {
								$value = (int)$week->$seriesKey;
								$heightPercent = ($value > 0) ? max(3, round(($value / $chartMax) * 100)) : 0;
								?>
								<div class="cb-dash-trend-bar cb-dash-trend-bar--<?php echo $seriesKey;?><?php echo ($value == 0) ? ' cb-dash-trend-bar--zero' : '';?>"
									 style="<?php echo ($value > 0) ? 'height:'.$heightPercent.'%' : '';?>"
									 title="<?php echo hsc($week->isoWeek.' · '.$seriesLabel.': '.$value);?>"></div>
							<?php } ?>
						</div>
					<?php } ?>
				</div>
				<div class="cb-dash-trend-axis">
					<?php foreach ($chartWeeks as $week) { ?>
						<span><?php echo hsc($week->weekLabel);?></span>
					<?php } ?>
				</div>
			<?php } else { ?>
				<div class="cb-dash-chart-empty"><?php echo KText::_('No activity in the last 12 weeks — the pulse fills up as visitors configure, quote and order.');?></div>
			<?php } ?>

		</div>

	</div>

<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The dashboard. It answers three questions, in this order:
 *
 *   1. What waits for me?   part `queue` - one list of the work the signed-in user may decide or fix
 *                           (ConfigboxDashboardQueue), today / this week / when you have time
 *   2. How is business?     part `figures` - the last 30 days, the open work by stage, who sells (Commerce on);
 *                           the classic checkout's band (part `pulse`) where Commerce is off
 *   3. Is the store well?   part `status` - setup, health, version, licence, server, catalog and news in one line
 *
 * On top, part `greeting`: the headline, the last 30 days in a sentence and - only where the back-office assistant is
 * set up - its box (part `ask`). The full Commerce panel (quotes and orders by status, their trend) is behind
 * "All figures" under the queue.
 *
 * Every part can be overridden in the customization folder (templates/admindashboard/<part>.php).
 *
 * @var $this ConfigboxViewAdmindashboard
 */
?>

<div <?php echo $this->getViewAttributes();?>
		data-configbox-version="<?php echo hsc($this->configboxVersion);?>"
		data-endpoint-url-dashboard-info="<?php echo hsc($this->urlEndPointDashboardInfo);?>">

	<?php // The licence notices (ConfigboxLicense, spec §10): first on the dashboard - a paused add-on or a preview's last days must not hide below the fold. ?>
	<?php echo ConfigboxLicense::renderNotices(ConfigboxLicense::getNotices('dashboard'));?>

	<?php $this->renderView('greeting'); ?>

	<?php $this->renderView('permissionsnotice'); ?>

	<?php // The classic checkout's pulse (part `pulse`) - only where Commerce is off. ?>
	<?php if ($this->showClassicPanels) { $this->renderView('pulse'); } ?>

	<?php // .cb-dash-body is the query container the two columns size by (dashboard.css) ?>
	<div class="cb-dash-body">
	<div class="cb-dash-layout">

		<div class="cb-dash-main">

			<?php $this->renderView('queue'); ?>

			<?php if ($this->showClassicPanels) { ?>
			<!-- Recent orders of the classic checkout - where Commerce is off -->
			<div class="cb-dash-card cb-dash-classic-orders">
				<div class="cb-dash-card-header">
					<h2 class="cb-dash-card-title"><?php echo KText::_('Recent orders');?></h2>
					<a class="cb-dash-card-more" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminorders');?>"><?php echo KText::_('All orders');?></a>
				</div>
				<?php if (count($this->recentOrders)) { ?>
					<div class="table-responsive">
					<table class="table cb-dash-orders">
						<thead>
							<tr>
								<th><?php echo KText::_('ID');?></th>
								<th><?php echo KText::_('Customer');?></th>
								<th><?php echo KText::_('Date');?></th>
								<th><?php echo KText::_('Status');?></th>
								<th class="cb-dash-orders-net"><?php echo KText::_('Net value');?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ($this->recentOrders as $order) {
								// Host shop orders (Magento) bring their own link and number
								$orderUrl = isset($order->url) ? hsc($order->url) : KLink::getRoute('index.php?option=com_configbox&controller=adminorders&task=edit&id='.(int)$order->id);
								$orderNumber = isset($order->number) ? hsc($order->number) : (int)$order->id;
								?>
								<tr>
									<td><a href="<?php echo $orderUrl;?>"><?php echo $orderNumber;?></a></td>
									<td><a href="<?php echo $orderUrl;?>"><?php echo hsc($order->customerDisplayName);?></a></td>
									<td><a href="<?php echo $orderUrl;?>" class="cb-dash-orders-date"><?php echo hsc(KenedoTimeHelper::getFormatted($order->created_on, 'date'));?></a></td>
									<td><span class="cb-dash-status"><?php echo hsc($order->statusCodeString);?></span></td>
									<td class="cb-dash-orders-net"><?php echo ConfigboxCurrencyHelper::getFormattedWithSymbol((float)$order->netTotal, hsc($this->currencySymbol), 2);?></td>
								</tr>
							<?php } ?>
						</tbody>
					</table>
					</div>
				<?php } else { ?>
					<div class="cb-dash-empty"><?php echo KText::_('No orders yet. They show up here as they come in.');?></div>
				<?php } ?>
			</div>
			<?php } ?>

		</div>

		<div class="cb-dash-side">
			<?php $this->renderView('figures'); ?>
			<?php $this->renderView('ossthreshold'); ?>
		</div>

	</div>
	</div>

	<?php if ($this->commerceHtml) { ?>
		<details class="cb-dash-allfigures" id="cb-dash-allfigures">
			<summary class="cb-dash-allfigures-summary">
				<span class="fa fa-chevron-right cb-dash-chevron" aria-hidden="true"></span>
				<?php echo KText::_('DASHBOARD_ALL_FIGURES', 'All figures: quotes and orders by status, and their trend');?>
			</summary>
			<?php echo $this->commerceHtml;?>
		</details>
	<?php } ?>

	<?php $this->renderView('status'); ?>

	<?php if ($this->showProductTour) { ?>
		<div class="cb-dash-product-tour">
			<?php echo $this->tourHtml;?>
		</div>
	<?php } ?>

</div>

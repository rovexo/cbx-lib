<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdmindashboard */

// Severity-merged health items: critical (red, expanded), warnings (amber), tips (blue)
$healthItemCount = count($this->criticalIssues) + count($this->issues) + count($this->performanceTips);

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

<div <?php echo $this->getViewAttributes();?>
		data-configbox-version="<?php echo hsc($this->configboxVersion);?>"
		data-endpoint-url-dashboard-info="<?php echo hsc($this->urlEndPointDashboardInfo);?>">

	<?php // The licence notices (ConfigboxLicense, spec §10): first on the dashboard - a paused add-on or a preview's last days must not hide below the fold. ?>
	<?php echo ConfigboxLicense::renderNotices(ConfigboxLicense::getNotices('dashboard'));?>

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

	<?php echo $this->commerceHtml;?>

	<div class="row">

		<div class="col-lg-7">

			<?php // Your recommendations - the work the conversations with the AI assistant brought up. ?>
			<?php echo $this->recommendationsHtml;?>

			<?php if ($this->showAccountRequests) { ?>
			<!-- Account requests: who asked for a sales partner account or a company account and waits for a decision -->
			<div class="cb-dash-card cb-dash-requests<?php echo $this->accountRequestsTotal ? ' cb-dash-requests-waiting' : '';?>">
				<div class="cb-dash-card-header">
					<h2 class="cb-dash-card-title">
						<?php echo KText::_('COMMERCE2_TITLE_ACCOUNT_REQUESTS', 'Account requests');?>
						<?php if ($this->accountRequestsTotal) { ?><span class="badge text-bg-warning cb-dash-requests-count"><?php echo (int) $this->accountRequestsTotal;?></span><?php } ?>
					</h2>
					<a class="cb-dash-card-more" href="<?php echo $this->urlAccountRequests;?>"><?php echo KText::_('COMMERCE2_DASH_REQUESTS_ALL', 'All requests');?></a>
				</div>
				<?php if ($this->accountRequests) { ?>
					<table class="table cb-dash-orders cb-dash-requests-table">
						<thead>
							<tr>
								<th><?php echo KText::_('Name');?></th>
								<th><?php echo KText::_('COMMERCE2_DASH_REQUESTS_COMPANY', 'Company, as they told us');?></th>
								<th><?php echo KText::_('COMMERCE2_PARTNER_LABEL_REQUESTED_AT', 'Asked');?></th>
								<th></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ($this->accountRequests as $request) { ?>
								<tr class="cb-dash-request">
									<td><?php echo hsc($request->display_name);?></td>
									<td><?php echo hsc($request->company_name);?> <?php $requestTypeDefinition = ConfigboxCommerce2CustomerArea::getRequestTypeDefinition($request);?><span class="badge <?php echo $requestTypeDefinition['badgeClass'];?> cb-dash-request-type"><?php echo hsc($requestTypeDefinition['label']);?></span></td>
									<td class="cb-dash-orders-date"><?php echo hsc(KenedoTimeHelper::getFormatted($request->created_at, 'date'));?></td>
									<td class="text-end"><a class="btn btn-sm btn-outline-primary cb-dash-request-decide" href="<?php echo $this->urlAccountRequests;?>"><?php echo KText::_('COMMERCE2_DASH_REQUESTS_DECIDE', 'Decide');?></a></td>
								</tr>
							<?php } ?>
						</tbody>
					</table>
					<?php if ($this->accountRequestsTotal > count($this->accountRequests)) { ?>
						<div class="cb-dash-empty"><?php echo sprintf(KText::_('COMMERCE2_DASH_REQUESTS_MORE', 'and %s more'), (int) ($this->accountRequestsTotal - count($this->accountRequests)));?></div>
					<?php } ?>
				<?php } else { ?>
					<div class="cb-dash-empty"><?php echo KText::_('COMMERCE2_DASH_REQUESTS_EMPTY_ANY', 'Nobody is waiting for an account.');?></div>
				<?php } ?>
			</div>
			<?php } ?>

			<?php if ($this->commerceHtml === '') { ?>
			<!-- Recent orders of the classic checkout - where Commerce is off (with Commerce on, the Commerce panel above takes its place) -->
			<div class="cb-dash-card cb-dash-classic-orders">
				<div class="cb-dash-card-header">
					<h2 class="cb-dash-card-title"><?php echo KText::_('Recent orders');?></h2>
					<a class="cb-dash-card-more" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminorders');?>"><?php echo KText::_('All orders');?></a>
				</div>
				<?php if (count($this->recentOrders)) { ?>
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
				<?php } else { ?>
					<div class="cb-dash-empty"><?php echo KText::_('No orders yet. They show up here as they come in.');?></div>
				<?php } ?>
			</div>
			<?php } ?>

			<!-- Catalog snapshot -->
			<div class="cb-dash-card">
				<div class="cb-dash-card-header">
					<h2 class="cb-dash-card-title"><?php echo KText::_('Catalog');?></h2>
				</div>
				<div class="cb-dash-catalog">
					<a class="cb-dash-catalog-item" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminproducts');?>">
						<span class="cb-dash-catalog-count"><?php echo (int)$this->catalogCounts->products;?></span>
						<span class="cb-dash-catalog-label"><?php echo KText::_('Products');?></span>
					</a>
					<a class="cb-dash-catalog-item" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminproducts');?>">
						<span class="cb-dash-catalog-count"><?php echo (int)$this->catalogCounts->pages;?></span>
						<span class="cb-dash-catalog-label"><?php echo KText::_('Pages');?></span>
					</a>
					<a class="cb-dash-catalog-item" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminproducts');?>">
						<span class="cb-dash-catalog-count"><?php echo (int)$this->catalogCounts->questions;?></span>
						<span class="cb-dash-catalog-label"><?php echo KText::_('Questions');?></span>
					</a>
					<a class="cb-dash-catalog-item" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminproducts');?>">
						<span class="cb-dash-catalog-count"><?php echo (int)$this->catalogCounts->answers;?></span>
						<span class="cb-dash-catalog-label"><?php echo KText::_('Answers');?></span>
					</a>
					<a class="cb-dash-catalog-item" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=admincalculations');?>">
						<span class="cb-dash-catalog-count"><?php echo (int)$this->catalogCounts->calculations;?></span>
						<span class="cb-dash-catalog-label"><?php echo KText::_('Calculations');?></span>
					</a>
				</div>
			</div>

			<!-- News (filled by configbox/dashboard JS) -->
			<div class="cb-dash-card cb-dash-news" data-text-failed="<?php echo hsc(KText::_('DASHBOARD_NEWS_FAILED', 'The news cannot be loaded right now.'));?>" data-text-more="<?php echo hsc(KText::_('DASHBOARD_NEWS_SHOW_OLDER'));?>" data-text-less="<?php echo hsc(KText::_('DASHBOARD_NEWS_SHOW_FEWER'));?>">
				<div class="cb-dash-card-header">
					<h2 class="cb-dash-card-title"><?php echo KText::_('News');?></h2>
				</div>
				<div class="cb-dash-news-target"><i class="fa fa-spinner fa-spin" aria-hidden="true"></i> <?php echo KText::_('Loading');?></div>
			</div>

		</div>

		<div class="col-lg-5">

			<?php
			$setupOpenCount = count($this->setupChecks) - $this->setupChecksIgnored;
			?>
			<!-- Store setup: what the store should have set up (ConfigboxSetupChecks), Important first. Same item markup as Health. -->
			<div class="cb-dash-card cb-dash-setup" data-form-token="<?php echo hsc(ConfigboxFormTokenHelper::getToken());?>" data-text-show-ignored="<?php echo hsc(sprintf(KText::_('SETUP_CHECKS_SHOW_IGNORED', 'Show ignored (%s)'), (int) $this->setupChecksIgnored));?>" data-text-hide-ignored="<?php echo hsc(KText::_('SETUP_CHECKS_HIDE_IGNORED', 'Hide ignored'));?>" data-text-failed="<?php echo hsc(KText::_('SETUP_CHECK_FAILED', 'That did not work. Please try again.'));?>">
				<div class="cb-dash-card-header">
					<h2 class="cb-dash-card-title">
						<?php echo KText::_('SETUP_CHECKS_TITLE', 'Store setup');?>
						<?php if ($setupOpenCount) { ?><span class="badge text-bg-warning cb-dash-setup-count"><?php echo (int) $setupOpenCount;?></span><?php } ?>
					</h2>
					<?php if ($this->setupChecksIgnored) { ?>
						<button type="button" class="btn btn-link btn-sm cb-dash-card-more cb-dash-setup-toggle-ignored" aria-expanded="false"><?php echo hsc(sprintf(KText::_('SETUP_CHECKS_SHOW_IGNORED', 'Show ignored (%s)'), (int) $this->setupChecksIgnored));?></button>
					<?php } ?>
				</div>

				<?php if ($this->setupMayAct) { ?>
					<?php // The setup assistant (ConfigboxSetupAssistant): first time, or again for features the store takes up later. ?>
					<p class="cb-dash-setup-assistant">
						<a class="btn btn-sm <?php echo $this->setupAssistantChosen ? 'btn-outline-primary' : 'btn-primary';?>" href="<?php echo hsc($this->urlSetupAssistant);?>">
							<span class="fa fa-list-ol" aria-hidden="true"></span>
							<?php echo $this->setupAssistantChosen ? KText::_('SETUP_ASSISTANT_RUN_AGAIN', 'Run the setup assistant again') : KText::_('SETUP_ASSISTANT_RUN', 'Open the setup assistant');?>
						</a>
					</p>
				<?php } ?>

				<?php if ($setupOpenCount == 0) { ?>
					<div class="cb-dash-allclear cb-dash-setup-allclear"><span class="fa fa-check-circle" aria-hidden="true"></span> <?php echo KText::_('SETUP_CHECKS_ALL_DONE', 'Everything is set up.');?></div>
				<?php } ?>

				<?php if (count($this->setupChecks)) { ?>
					<ul class="cb-dash-issue-list cb-dash-setup-list">
						<?php foreach ($this->setupChecks as $check) {
							$isImportant = ($check->level === ConfigboxSetupChecks::LEVEL_IMPORTANT);
							$mayFix = ($check->fixTask === 'createPlatformGroups') ? $this->setupMayCreateGroups : $this->setupMayAct;
							?>
							<li class="cb-dash-issue cb-dash-toggle cb-dash-setup-item <?php echo $isImportant ? 'cb-dash-issue--warning' : 'cb-dash-issue--tip';?><?php echo $check->ignored ? ' cb-dash-setup-ignored' : '';?>" data-setup-check="<?php echo hsc($check->key);?>" data-setup-level="<?php echo hsc($check->level);?>">
								<?php $detailId = 'cb-dash-detail-'.spl_object_id($check); ?>
								<h3 class="cb-dash-issue-title cb-dash-toggle-handle">
									<span class="fa <?php echo $isImportant ? 'fa-exclamation-triangle' : 'fa-lightbulb';?>" aria-hidden="true"></span>
									<button type="button" class="cb-heading-toggle cb-dash-toggle-button cb-dash-setup-title" aria-expanded="false" aria-controls="<?php echo $detailId;?>"><?php echo hsc($check->title);?></button>
									<span class="badge <?php echo $isImportant ? 'text-bg-warning' : 'text-bg-info';?> cb-dash-setup-level"><?php echo $isImportant ? KText::_('SETUP_CHECK_LEVEL_IMPORTANT', 'Important') : KText::_('SETUP_CHECK_LEVEL_RECOMMENDED', 'Recommended');?></span>
									<?php if ($check->ignored) { ?><span class="badge text-bg-secondary cb-dash-setup-ignored-badge"><?php echo KText::_('SETUP_CHECK_IGNORED', 'Ignored');?></span><?php } ?>
									<?php if (!empty($check->skippedInAssistant)) { ?><span class="badge text-bg-secondary cb-dash-setup-skipped-badge"><?php echo KText::_('SETUP_CHECK_SKIPPED_IN_ASSISTANT', 'Skipped in the setup assistant');?></span><?php } ?>
								</h3>
								<div class="cb-dash-issue-details cb-dash-toggle-content" id="<?php echo $detailId;?>">
									<h4><?php echo KText::_('SETUP_CHECK_WHAT', 'What is wrong');?></h4>
									<div class="cb-dash-issue-problem"><?php echo hsc($check->problem);?></div>
									<?php if (!empty($check->problemItems)) { ?>
										<ul class="cb-dash-issue-items">
											<?php foreach ($check->problemItems as $itemKey => $problemItem) { ?>
												<li data-issue-item="<?php echo hsc($itemKey);?>"><strong><?php echo hsc($problemItem['label']);?></strong> - <?php echo hsc($problemItem['text']);?></li>
											<?php } ?>
										</ul>
									<?php } ?>
									<h4><?php echo KText::_('SETUP_CHECK_WHY', 'Why it matters');?></h4>
									<div class="cb-dash-setup-why"><?php echo hsc($check->why);?></div>
									<div class="cb-dash-setup-actions">
										<?php if ($check->fixTask !== '' && $mayFix) { ?>
											<button type="button" class="btn btn-sm btn-primary cb-dash-setup-fix" data-task="<?php echo hsc($check->fixTask);?>">
												<span class="cb-dash-setup-idle"><?php echo hsc($check->fixLabel);?></span>
												<span class="cb-dash-setup-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('SETUP_CHECK_WORKING', 'Working...');?></span>
											</button>
										<?php } elseif ($check->fixTask !== '' || ($check->fixLink === '' && $check->fixLabel !== '')) { ?>
											<p class="cb-dash-setup-nofix"><?php echo ($check->fixTask === 'createPlatformGroups') ? KText::_('SETUP_CHECK_GROUPS_SUPER_USER', 'Only a Super User can create user groups.') : KText::_('SETUP_CHECK_NOT_PERMITTED', 'Only somebody who may change the settings can do this.');?></p>
										<?php } ?>
										<?php if ($check->fixLink !== '') { ?>
											<a class="btn btn-sm btn-primary cb-dash-setup-link" href="<?php echo hsc($check->fixLink);?>"><?php echo hsc($check->fixLabel);?></a>
										<?php } ?>
										<?php if ($this->setupMayAct && !empty($check->step) && isset($this->setupAssistantSteps[$check->step])) { ?>
											<a class="btn btn-sm btn-outline-primary cb-dash-setup-assistant-step" href="<?php echo hsc(ConfigboxViewAdminsetupassistant::getStepUrl($check->step));?>"><?php echo KText::_('SETUP_CHECK_OPEN_IN_ASSISTANT', 'Set it up in the assistant');?></a>
										<?php } ?>
										<?php if ($this->setupMayAct) { ?>
											<button type="button" class="btn btn-sm btn-outline-secondary cb-dash-setup-ignore" data-ignored="<?php echo $check->ignored ? '0' : '1';?>"><?php echo $check->ignored ? KText::_('SETUP_CHECK_UNIGNORE', 'Show it again') : KText::_('SETUP_CHECK_IGNORE', 'Ignore');?></button>
										<?php } ?>
									</div>
									<div class="cb-dash-setup-error text-danger" role="alert"></div>
								</div>
							</li>
						<?php } ?>
					</ul>
				<?php } ?>
			</div>

			<!-- Health: critical issues, warnings and suggestions in one triaged list -->
			<div class="cb-dash-card">
				<div class="cb-dash-card-header">
					<h2 class="cb-dash-card-title"><?php echo KText::_('Health');?></h2>
				</div>

				<?php if ($healthItemCount == 0) { ?>
					<div class="cb-dash-allclear"><span class="fa fa-check-circle" aria-hidden="true"></span> <?php echo KText::_('All checks passed.');?></div>
				<?php } else { ?>

					<ul class="cb-dash-issue-list">

						<?php foreach ($this->criticalIssues as $issue) { ?>
							<li class="cb-dash-issue cb-dash-issue--critical">
								<h3 class="cb-dash-issue-title"><span class="fa fa-exclamation-circle" aria-hidden="true"></span><?php echo hsc($issue->title);?></h3>
								<div class="cb-dash-issue-details">
									<h4><?php echo KText::_('Problem');?></h4>
									<div class="cb-dash-issue-problem"><?php echo $issue->problem;?></div>
									<h4><?php echo KText::_('Solution');?></h4>
									<div class="cb-dash-issue-solution"><?php echo $issue->solution;?></div>
									<h4><?php echo KText::_('Who can fix it');?></h4>
									<div class="cb-dash-issue-access"><?php echo hsc($issue->access);?></div>
									<?php if (!empty($issue->isStructureFail)) { ?>
										<a class="btn btn-sm btn-primary trigger-remove-file-structure-warning"><?php echo KText::_('Is fixed');?></a>
									<?php } ?>
								</div>
							</li>
						<?php } ?>

						<?php foreach ($this->issues as $issue) { ?>
							<li class="cb-dash-issue cb-dash-issue--warning cb-dash-toggle"<?php echo !empty($issue->key) ? ' data-issue="'.hsc($issue->key).'"' : '';?>>
								<?php $detailId = 'cb-dash-detail-'.spl_object_id($issue); ?>
								<h3 class="cb-dash-issue-title cb-dash-toggle-handle"><span class="fa fa-exclamation-triangle" aria-hidden="true"></span><button type="button" class="cb-heading-toggle cb-dash-toggle-button" aria-expanded="false" aria-controls="<?php echo $detailId;?>"><?php echo hsc($issue->title);?></button></h3>
								<div class="cb-dash-issue-details cb-dash-toggle-content" id="<?php echo $detailId;?>">
									<h4><?php echo KText::_('Problem');?></h4>
									<div class="cb-dash-issue-problem"><?php echo hsc($issue->problem);?></div>
									<?php if (!empty($issue->problemItems)) { ?>
										<ul class="cb-dash-issue-items">
											<?php foreach ($issue->problemItems as $itemKey => $item) { ?>
												<li data-issue-item="<?php echo hsc($itemKey);?>"><strong><?php echo hsc($item['label']);?></strong> - <?php echo hsc($item['text']);?></li>
											<?php } ?>
										</ul>
									<?php } ?>
									<h4><?php echo KText::_('Solution');?></h4>
									<div class="cb-dash-issue-solution"><?php echo hsc($issue->solution);?></div>
									<h4><?php echo KText::_('Who can fix it');?></h4>
									<div class="cb-dash-issue-access"><?php echo hsc($issue->access);?></div>
									<?php if (!empty($issue->fixLink)) { ?>
										<a class="btn btn-sm btn-primary" href="<?php echo $issue->fixLink;?>"><?php echo hsc($issue->fixLabel);?></a>
									<?php } ?>
								</div>
							</li>
						<?php } ?>

						<?php foreach ($this->performanceTips as $tip) { ?>
							<li class="cb-dash-issue cb-dash-issue--tip cb-dash-toggle">
								<?php $detailId = 'cb-dash-detail-'.spl_object_id($tip); ?>
								<h3 class="cb-dash-issue-title cb-dash-toggle-handle"><span class="fa fa-lightbulb" aria-hidden="true"></span><button type="button" class="cb-heading-toggle cb-dash-toggle-button" aria-expanded="false" aria-controls="<?php echo $detailId;?>"><?php echo hsc($tip->title);?></button></h3>
								<div class="cb-dash-issue-details cb-dash-toggle-content" id="<?php echo $detailId;?>">
									<h4><?php echo KText::_('Prospect');?></h4>
									<div class="cb-dash-tip-prospect"><?php echo hsc($tip->prospect);?></div>
									<h4><?php echo KText::_('Solution');?></h4>
									<div class="cb-dash-tip-solution"><?php echo hsc($tip->solution);?></div>
									<h4><?php echo KText::_('Who can set it up');?></h4>
									<div class="cb-dash-tip-access"><?php echo hsc($tip->access);?></div>
								</div>
							</li>
						<?php } ?>

					</ul>

				<?php } ?>
			</div>

			<!-- System: version/update (filled by JS), license (filled by JS), server meters -->
			<div class="cb-dash-card">
				<div class="cb-dash-card-header">
					<h2 class="cb-dash-card-title"><?php echo KText::_('System');?></h2>
				</div>

				<div class="cb-dash-update">
					<p class="cb-dash-update-checking"><i class="fa fa-spinner fa-spin" aria-hidden="true"></i> <span class="text"><?php echo KText::_('Checking for updates');?></span></p>
					<p class="cb-dash-update-patchlevel"><span class="fa fa-exclamation-triangle" aria-hidden="true"></span> <?php echo KText::sprintf('A minor update to version %s was released. Currently installed version is %s.','<span class="cb-dash-version-patchlevel"></span>', hsc($this->configboxVersion));?> <a class="kenedo-new-tab cb-dash-update-link"><?php echo KText::_('Update');?></a></p>
					<p class="cb-dash-update-major"><span class="fa fa-exclamation-triangle" aria-hidden="true"></span> <?php echo KText::sprintf('A major update to version %s was released. Currently installed version is %s.','<span class="cb-dash-version-major"></span>', hsc($this->configboxVersion))?> <a class="kenedo-new-tab cb-dash-update-link"><?php echo KText::_('Update');?></a></p>
					<p class="cb-dash-update-none"><span class="fa fa-check-circle" aria-hidden="true"></span> <?php echo KText::sprintf('You are using the latest version of CBX');?> (<?php echo hsc($this->configboxVersion);?>).</p>
				</div>

				<?php // The licence card: rendered here from the stored entitlement (ConfigboxLicense) - no call to the licence server from the page. ?>
				<?php if ($this->licenseKey || ConfigboxLicense::isEnforced()) { ?>
					<div class="cb-dash-license">
						<div class="cb-dash-license-key">
							<span class="key"><?php echo KText::_('DASHBOARD_LICENSE_LICENSE_KEY');?></span>
							<span class="value"><?php echo $this->licenseKey ? hsc("\u{2027}\u{2027}\u{2027}\u{2027}".KenedoPropertySecret::getEnding((string) $this->licenseKey)) : '-';?></span>
						</div>
						<div class="cb-dash-license-summary">
							<span class="badge <?php echo hsc(ConfigboxViewAdminLicense::getStateBadge(ConfigboxLicense::getState()));?> cb-dash-license-state"><?php echo hsc(ConfigboxViewAdminLicense::getStateLabel(ConfigboxLicense::getState()));?></span>
							<span class="badge text-bg-secondary cb-dash-license-role"><?php echo hsc(ConfigboxViewAdminLicense::getDomainRoleLabel(ConfigboxLicense::getDomainRole()));?></span>
							<a class="cb-dash-license-link" href="<?php echo hsc(ConfigboxLicense::getLicenceScreenLink());?>"><?php echo KText::_('LICENCE_OPEN_SCREEN', 'Licence and add-ons');?></a>
						</div>
					</div>
				<?php } ?>

				<?php if (count($this->currentStats)) { ?>
					<div class="cb-dash-meters">
						<?php foreach ($this->currentStats as $stat) {
							$level = ($stat->percentageUsed >= 90) ? 'high' : (($stat->percentageUsed >= 70) ? 'mid' : 'low');
							?>
							<div class="cb-dash-meter">
								<div class="cb-dash-meter-header">
									<span class="cb-dash-meter-title"><?php echo hsc($stat->title);?></span>
									<span class="cb-dash-meter-figures"><?php echo KText::sprintf('%s%s of %s%s (%s%%)', $stat->used, $stat->unit, $stat->total, $stat->unit, $stat->percentageUsed);?></span>
								</div>
								<div class="cb-dash-meter-track">
									<div class="cb-dash-meter-fill cb-dash-meter-fill--<?php echo $level;?>" style="width:<?php echo min(100, max(0, (float)$stat->percentageUsed));?>%"></div>
								</div>
							</div>
						<?php } ?>
					</div>
				<?php } ?>

				<div class="cb-dash-system-links">
					<a class="kenedo-new-tab" href="https://docs.cbx-configurator.com"><span class="fa fa-book" aria-hidden="true"></span> <?php echo KText::_('Online Manual');?></a>
				</div>

			</div>

		</div>

	</div>

	<?php if ($this->showProductTour) { ?>
		<div class="cb-dash-product-tour">
			<?php echo $this->tourHtml;?>
		</div>
	<?php } ?>

</div>

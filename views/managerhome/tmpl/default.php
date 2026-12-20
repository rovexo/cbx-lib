<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewManagerhome */

$statusBadges = array('approved' => 'success', 'suspended' => 'warning');
?>
<div <?php echo $this->getViewAttributes();?>>

	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo hsc($this->getPageTitle());?></h1>
	</div>

	<?php if (!$this->manager) { ?>

		<div class="alert alert-warning cb-manager-home-unlinked">
			<?php if ($this->isRestricted) { ?>
				<?php echo KText::_('COMMERCE2_MANAGER_HOME_UNLINKED', 'Your user account is set up for a regional sales manager, but it is not linked to a regional sales manager yet - so there are no sales partners to show. Ask an administrator to choose your user account on your record under Commerce, Regional sales managers.');?>
			<?php } else { ?>
				<?php echo KText::_('COMMERCE2_MANAGER_HOME_UNLINKED_ADMIN', 'Your user account is not linked to a regional sales manager. This page shows the sales partners of the manager whose record names your user account.');?>
				<a class="alert-link ajax-target-link cb-manager-home-managers" href="<?php echo $this->urlManagers;?>"><?php echo KText::_('COMMERCE2_TITLE_REGIONAL_SALES_MANAGERS', 'Regional sales managers');?></a>
			<?php } ?>
		</div>

	<?php } else { ?>

		<p class="text-body-secondary cb-manager-home-intro">
			<?php echo hsc(sprintf(KText::_('COMMERCE2_MANAGER_HOME_INTRO', 'You are signed in as %s. These are the sales partners you look after, and what waits for you.'), $this->manager->display_name));?>
			<?php if ($this->isRestricted) { ?>
				<?php echo KText::_('COMMERCE2_MANAGER_HOME_INTRO_SCOPE', 'Quotes, orders, companies and customers show your sales partners only.');?>
			<?php } ?>
		</p>

		<div class="cb-dash-card cb-manager-home-figures">
			<div class="cb-dash-kpis">

				<div class="cb-dash-kpi cb-manager-home-kpi-partners">
					<div class="cb-dash-kpi-label"><?php echo KText::_('COMMERCE2_MANAGER_HOME_KPI_PARTNERS', 'Sales partners');?></div>
					<div class="cb-dash-kpi-value"><?php echo count($this->partners);?></div>
					<div class="cb-dash-kpi-note"><a class="ajax-target-link" href="<?php echo $this->urlCompanies;?>"><?php echo KText::_('COMMERCE2_MANAGER_HOME_OPEN_COMPANIES', 'Open the companies');?></a></div>
				</div>

				<?php if ($this->showRequests) { ?>
				<div class="cb-dash-kpi cb-manager-home-kpi-requests">
					<div class="cb-dash-kpi-label"><?php echo KText::_('COMMERCE2_MANAGER_HOME_KPI_REQUESTS', 'Account requests waiting');?></div>
					<div class="cb-dash-kpi-value"><?php echo count($this->requests);?></div>
					<div class="cb-dash-kpi-note"><a class="ajax-target-link" href="<?php echo $this->urlRequests;?>"><?php echo KText::_('COMMERCE2_REQUESTS_OPEN', 'Show the requests');?></a></div>
				</div>
				<?php } ?>

				<div class="cb-dash-kpi cb-manager-home-kpi-quotes">
					<div class="cb-dash-kpi-label"><?php echo KText::_('COMMERCE2_MANAGER_HOME_KPI_QUOTES', 'Quotes waiting for prices');?></div>
					<div class="cb-dash-kpi-value"><?php echo (int) $this->waitingQuotesTotal;?></div>
					<div class="cb-dash-kpi-note"><a class="ajax-target-link" href="<?php echo $this->urlQuotes;?>"><?php echo KText::_('COMMERCE2_MANAGER_HOME_OPEN_QUOTES', 'Open the quotes');?></a></div>
				</div>

				<div class="cb-dash-kpi cb-manager-home-kpi-orders">
					<div class="cb-dash-kpi-label"><?php echo KText::_('COMMERCE2_MANAGER_HOME_KPI_ORDERS', 'Orders in the last 30 days');?></div>
					<div class="cb-dash-kpi-value"><?php echo (int) $this->ordersLast30;?></div>
					<div class="cb-dash-kpi-note"><?php echo hsc(sprintf(KText::_('COMMERCE2_MANAGER_HOME_ORDERS_NET', '%s net'), ConfigboxCurrencyHelper::getFormattedIn($this->ordersNetLast30, $this->currency)));?> · <a class="ajax-target-link" href="<?php echo $this->urlOrders;?>"><?php echo KText::_('COMMERCE2_MANAGER_HOME_OPEN_ORDERS', 'Open the orders');?></a></div>
				</div>

			</div>
		</div>

		<?php echo $this->commerceHtml;?>

		<?php echo $this->recommendationsHtml;?>

		<div class="cb-dash-card cb-manager-home-partners">
			<div class="cb-dash-card-header">
				<h2 class="cb-dash-card-title"><?php echo KText::_('COMMERCE2_MANAGER_HOME_PARTNERS_TITLE', 'Your sales partners');?></h2>
				<a class="cb-dash-card-more ajax-target-link" href="<?php echo $this->urlCompanies;?>"><?php echo KText::_('COMMERCE2_MANAGER_HOME_OPEN_COMPANIES', 'Open the companies');?></a>
			</div>
			<?php if ($this->partners) { ?>
				<table class="table cb-dash-orders cb-manager-home-partners-table">
					<thead>
						<tr>
							<th><?php echo KText::_('COMMERCE2_PARTNER_FIELD_COMPANY', 'Company name');?></th>
							<th><?php echo KText::_('Status');?></th>
							<th><?php echo KText::_('COMMERCE2_PARTNER_GROUP_TERRITORIES', 'Sales territories');?></th>
							<th class="text-end"><?php echo KText::_('COMMERCE2_PARTNER_LABEL_CUSTOMERS', 'Customers');?></th>
							<th class="text-end"><?php echo KText::_('COMMERCE2_MENU_QUOTES');?></th>
							<th class="text-end"><?php echo KText::_('COMMERCE2_MENU_ORDERS');?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($this->partners as $partner) { ?>
							<tr class="cb-manager-home-partner" data-partner-id="<?php echo (int) $partner->id;?>">
								<td>
									<a class="ajax-target-link cb-manager-home-partner-link" href="<?php echo $partner->url;?>"><?php echo hsc($partner->company_name);?></a>
									<?php if (trim((string) $partner->partner_code) !== '') { ?><span class="text-body-secondary small"> · <?php echo hsc($partner->partner_code);?></span><?php } ?>
								</td>
								<td><span class="badge text-bg-<?php echo isset($statusBadges[$partner->status]) ? $statusBadges[$partner->status] : 'secondary';?>"><?php echo hsc($partner->statusLabel);?></span></td>
								<td class="small"><?php echo $partner->territories ? hsc(implode(' · ', $partner->territories)) : '<span class="text-body-secondary">—</span>';?></td>
								<td class="text-end"><?php echo (int) $partner->customers;?></td>
								<td class="text-end">
									<?php echo (int) $partner->quotes;?>
									<?php if ((int) $partner->waiting) { ?><span class="badge text-bg-warning cb-manager-home-partner-waiting" title="<?php echo hsc(KText::_('COMMERCE2_QUOTE_STATUS_REQUESTED', 'Price requested'));?>"><?php echo (int) $partner->waiting;?></span><?php } ?>
								</td>
								<td class="text-end"><?php echo (int) $partner->orders;?></td>
							</tr>
						<?php } ?>
					</tbody>
				</table>
			<?php } else { ?>
				<div class="cb-dash-empty cb-manager-home-no-partners"><?php echo KText::_('COMMERCE2_MANAGER_HOME_NO_PARTNERS', 'No sales partner is assigned to you yet. An administrator chooses you as regional sales manager on a company.');?></div>
			<?php } ?>
		</div>

		<div class="row">

			<?php if ($this->showRequests) { ?>
			<div class="col-lg-6">
				<div class="cb-dash-card cb-dash-requests cb-manager-home-requests<?php echo $this->requests ? ' cb-dash-requests-waiting' : '';?>">
					<div class="cb-dash-card-header">
						<h2 class="cb-dash-card-title">
							<?php echo KText::_('COMMERCE2_MANAGER_HOME_REQUESTS_TITLE', 'Account requests from your territories');?>
							<?php if ($this->requests) { ?><span class="badge text-bg-warning cb-dash-requests-count"><?php echo count($this->requests);?></span><?php } ?>
						</h2>
						<a class="cb-dash-card-more ajax-target-link" href="<?php echo $this->urlRequests;?>"><?php echo KText::_('COMMERCE2_DASH_REQUESTS_ALL', 'All requests');?></a>
					</div>
					<?php if ($this->requests) { ?>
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
								<?php foreach ($this->requests as $request) { ?>
									<tr class="cb-dash-request">
										<td>
											<?php echo hsc($request->display_name);?>
											<?php if (!empty($request->request_type) && $request->request_type === ConfigboxAgentAccess::REQUEST_TYPE) { ?>
												<span class="badge text-bg-warning cb-dash-request-agent"><?php echo KText::_('AGENT_REQUESTS_TITLE', 'AI agent use');?></span>
											<?php } ?>
										</td>
										<td><?php echo hsc($request->company_name);?></td>
										<td class="cb-dash-orders-date"><?php echo hsc($request->requested_at ? KenedoTimeHelper::getFormatted($request->requested_at, 'date') : '');?></td>
										<td class="text-end"><a class="btn btn-sm btn-outline-primary ajax-target-link cb-dash-request-decide" href="<?php echo (!empty($request->request_type) && $request->request_type === ConfigboxAgentAccess::REQUEST_TYPE) ? KLink::getRoute(ConfigboxViewCompanies::getRequestsLink().'&request_type='.ConfigboxAgentAccess::REQUEST_TYPE, false) : $this->urlRequests;?>"><?php echo KText::_('COMMERCE2_DASH_REQUESTS_DECIDE', 'Decide');?></a></td>
									</tr>
								<?php } ?>
							</tbody>
						</table>
					<?php } else { ?>
						<div class="cb-dash-empty"><?php echo KText::_('COMMERCE2_MANAGER_HOME_REQUESTS_EMPTY', 'Nobody from your territories is waiting for a sales partner account.');?></div>
					<?php } ?>
				</div>
			</div>
			<?php } ?>

			<div class="<?php echo $this->showRequests ? 'col-lg-6' : 'col-12';?>">
				<div class="cb-dash-card cb-manager-home-quotes">
					<div class="cb-dash-card-header">
						<h2 class="cb-dash-card-title">
							<?php echo KText::_('COMMERCE2_MANAGER_HOME_KPI_QUOTES', 'Quotes waiting for prices');?>
							<?php if ($this->waitingQuotesTotal) { ?><span class="badge text-bg-warning cb-manager-home-quotes-count"><?php echo (int) $this->waitingQuotesTotal;?></span><?php } ?>
						</h2>
						<a class="cb-dash-card-more ajax-target-link" href="<?php echo $this->urlQuotes;?>"><?php echo KText::_('COMMERCE2_MANAGER_HOME_OPEN_QUOTES', 'Open the quotes');?></a>
					</div>
					<?php if ($this->waitingQuotes) { ?>
						<table class="table cb-dash-orders cb-manager-home-quotes-table">
							<thead>
								<tr>
									<th><?php echo KText::_('COMMERCE2_MANAGER_HOME_QUOTE', 'Quote');?></th>
									<th><?php echo KText::_('COMMERCE2_LABEL_SALES_PARTNER', 'Sales partner');?></th>
									<th><?php echo KText::_('Customer');?></th>
									<th><?php echo KText::_('Date');?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ($this->waitingQuotes as $quote) { ?>
									<tr class="cb-manager-home-quote">
										<td><a class="ajax-target-link" href="<?php echo $quote->url;?>"><?php echo hsc(trim((string) $quote->quote_number) !== '' ? $quote->quote_number : '#'.(int) $quote->id);?></a></td>
										<td><?php echo hsc($quote->partner_name);?></td>
										<td><?php echo hsc($quote->customer_name);?></td>
										<td class="cb-dash-orders-date"><?php echo hsc($quote->created_at ? KenedoTimeHelper::getFormatted($quote->created_at, 'date') : '');?></td>
									</tr>
								<?php } ?>
							</tbody>
						</table>
						<?php if ($this->waitingQuotesTotal > count($this->waitingQuotes)) { ?>
							<div class="cb-dash-empty"><?php echo sprintf(KText::_('COMMERCE2_DASH_REQUESTS_MORE', 'and %s more'), (int) ($this->waitingQuotesTotal - count($this->waitingQuotes)));?></div>
						<?php } ?>
					<?php } else { ?>
						<div class="cb-dash-empty"><?php echo KText::_('COMMERCE2_MANAGER_HOME_QUOTES_EMPTY', 'No quote of your sales partners is waiting for prices.');?></div>
					<?php } ?>
				</div>
			</div>

		</div>

	<?php } ?>

</div>

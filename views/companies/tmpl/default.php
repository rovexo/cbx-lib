<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCompanies */

// Approvals where the partners are worked. Only on the full listing - a filtered or paged reload of
// the list replaces the list, not this.
if ($this->urlDecide && $this->queueOpen) {

	?>
	<?php if (!$this->onlyRequests) { ?>

	<div class="cb-companies-head mb-3">

		<div class="d-flex flex-wrap align-items-center gap-2 mb-2">
			<span class="small text-body-secondary cb-sales-partner-counts flex-grow-1">
				<?php echo hsc($this->getCountText('sales_partner'));?>
				· <?php echo hsc($this->getCountText('direct_customer'));?>
				· <?php echo hsc($this->getCountText('suspended'));?>
				· <?php echo hsc($this->getCountText('rejected'));?>
			</span>
			<a class="btn btn-sm btn-outline-secondary ajax-target-link cb-sales-partner-map-link" href="<?php echo $this->urlMap;?>"><?php echo KText::_('COMMERCE2_PARTNER_MAP_LINK', 'Map');?></a>
			<?php if ($this->urlMine) { ?>
				<a class="btn btn-sm btn-outline-secondary ajax-target-link cb-sales-partner-mine-link" href="<?php echo $this->urlMine;?>"><?php echo KText::_('COMMERCE2_MANAGER_HOME_TITLE', 'My sales partners');?></a>
			<?php } ?>
			<?php if (!$this->isRestricted) { ?>
			<a class="btn btn-sm btn-outline-secondary ajax-target-link cb-sales-partner-managers-link" href="<?php echo $this->urlManagers;?>"><?php echo KText::_('COMMERCE2_TITLE_REGIONAL_SALES_MANAGERS', 'Regional sales managers');?></a>
			<?php } ?>
			<?php if (ConfigboxBackOfficePermissions::canEditSettings()) { ?>
			<a class="btn btn-sm btn-outline-secondary ajax-target-link cb-sales-partner-settings-link" href="<?php echo $this->urlSettings;?>"><?php echo KText::_('COMMERCE2_PARTNER_SETTINGS_LINK', 'Settings');?></a>
			<?php } ?>
		</div>

		<?php if ($this->pending) { ?>
			<div class="alert alert-warning d-flex flex-wrap align-items-center gap-2 py-2 cb-requests-waiting">
				<span class="flex-grow-1">
					<?php echo (count($this->pending) === 1) ? KText::_('COMMERCE2_REQUESTS_WAITING_ONE_REQUEST', 'One request waits for your decision.') : sprintf(KText::_('COMMERCE2_REQUESTS_WAITING_MANY_REQUESTS', '%s requests wait for your decision.'), count($this->pending));?>
				</span>
				<a class="btn btn-sm btn-primary ajax-target-link cb-requests-open" href="<?php echo $this->urlRequests;?>"><?php echo KText::_('COMMERCE2_REQUESTS_OPEN', 'Show the requests');?></a>
			</div>
		<?php } ?>

		<?php if ($this->withoutManager > 0) { ?>
			<div class="alert alert-warning py-2 small cb-partners-without-manager">
				<?php echo sprintf(KText::_('COMMERCE2_PARTNER_WITHOUT_MANAGER', 'Active sales partners without a regional sales manager: %s. Open them from the list below and choose one.'), (int) $this->withoutManager);?>
			</div>
		<?php } ?>

	</div>

	<?php } else { ?>

	<div <?php echo $this->getViewAttributes();?>>
	<div class="cb-sales-partner-approvals mb-3">

		<?php // The screen's bar, as every list has it: title, then the buttons. ?>
		<div class="cb-toolbar">
			<h1 class="cb-title">
				<?php echo KText::_('COMMERCE2_TITLE_ACCOUNT_REQUESTS', 'Account requests');?>
				<span class="badge align-middle text-bg-warning cb-approvals-count<?php echo $this->pending ? '' : ' d-none';?>"><?php echo count($this->pending);?></span>
			</h1>
			<div class="cb-task-buttons">
				<a class="btn btn-outline-secondary ajax-target-link cb-requests-to-companies" href="<?php echo $this->urlCompanies;?>"><?php echo KText::_('COMMERCE2_REQUESTS_TO_COMPANIES', 'All companies');?></a>
				<?php if (ConfigboxBackOfficePermissions::canEditSettings()) { ?>
				<a class="btn btn-outline-secondary ajax-target-link cb-sales-partner-settings-link" href="<?php echo $this->urlSettings;?>"><?php echo KText::_('COMMERCE2_PARTNER_SETTINGS_LINK', 'Settings');?></a>
				<?php } ?>
			</div>
		</div>

		<p class="text-body-secondary cb-requests-intro"><?php echo KText::_('COMMERCE2_REQUESTS_INTRO_BOTH', 'People who asked for an account in your shop - a sales partner account to sell with, or a company account to buy with. Approve each of them for one of your companies, or create the company from what they told you.');?></p>

		<?php // One list for both kinds of request; the buttons narrow it to one. ?>
		<div class="btn-group btn-group-sm mb-3 cb-requests-type-filter" role="group" aria-label="<?php echo hsc(KText::_('COMMERCE2_REQUEST_TYPE_FILTER', 'Kind of request'));?>">
			<?php foreach ($this->typeFilters as $filter) { ?>
				<a class="btn btn-outline-secondary<?php echo $filter['active'] ? ' active' : '';?> ajax-target-link cb-requests-type" data-request-type="<?php echo hsc($filter['type']);?>" href="<?php echo $filter['url'];?>"<?php echo $filter['active'] ? ' aria-current="true"' : '';?>>
					<?php echo hsc($filter['label']);?> <span class="badge text-bg-secondary cb-requests-type-count"><?php echo (int) $filter['count'];?></span>
				</a>
			<?php } ?>
		</div>
		<?php // The pending ones are counted on the buttons above; the declined ones only here. ?>
		<?php if (!empty($this->counts['rejected'])) { ?>
			<p class="text-body-secondary cb-requests-declined-count"><?php echo hsc($this->getCountText('rejected'));?></p>
		<?php } ?>

		<?php if (!$this->hasNotifyAddresses && ConfigboxBackOfficePermissions::canEditSettings()) { ?>
			<div class="alert alert-warning d-flex flex-wrap align-items-center gap-2 py-2 cb-requests-nobody-notified">
				<span class="flex-grow-1"><?php echo KText::_('COMMERCE2_REQUESTS_NOBODY_NOTIFIED', 'Nobody is notified by e-mail when a request comes in. Enter the recipients in Settings, under Sales partners, in the field Who is notified about a new request.');?></span>
				<a class="alert-link text-nowrap ajax-target-link cb-requests-notify-settings" href="<?php echo $this->urlSettings;?>"><?php echo KText::_('COMMERCE2_REQUESTS_OPEN_SETTINGS', 'Open the settings');?></a>
			</div>
		<?php } ?>

		<?php if (!$this->pending) { ?>
			<div class="card cb-approvals-empty">
				<div class="card-body text-body-secondary">
					<?php
					$typeRegistry = ConfigboxCommerce2CustomerArea::getRequestTypeRegistry();
					echo isset($typeRegistry[$this->requestType])
						? $typeRegistry[$this->requestType]['emptyText']
						: KText::_('COMMERCE2_REQUESTS_EMPTY', 'Nobody is waiting for an account. New requests show up here.');?>
				</div>
			</div>
		<?php } ?>

		<div class="row g-3">
			<?php foreach ($this->pending as $employee) {
				// The closest of the store's companies is the likely answer; none alike means a new one.
				$suggestedId = $employee->similar ? (int) $employee->similar[0]->id : 0;

				// Each kind of request brings its own card (the registry names it; partnerrequest for the
				// sales partner's).
				$typeDefinition = ConfigboxCommerce2CustomerArea::getRequestTypeDefinition($employee);
				$this->request = $employee;
				$this->requestSuggestedCompanyId = $suggestedId;
				$this->renderView(($typeDefinition['card'] !== '') ? $typeDefinition['card'] : 'partnerrequest');
				?>
			<?php } ?>
		</div>

		<?php // The cards' behaviour - what each button needs, the busy state - is configbox/accountRequests. ?>

	</div>
	</div>

	<?php } ?>
<?php }
elseif (ConfigboxViewCompanies::showsRequests()) { ?>
	<div class="alert alert-info cb-requests-off"><?php echo hsc(KText::_('COMMERCE2_REQUESTS_OFF', 'There are no account requests: sales partners are switched off, and company accounts are open to everyone. Change either in Settings.'));?></div>
<?php }

// The requests have the screen to themselves; the companies are the list.
if (ConfigboxViewCompanies::showsRequests()) {
	return;
}

require(KPATH_LISTING_TMPL);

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

	<?php $this->renderView('requests');?>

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

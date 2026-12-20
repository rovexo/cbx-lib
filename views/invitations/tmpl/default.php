<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewInvitations */
?>
<div <?php echo $this->getViewAttributes();?>>
<div class="cb-invitations" data-texts="<?php echo hsc(json_encode($this->getTexts(), JSON_UNESCAPED_UNICODE));?>">

	<?php // The screen's bar, as every list has it: title, then the buttons. ?>
	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo hsc($this->getPageTitle());?></h1>
		<div class="cb-task-buttons">
			<?php if (ConfigboxCommerce2ManagerScope::may('invite')) { ?>
			<button type="button" class="btn btn-primary cb-invite-open"><?php echo KText::_('INVITATION_FORM_TITLE', 'Invite someone');?></button>
			<?php } else { ?>
			<span class="small text-body-secondary align-self-center cb-invite-locked"><?php echo KText::_('INVITATION_LOCKED', 'Invitations are sent by the administration of your store.');?></span>
			<?php } ?>
			<?php if (ConfigboxCommerce2Partner::isEnabled()) { ?>
				<a class="btn btn-outline-secondary ajax-target-link cb-invitations-to-requests" href="<?php echo $this->urlRequests;?>"><?php echo KText::_('COMMERCE2_TITLE_ACCOUNT_REQUESTS', 'Account requests');?></a>
			<?php } ?>
			<a class="btn btn-outline-secondary ajax-target-link cb-invitations-to-companies" href="<?php echo $this->urlCompanies;?>"><?php echo KText::_('COMMERCE2_REQUESTS_TO_COMPANIES', 'All companies');?></a>
			<?php if (ConfigboxBackOfficePermissions::canEditSettings()) { ?>
				<a class="btn btn-outline-secondary ajax-target-link cb-invitations-settings" href="<?php echo $this->urlSettings;?>"><?php echo KText::_('COMMERCE2_PARTNER_SETTINGS_LINK', 'Settings');?></a>
			<?php } ?>
		</div>
	</div>

	<p class="text-body-secondary cb-invitations-intro">
		<?php echo $this->hostSetsPassword
			? KText::_('INVITATION_INTRO_HOST', 'Invite the employees of your sales partners and your direct customers to an account. They get an e-mail with a link that works once; after confirming, a second e-mail lets them choose their password.')
			: KText::_('INVITATION_INTRO', 'Invite the employees of your sales partners and your direct customers to an account. They get an e-mail with a link that works once, choose their password, and are signed in.');?>
		<?php echo sprintf(KText::_('INVITATION_INTRO_VALIDITY', 'A link works for %s days.'), (int) $this->validityDays);?>
	</p>

	<div class="alert py-2 px-3 cb-invitations-message" role="status" aria-live="polite" hidden></div>

	<form class="row g-2 align-items-end mb-3 cb-invitations-filters" method="post" action="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=invitations', false));?>" role="search">
		<div class="col-sm-auto">
			<label class="form-label mb-1" for="cb-invitations-filter-status"><?php echo KText::_('Status');?></label>
			<select class="form-select" id="cb-invitations-filter-status" name="filter_status">
				<option value=""><?php echo KText::_('INVITATION_FILTER_ALL_STATUSES', 'Every status');?></option>
				<?php foreach ($this->statuses as $status => $label) { ?>
					<option value="<?php echo hsc($status);?>"<?php echo ($this->filters['status'] === $status) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
				<?php } ?>
			</select>
		</div>
		<div class="col-sm-auto">
			<label class="form-label mb-1" for="cb-invitations-filter-kind"><?php echo KText::_('INVITATION_FILTER_KIND', 'Invited as');?></label>
			<select class="form-select" id="cb-invitations-filter-kind" name="filter_kind">
				<option value=""><?php echo KText::_('INVITATION_FILTER_ALL_KINDS', 'Everybody');?></option>
				<?php foreach ($this->kinds as $kind => $label) { ?>
					<option value="<?php echo hsc($kind);?>"<?php echo ($this->filters['kind'] === $kind) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
				<?php } ?>
			</select>
		</div>
		<div class="col-sm">
			<label class="form-label mb-1" for="cb-invitations-filter-search"><?php echo KText::_('INVITATION_FILTER_SEARCH', 'Name or e-mail address');?></label>
			<input class="form-control" type="search" id="cb-invitations-filter-search" name="filter_search" value="<?php echo hsc($this->filters['search']);?>" />
		</div>
	</form>

	<div class="cb-invitations-list">
		<?php $this->renderView('list');?>
	</div>

</div>
</div>

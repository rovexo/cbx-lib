<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdminsetupassistant */

// The groups step: the accounts the group backfill could not place, with what helps decide, and the
// shortcut that puts the ticked ones into a group of the store (configbox/setupAssistant, assignAccounts).
$setupGroups = array_filter($this->websiteGroupChoices, function ($choice) { return $choice['setupRole'] !== ''; });
$otherGroups = array_filter($this->websiteGroupChoices, function ($choice) { return $choice['setupRole'] === ''; });
$dash = '<span class="cb-sa-accounts-none" aria-label="'.hsc(KText::_('SETUP_ASSIGN_UNKNOWN', 'not known')).'">-</span>';
?>
<section class="cb-sa-accounts" aria-labelledby="cb-sa-accounts-title">

	<h2 class="cb-sa-accounts-title" id="cb-sa-accounts-title"><?php echo KText::_('SETUP_ASSIGN_TITLE', 'Accounts in no group of your shop');?> <span class="badge rounded-pill cb-sa-accounts-count"><?php echo count($this->unplaced);?></span></h2>
	<p class="cb-sa-accounts-intro"><?php echo KText::_('SETUP_ASSIGN_INTRO', 'When the groups were set up, these accounts had no quote, order, saved address or company in the shop, so they were left as they are. They may be readers of your website or customers from before the shop. Put the customers among them into a group - everybody who signs in or orders later is placed by the shop.');?></p>

	<?php if ($this->mayAssign) { ?>
		<div class="cb-sa-assign" role="group" aria-labelledby="cb-sa-assign-label">
			<p class="cb-sa-assign-label" id="cb-sa-assign-label"><?php echo KText::_('SETUP_ASSIGN_BAR_LABEL', 'Put the ticked accounts into');?></p>
			<div class="cb-sa-assign-fields">
				<div class="cb-sa-assign-field" data-field="website_group_id">
					<label class="form-label" for="cb-sa-assign-website"><?php echo KText::_('SETUP_ASSIGN_WEBSITE_GROUP', 'Website group');?></label>
					<select class="form-select cb-sa-assign-website" id="cb-sa-assign-website" aria-describedby="cb-sa-assign-website-error">
						<option value=""><?php echo KText::_('SETUP_ASSIGN_CHOOSE', 'Choose...');?></option>
						<?php if ($setupGroups) { ?>
							<optgroup label="<?php echo hsc(KText::_('BULK_GROUP_WEBSITE_SETUP_GROUPS', 'Your kinds of account'));?>">
								<?php foreach ($setupGroups as $choice) { ?>
									<option value="<?php echo hsc($choice['id']);?>"><?php echo hsc($choice['title']);?></option>
								<?php } ?>
							</optgroup>
						<?php } ?>
						<?php if ($otherGroups) { ?>
							<optgroup label="<?php echo hsc(KText::_('BULK_GROUP_WEBSITE_OTHER_GROUPS', 'Other groups'));?>">
								<?php foreach ($otherGroups as $choice) { ?>
									<option value="<?php echo hsc($choice['id']);?>"><?php echo hsc($choice['title']);?></option>
								<?php } ?>
							</optgroup>
						<?php } ?>
					</select>
					<div class="invalid-feedback cb-sa-assign-error" id="cb-sa-assign-website-error"></div>
				</div>
				<div class="cb-sa-assign-field" data-field="customer_group_id">
					<label class="form-label" for="cb-sa-assign-customer"><?php echo KText::_('SETUP_ASSIGN_CUSTOMER_GROUP', 'Customer group (prices)');?></label>
					<select class="form-select cb-sa-assign-customer" id="cb-sa-assign-customer" aria-describedby="cb-sa-assign-customer-error">
						<option value=""><?php echo KText::_('SETUP_ASSIGN_KEEP_CUSTOMER_GROUP', 'Keep as it is');?></option>
						<?php foreach ($this->customerGroupChoices as $id => $title) { ?>
							<option value="<?php echo (int) $id;?>"><?php echo hsc($title);?></option>
						<?php } ?>
					</select>
					<div class="invalid-feedback cb-sa-assign-error" id="cb-sa-assign-customer-error"></div>
					<button type="button" class="btn btn-link btn-sm cb-sa-manage-groups"><span class="fa fa-users-cog" aria-hidden="true"></span> <?php echo KText::_('SETUP_ASSIGN_MANAGE_GROUPS', 'Manage customer groups');?></button>
				</div>
				<div class="cb-sa-assign-action">
					<button type="button" class="btn btn-primary cb-sa-assign-run" disabled>
						<span class="cb-sa-idle"><?php echo KText::_('SETUP_ASSIGN_BUTTON_NONE', 'Put into the group');?></span>
						<span class="cb-sa-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('SETUP_CHECK_WORKING', 'Working...');?></span>
					</button>
				</div>
			</div>
			<div class="invalid-feedback cb-sa-assign-error d-block" data-field-error="ids" role="alert"></div>
		</div>
	<?php } else { ?>
		<p class="cb-sa-note"><?php echo KText::_('SETUP_ASSIGN_NOT_ALLOWED', 'You may not change the groups of the website\'s users, so you cannot put them into a group here.');?></p>
	<?php } ?>

	<div class="cb-sa-assign-result" role="status" aria-live="polite" hidden></div>

	<div class="table-responsive cb-sa-accounts-scroll">
		<table class="table table-sm align-middle cb-sa-accounts-table">
			<thead>
				<tr>
					<?php if ($this->mayAssign) { ?>
						<th scope="col" class="cb-sa-accounts-check"><input type="checkbox" class="form-check-input cb-sa-accounts-all" aria-label="<?php echo hsc(KText::_('SETUP_ASSIGN_SELECT_ALL', 'Tick all'));?>"></th>
					<?php } ?>
					<th scope="col"><?php echo KText::_('SETUP_ASSIGN_COL_ACCOUNT', 'Account');?></th>
					<th scope="col"><?php echo KText::_('SETUP_ASSIGN_COL_DATES', 'Registered, last signed in');?></th>
					<th scope="col"><?php echo KText::_('SETUP_ASSIGN_COL_DETAILS', 'Company, country, groups now');?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($this->unplaced as $account) { $rowId = 'cb-sa-account-'.hsc($account['id']); ?>
					<tr class="cb-sa-account" data-account-id="<?php echo hsc($account['id']);?>">
						<?php if ($this->mayAssign) { ?>
							<td class="cb-sa-accounts-check"><input type="checkbox" class="form-check-input cb-sa-account-pick" value="<?php echo hsc($account['id']);?>" aria-labelledby="<?php echo $rowId;?>"></td>
						<?php } ?>
						<td>
							<span class="cb-sa-account-name" id="<?php echo $rowId;?>"><?php echo hsc($account['name']);?></span>
							<span class="cb-sa-account-email"><?php echo hsc($account['email']);?></span>
							<?php if ($account['username'] !== '' && strcasecmp($account['username'], $account['email']) !== 0) { ?>
								<span class="cb-sa-account-username"><?php echo KText::_('SETUP_ASSIGN_USERNAME', 'User name');?>: <?php echo hsc($account['username']);?></span>
							<?php } ?>
						</td>
						<td class="cb-sa-account-date">
							<span class="cb-sa-account-registered"><?php echo ($account['registered'] !== '') ? hsc($account['registered']) : $dash;?></span>
							<span class="cb-sa-account-last-visit">
								<?php if ($account['lastVisit'] !== '') { ?>
									<?php echo hsc($account['lastVisit']);?>
								<?php } elseif ($account['lastVisitKnown']) { ?>
									<?php echo KText::_('SETUP_ASSIGN_NEVER_SIGNED_IN', 'never signed in');?>
								<?php } else { ?>
									<?php echo $dash;?>
								<?php } ?>
							</span>
						</td>
						<td class="cb-sa-account-groups">
							<?php if ($account['company'] !== '') { ?><span class="cb-sa-account-company"><?php echo hsc($account['company']);?></span><?php } ?>
							<?php if ($account['country'] !== '') { ?><span class="cb-sa-account-country"><?php echo hsc($account['country']);?></span><?php } ?>
							<?php if ($account['websiteGroups']) { ?>
								<span class="cb-sa-account-website-groups"><?php echo hsc(implode(', ', $account['websiteGroups']));?></span>
							<?php } ?>
							<?php if ($account['customerGroup'] !== '') { ?>
								<span class="cb-sa-account-customer-group"><?php echo KText::_('SETUP_ASSIGN_PRICES', 'Prices');?>: <?php echo hsc($account['customerGroup']);?></span>
							<?php } ?>
						</td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>

	<?php if ($this->urlUserList !== '') { ?>
		<p class="cb-sa-accounts-more">
			<a href="<?php echo hsc($this->urlUserList);?>" target="_blank" rel="noopener" class="cb-sa-user-list"><?php echo KText::_('SETUP_CHECK_BACKFILL_FIX', 'Open the user list');?><span class="visually-hidden"> <?php echo KText::_('SETUP_ASSISTANT_NEW_TAB', '(opens in a new tab)');?></span></a>
		</p>
	<?php } ?>

</section>

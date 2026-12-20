<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewMachineaccesses */

$badges = array(
	ConfigboxMachineAccess::STATUS_PENDING  => 'text-bg-warning',
	ConfigboxMachineAccess::STATUS_ACTIVE   => 'text-bg-success',
	ConfigboxMachineAccess::STATUS_DECLINED => 'text-bg-secondary',
	ConfigboxMachineAccess::STATUS_REVOKED  => 'text-bg-secondary',
);
$money = function($value) { return ($value === null) ? KText::_('MACHINE_ACCESS_NO_LIMIT', 'no limit') : ConfigboxCurrencyHelper::getFormattedWithSymbol($value, ConfigboxCurrencyHelper::getBaseCurrency()->symbol); };
$date = function($value) { return $value ? KenedoTimeHelper::getFormatted($value, 'date') : ''; };
?>
<div <?php echo $this->getViewAttributes();?>>

	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo hsc($this->getPageTitle());?></h1>
		<div class="cb-task-buttons">
			<a class="btn btn-outline-secondary ajax-target-link cb-machine-access-requests-link" href="<?php echo hsc($this->urlRequests);?>"><?php echo KText::_('MACHINE_ACCESS_ADMIN_REQUESTS_LINK', 'Requests waiting');?></a>
			<a class="btn btn-outline-secondary ajax-target-link cb-machine-access-punchout-link" href="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=punchoutadmin', false));?>"><?php echo KText::_('PUNCHOUT_ADMIN_TITLE', 'PunchOut and purchase orders');?></a>
		</div>
	</div>

	<p class="text-body-secondary cb-machine-access-intro"><?php echo KText::_('MACHINE_ACCESS_ADMIN_INTRO', 'Purchasing and ERP systems that work in your shop for a company, a sales partner or a customer - without a person at a browser. The customer\'s administrator sets them up in their customer area; where you enable AI agents on request, you approve them under Account requests. You never see a secret: the customer creates it.');?></p>

	<form class="d-flex flex-wrap gap-2 align-items-end mb-3 cb-machine-access-filters" method="get" action="<?php echo hsc($this->urlSelf);?>">
		<input type="hidden" name="option" value="com_configbox" />
		<input type="hidden" name="controller" value="machineaccesses" />
		<label>
			<span class="form-label d-block small"><?php echo KText::_('MACHINE_ACCESS_ADMIN_FILTER_STATUS', 'Status');?></span>
			<select name="status" class="form-select form-select-sm cb-machine-access-filter-status">
				<option value=""><?php echo KText::_('AGENTLOG_FILTER_ANY', 'Any');?></option>
				<?php foreach ($this->statuses as $value => $label) { ?>
					<option value="<?php echo hsc($value);?>"<?php echo ($this->status === $value) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
				<?php } ?>
			</select>
		</label>
		<label>
			<span class="form-label d-block small"><?php echo KText::_('MACHINE_ACCESS_ADMIN_FILTER_SEARCH', 'Name, software or company');?></span>
			<input type="search" name="q" class="form-control form-control-sm cb-machine-access-filter-search" value="<?php echo hsc($this->search);?>" />
		</label>
		<button type="submit" class="btn btn-sm btn-primary"><?php echo KText::_('MACHINE_ACCESS_ADMIN_FILTER_APPLY', 'Show');?></button>
	</form>

	<?php if (!$this->rows) { ?>
		<p class="cb-machine-access-empty text-body-secondary"><?php echo KText::_('MACHINE_ACCESS_ADMIN_EMPTY', 'No system access yet. They show up here as soon as a customer asks for one.');?></p>
	<?php } else { ?>
		<div class="table-responsive">
			<table class="table table-sm align-middle cb-machine-access-table">
				<thead>
					<tr>
						<th><?php echo KText::_('MACHINE_ACCESS_ADMIN_COL_SYSTEM', 'System');?></th>
						<th><?php echo KText::_('MACHINE_ACCESS_ADMIN_COL_FOR', 'For');?></th>
						<th><?php echo KText::_('MACHINE_ACCESS_ADMIN_FILTER_STATUS', 'Status');?></th>
						<th><?php echo KText::_('MACHINE_ACCESS_FIELD_POWERS', 'What it may do');?></th>
						<th><?php echo KText::_('MACHINE_ACCESS_ADMIN_COL_LIMITS', 'Limits per order / month, net');?></th>
						<th><?php echo KText::_('MACHINE_ACCESS_ADMIN_COL_HISTORY', 'History');?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ($this->rows as $row) { ?>
					<tr class="cb-machine-access-row" data-access-id="<?php echo (int) $row->id;?>" data-status="<?php echo hsc($row->status);?>">
						<td>
							<strong class="cb-machine-access-name"><?php echo hsc($row->name);?></strong>
							<?php if (trim((string) $row->software) !== '') { ?><div class="small text-body-secondary"><?php echo hsc($row->software);?></div><?php } ?>
							<?php if (!empty($row->client_id)) { ?><div class="small"><code class="cb-machine-access-client-id"><?php echo hsc($row->client_id);?></code></div><?php } ?>
							<?php if (!empty($row->punchout_protocol)) { ?><div class="small text-body-secondary">PunchOut <?php echo hsc(strtoupper($row->punchout_protocol));?></div><?php } ?>
						</td>
						<td>
							<div class="cb-machine-access-company"><?php echo hsc(($row->company_name !== '') ? $row->company_name : $row->requested_by_name);?></div>
							<div class="small text-body-secondary"><?php echo hsc(isset($this->kinds[$row->kind]) ? $this->kinds[$row->kind] : $row->kind);?> · <?php echo hsc($row->requested_by_name);?></div>
							<div class="small text-body-secondary"><?php echo KText::_('MACHINE_ACCESS_FIELD_CONTACT', 'Technical contact');?>: <?php echo hsc(trim($row->contact_name.' '.$row->contact_email));?></div>
						</td>
						<td><span class="badge <?php echo hsc(isset($badges[$row->status]) ? $badges[$row->status] : 'text-bg-secondary');?> cb-machine-access-status"><?php echo hsc(isset($this->statuses[$row->status]) ? $this->statuses[$row->status] : $row->status);?></span></td>
						<td class="small"><?php echo hsc(isset($this->powers[$row->powers]) ? $this->powers[$row->powers] : $row->powers);?></td>
						<td class="small"><?php echo ($row->powers === ConfigboxMachineAccess::POWER_ORDERS) ? hsc($money($row->order_limit_net).' / '.$money($row->order_limit_month_net)) : '–';?></td>
						<td class="small text-body-secondary cb-machine-access-history">
							<div class="text-nowrap"><?php echo KText::_('COMMERCE2_PARTNER_LABEL_REQUESTED_AT', 'Asked');?> <?php echo hsc($date($row->requested_at));?></div>
							<?php if ($row->decided_at) { ?><div class="text-nowrap"><?php echo KText::_('MACHINE_ACCESS_ADMIN_DECIDED', 'Decided');?> <?php echo hsc($date($row->decided_at));?></div><?php } ?>
							<?php if (trim((string) $row->decision_note) !== '') { ?><div class="fst-italic">“<?php echo hsc($row->decision_note);?>”</div><?php } ?>
							<?php if ($row->revoked_at) { ?><div class="text-nowrap"><?php echo ($row->revoked_by === 'store') ? KText::_('MACHINE_ACCESS_ADMIN_ENDED_STORE', 'Ended by you') : KText::_('MACHINE_ACCESS_ADMIN_ENDED_CUSTOMER', 'Ended by the customer');?> <?php echo hsc($date($row->revoked_at));?></div><?php } ?>
							<?php if ($row->status === ConfigboxMachineAccess::STATUS_ACTIVE) { ?><div class="text-nowrap"><?php echo KText::_('Last used');?>: <?php echo $row->last_used ? hsc(KenedoTimeHelper::getFormatted($row->last_used)) : KText::_('Never');?></div><?php } ?>
						</td>
						<td class="text-end">
							<?php if ($row->status === ConfigboxMachineAccess::STATUS_ACTIVE) { ?>
								<form method="post" action="<?php echo hsc($this->urlRevoke);?>" class="cb-machine-access-revoke-form text-nowrap" onsubmit="return window.confirm(this.dataset.confirm);" data-confirm="<?php echo hsc(sprintf(KText::_('MACHINE_ACCESS_REVOKE_CONFIRM', 'End the access of %s? The system cannot sign in any more.'), $row->name));?>">
									<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
									<input type="hidden" name="access_id" value="<?php echo (int) $row->id;?>" />
									<button type="submit" class="btn btn-sm btn-outline-danger cb-machine-access-revoke"><?php echo KText::_('MACHINE_ACCESS_REVOKE', 'End access');?></button>
								</form>
							<?php } elseif ($row->status === ConfigboxMachineAccess::STATUS_PENDING) { ?>
								<a class="btn btn-sm btn-outline-primary ajax-target-link" href="<?php echo hsc($this->urlRequests);?>"><?php echo KText::_('MACHINE_ACCESS_ADMIN_DECIDE', 'Decide');?></a>
							<?php } ?>
						</td>
					</tr>
				<?php } ?>
				</tbody>
			</table>
		</div>
	<?php } ?>

</div>

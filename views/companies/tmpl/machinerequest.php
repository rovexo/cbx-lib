<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One card of the Account requests screen: a company (or a customer) that asks for an access for its
 * purchasing or ERP system. Approve / Decline with a message. Required from default.php inside its
 * loop; the kind is registered in ConfigboxCommerce2CustomerArea::getRequestTypeRegistry().
 *
 * Posts to ConfigboxControllerMachineaccesses::decide().
 *
 * @var $this ConfigboxViewCompanies
 * @var object $employee The request (a ConfigboxMachineAccess::getQueueRows() row)
 */
$access = $employee;
$aid = (int) $access->id;
$powers = ConfigboxMachineAccess::getPowers();
$kinds = ConfigboxMachineAccess::getKinds();
$punchoutChoices = ConfigboxMachineAccess::getPunchoutChoices();
$money = function($value) { return ($value === null) ? KText::_('MACHINE_ACCESS_NO_LIMIT', 'no limit') : cbdocprice((float) $value).' '.KText::_('AGENT_ORDER_NET', 'net'); };
$fact = function($cls, $label, $value) {
	if (trim((string) $value) === '') {
		return;
	}
	?><div><span class="text-body-secondary"><?php echo hsc($label);?>:</span> <span class="<?php echo hsc($cls);?>"><?php echo hsc($value);?></span></div><?php
};
?>
	<div class="col-12">
		<form method="post" action="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=machineaccesses&task=decide', false));?>" class="card h-100 cb-approval-card cb-machine-request-card" data-request-id="<?php echo $aid;?>" data-request-type="<?php echo hsc(ConfigboxMachineAccess::REQUEST_TYPE);?>"<?php echo ConfigboxFormIssuesHelper::getFormAttributes();?>>
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<input type="hidden" name="access_id" value="<?php echo $aid;?>" />
			<input type="hidden" name="request_type" value="<?php echo hsc($this->requestType);?>" />
			<div class="card-body">

				<div class="d-flex flex-wrap align-items-baseline gap-2 mb-2">
					<span class="badge text-bg-primary cb-approval-type"><?php echo KText::_('MACHINE_ACCESS_REQUESTS_TITLE', 'System access');?></span>
					<span class="h5 m-0 cb-machine-request-name"><?php echo hsc($access->name);?></span>
					<span class="text-body-secondary cb-machine-request-company"><?php echo hsc($access->company_name);?></span>
					<span class="text-body-secondary ms-auto"><?php echo KText::_('COMMERCE2_PARTNER_LABEL_REQUESTED_AT', 'Asked');?> <?php echo hsc($access->requested_at ? KenedoTimeHelper::getFormatted($access->requested_at, 'date') : '');?></span>
				</div>

				<div class="mb-2 cb-machine-request-facts">
					<?php
					$fact('cb-machine-request-kind', KText::_('MACHINE_ACCESS_FIELD_FOR', 'For'), (isset($kinds[$access->kind]) ? $kinds[$access->kind] : $access->kind));
					$fact('cb-machine-request-by', KText::_('MACHINE_ACCESS_FIELD_REQUESTED_BY', 'Asked by'), $access->requested_by_name.' <'.$access->requested_by_email.'>');
					$fact('cb-machine-request-software', KText::_('MACHINE_ACCESS_FIELD_SOFTWARE', 'Which software'), $access->software);
					$fact('cb-machine-request-powers', KText::_('MACHINE_ACCESS_FIELD_POWERS', 'What it may do'), isset($powers[$access->powers]) ? $powers[$access->powers] : $access->powers);
					if ($access->powers === ConfigboxMachineAccess::POWER_ORDERS) {
						$fact('cb-machine-request-limit', KText::_('MACHINE_ACCESS_FIELD_LIMIT_ORDER', 'Largest single order'), $money($access->order_limit_net));
						$fact('cb-machine-request-limit-month', KText::_('MACHINE_ACCESS_FIELD_LIMIT_MONTH', 'Total per calendar month'), $money($access->order_limit_month_net));
					}
					$fact('cb-machine-request-punchout', KText::_('MACHINE_ACCESS_FIELD_PUNCHOUT', 'PunchOut'), $access->punchout_protocol ? $punchoutChoices[$access->punchout_protocol] : '');
					$fact('cb-machine-request-contact', KText::_('MACHINE_ACCESS_FIELD_CONTACT', 'Technical contact'), trim($access->contact_name.' <'.$access->contact_email.'>'));
					$fact('cb-machine-request-volume', KText::_('MACHINE_ACCESS_FIELD_VOLUME', 'Expected volume'), $access->volume);
					$fact('cb-machine-request-ip', KText::_('MACHINE_ACCESS_FIELD_IP', 'Only from these addresses'), str_replace("\n", ', ', (string) $access->ip_allowlist));
					?>
				</div>

				<div class="text-body-secondary mb-1"><?php echo KText::_('MACHINE_ACCESS_FIELD_PURPOSE', 'What it should do');?></div>
				<blockquote class="border-start border-3 ps-2 mb-3 cb-machine-request-purpose"><?php echo nl2br(hsc($access->purpose));?></blockquote>

				<label class="form-label mb-1" for="cb-machine-request-note-<?php echo $aid;?>"><?php echo KText::_('COMMERCE2_PARTNER_LABEL_MESSAGE_PERSON', 'Message to the person');?></label>
				<textarea class="form-control mb-2 cb-machine-request-message" id="cb-machine-request-note-<?php echo $aid;?>" name="decision_note" rows="2" placeholder="<?php echo hsc(KText::_('COMMERCE2_PARTNER_REQUEST_NOTE_PLACEHOLDER', 'Optional - shown to them with your decision'));?>"></textarea>

				<div class="d-flex flex-wrap align-items-center gap-2">
					<button type="submit" name="decision" value="approve" class="btn btn-success cb-machine-request-approve">
						<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
						<?php echo KText::_('COMMERCE2_PARTNER_APPROVE', 'Approve');?>
					</button>
					<button type="submit" name="decision" value="reject" class="btn btn-outline-danger cb-machine-request-reject">
						<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
						<?php echo KText::_('COMMERCE2_PARTNER_DECLINE', 'Decline');?>
					</button>
					<span class="text-body-secondary ms-auto"><?php echo KText::_('MACHINE_ACCESS_DECISION_MAILED', 'They get your decision by e-mail. On approval they create the secret themselves - you never see it.');?></span>
				</div>

			</div>
		</form>
	</div>

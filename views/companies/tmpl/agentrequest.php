<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One card of the Account requests screen: a customer who asked to use an AI agent while the store
 * enables accounts on request. Approve / Decline with a message. Required from default.php inside
 * its loop; the kind is registered in ConfigboxCommerce2CustomerArea::getRequestTypeRegistry().
 *
 * A regional sales manager sees the cards of the accounts whose company they look after, where the
 * store lets the managers decide (ConfigboxAgentAccess::getPendingRequests()).
 *
 * @var $this ConfigboxViewCompanies
 * @var object $employee The request (a ConfigboxAgentAccess::getQueueRows() row)
 */
$request = $employee;
$rid = (int) $request->id;
$intents = ConfigboxAgentAccess::getIntents();
$company = (trim((string) $request->store_company) !== '') ? (string) $request->store_company : trim((string) $request->account_company);
?>
	<div class="col-12">
		<form method="post" action="<?php echo $this->urlDecideAgent;?>" class="card h-100 cb-approval-card cb-agent-request-card" data-request-id="<?php echo $rid;?>" data-request-type="ai_agent"<?php echo ConfigboxFormIssuesHelper::getFormAttributes();?>>
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<input type="hidden" name="agent_request" value="<?php echo $rid;?>" />
		<input type="hidden" name="request_type" value="<?php echo hsc($this->requestType);?>" />
			<div class="card-body">

				<div class="d-flex flex-wrap align-items-baseline gap-2 mb-2">
					<span class="badge text-bg-warning cb-approval-type"><?php echo KText::_('AGENT_REQUESTS_TITLE', 'AI agent use');?></span>
				<span class="h5 m-0 cb-agent-request-person"><?php echo hsc($request->display_name);?></span>
					<?php if (!empty($request->email) && strcasecmp(trim((string) $request->email), trim((string) $request->display_name)) !== 0) { ?><span class="text-body-secondary cb-agent-request-email">&lt;<?php echo hsc($request->email);?>&gt;</span><?php } ?>
					<?php if (empty($this->isRestricted)) { ?><a class="small ajax-target-link cb-agent-request-customer" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=admincustomers&task=edit&id='.(int) $request->cb_user_id, false);?>"><?php echo KText::_('AGENT_REQUEST_OPEN_CUSTOMER', 'Open the customer');?></a><?php } ?>
					<span class="text-body-secondary ms-auto"><?php echo KText::_('COMMERCE2_PARTNER_LABEL_REQUESTED_AT', 'Asked');?> <?php echo hsc($request->requested_at ? KenedoTimeHelper::getFormatted($request->requested_at, 'date') : '');?></span>
				</div>

				<div class="mb-2 cb-agent-request-facts">
					<?php $kinds = ConfigboxAgentAccess::getKinds(); $kind = ConfigboxAgentAccess::getKind((int) $request->cb_user_id); ?>
					<div><span class="text-body-secondary"><?php echo KText::_('AGENT_REQUEST_KIND', 'Kind of customer');?>:</span> <span class="cb-agent-request-kind" data-kind="<?php echo hsc($kind);?>"><?php echo hsc($kinds[$kind]);?></span></div>
					<?php if (!empty($request->manager_name)) { ?>
						<div><span class="text-body-secondary"><?php echo KText::_('AGENT_REQUEST_MANAGER', 'Decided by their regional sales manager');?>:</span> <span class="cb-agent-request-manager"><?php echo hsc($request->manager_name);?></span></div>
					<?php } ?>
					<?php if ($company !== '') { ?>
						<div><span class="text-body-secondary"><?php echo KText::_('AGENT_REQUEST_FIELD_COMPANY_KNOWN', 'Company on the account');?>:</span> <span class="cb-agent-request-company"><?php echo hsc($company);?></span></div>
					<?php } ?>
					<?php if (trim((string) $request->said_company) !== '' && strcasecmp(trim((string) $request->said_company), $company) !== 0) { ?>
						<div><span class="text-body-secondary"><?php echo KText::_('AGENT_REQUEST_FIELD_COMPANY_SAID', 'Company they named');?>:</span> <span class="cb-agent-request-company-said"><?php echo hsc($request->said_company);?></span></div>
					<?php } ?>
					<?php if (trim((string) $request->software) !== '') { ?>
						<div><span class="text-body-secondary"><?php echo KText::_('AGENT_REQUEST_FIELD_SOFTWARE', 'Which AI assistant or software');?>:</span> <span class="cb-agent-request-software"><?php echo hsc($request->software);?></span></div>
					<?php } ?>
					<div><span class="text-body-secondary"><?php echo KText::_('AGENT_REQUEST_FIELD_INTENT', 'What it should be able to do');?>:</span> <span class="cb-agent-request-intent"><?php echo hsc(isset($intents[$request->intent]) ? $intents[$request->intent] : $request->intent);?></span></div>
				</div>

				<div class="text-body-secondary mb-1"><?php echo KText::_('AGENT_REQUEST_FIELD_PURPOSE', 'What they want to use it for');?></div>
				<blockquote class="border-start border-3 ps-2 mb-3 cb-agent-request-purpose"><?php echo nl2br(hsc($request->purpose));?></blockquote>

				<label class="form-label mb-1" for="cb-agent-request-note-<?php echo $rid;?>"><?php echo KText::_('COMMERCE2_PARTNER_LABEL_MESSAGE_PERSON', 'Message to the person');?></label>
				<textarea class="form-control mb-2 cb-agent-request-message" id="cb-agent-request-note-<?php echo $rid;?>" name="decision_note" rows="2" placeholder="<?php echo hsc(KText::_('COMMERCE2_PARTNER_REQUEST_NOTE_PLACEHOLDER', 'Optional - shown to them with your decision'));?>"><?php echo hsc($this->getCardValue('agent-'.$rid, 'decision_note', ''));?></textarea>

				<div class="d-flex flex-wrap align-items-center gap-2">
					<button type="submit" name="decision" value="approve" class="btn btn-success cb-agent-request-approve">
						<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
						<?php echo KText::_('COMMERCE2_PARTNER_APPROVE', 'Approve');?>
					</button>
					<button type="submit" name="decision" value="reject" class="btn btn-outline-danger cb-agent-request-reject">
						<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
						<?php echo KText::_('COMMERCE2_PARTNER_DECLINE', 'Decline');?>
					</button>
					<span class="text-body-secondary ms-auto"><?php echo KText::_('AGENT_REQUEST_DECISION_MAILED', 'The customer gets your decision by e-mail.');?></span>
				</div>

			</div>
		</form>
	</div>

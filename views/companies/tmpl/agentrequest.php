<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One card of the Account requests screen: a customer who asked to use an AI agent while the store
 * enables accounts on request. Approve / Decline with a message. Rendered by default.php for
 * each request ($this->request); the kind is registered in ConfigboxCommerce2CustomerArea::getRequestTypeRegistry().
 *
 * A regional sales manager sees the cards of the accounts whose company they look after, where the
 * store lets the managers decide (ConfigboxAgentAccess::getPendingRequests()).
 *
 * @var $this ConfigboxViewCompanies
 */
$request = $this->request;
$rid = (int) $request->id;
$intents = ConfigboxAgentAccess::getIntents();
$company = (trim((string) $request->store_company) !== '') ? (string) $request->store_company : trim((string) $request->account_company);
?>
	<div class="col-12">
		<form method="post" action="<?php echo $this->urlDecideAgent;?>" class="card h-100 cb-approval-card cb-agent-request-card" data-request-id="<?php echo $rid;?>" data-request-type="ai_agent"<?php echo ConfigboxFormIssuesHelper::getFormAttributes();?>>
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<input type="hidden" name="agent_request" value="<?php echo $rid;?>" />
		<input type="hidden" name="request_type" value="<?php echo hsc($this->requestType);?>" />
			<div class="card-header cb-approval-head">
					<span class="badge text-bg-warning cb-approval-type"><?php echo KText::_('AGENT_REQUESTS_TITLE', 'AI agent use');?></span>
				<span class="h5 m-0 cb-agent-request-person"><?php echo hsc($request->display_name);?></span>
					<?php if (!empty($request->email) && strcasecmp(trim((string) $request->email), trim((string) $request->display_name)) !== 0) { ?><span class="text-body-secondary cb-agent-request-email">&lt;<?php echo hsc($request->email);?>&gt;</span><?php } ?>
					<?php if (empty($this->isRestricted)) { ?><a class="small ajax-target-link cb-agent-request-customer" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=admincustomers&task=edit&id='.(int) $request->cb_user_id, false);?>"><?php echo KText::_('AGENT_REQUEST_OPEN_CUSTOMER', 'Open the customer');?></a><?php } ?>
					<span class="text-body-secondary cb-approval-asked"><?php echo KText::_('COMMERCE2_PARTNER_LABEL_REQUESTED_AT', 'Asked');?> <?php echo hsc($request->requested_at ? KenedoTimeHelper::getFormatted($request->requested_at, 'date') : '');?></span>
			</div>

			<div class="card-body cb-approval-body">

				<section class="cb-approval-section cb-approval-told">
				<h3 class="cb-approval-section-title"><?php echo KText::_('ACCOUNT_REQUEST_SECTION_TOLD', 'What they told you');?></h3>
				<dl class="cb-approval-facts cb-agent-request-facts">
					<?php $kinds = ConfigboxAgentAccess::getKinds(); $kind = ConfigboxAgentAccess::getKind((int) $request->cb_user_id); ?>
					<div class="cb-approval-fact"><dt><?php echo KText::_('AGENT_REQUEST_KIND', 'Kind of customer');?></dt><dd class="cb-agent-request-kind" data-kind="<?php echo hsc($kind);?>"><?php echo hsc($kinds[$kind]);?></dd></div>
					<?php if (!empty($request->manager_name)) { ?>
						<div class="cb-approval-fact"><dt><?php echo KText::_('AGENT_REQUEST_MANAGER', 'Decided by their regional sales manager');?></dt><dd class="cb-agent-request-manager"><?php echo hsc($request->manager_name);?></dd></div>
					<?php } ?>
					<?php if ($company !== '') { ?>
						<div class="cb-approval-fact"><dt><?php echo KText::_('AGENT_REQUEST_FIELD_COMPANY_KNOWN', 'Company on the account');?></dt><dd class="cb-agent-request-company"><?php echo hsc($company);?></dd></div>
					<?php } ?>
					<?php if (trim((string) $request->said_company) !== '' && strcasecmp(trim((string) $request->said_company), $company) !== 0) { ?>
						<div class="cb-approval-fact"><dt><?php echo KText::_('AGENT_REQUEST_FIELD_COMPANY_SAID', 'Company they named');?></dt><dd class="cb-agent-request-company-said"><?php echo hsc($request->said_company);?></dd></div>
					<?php } ?>
					<?php if (trim((string) $request->software) !== '') { ?>
						<div class="cb-approval-fact"><dt><?php echo KText::_('AGENT_REQUEST_FIELD_SOFTWARE', 'Which AI assistant or software');?></dt><dd class="cb-agent-request-software"><?php echo hsc($request->software);?></dd></div>
					<?php } ?>
					<div class="cb-approval-fact"><dt><?php echo KText::_('AGENT_REQUEST_FIELD_INTENT', 'What it should be able to do');?></dt><dd class="cb-agent-request-intent"><?php echo hsc(isset($intents[$request->intent]) ? $intents[$request->intent] : $request->intent);?></dd></div>
				</dl>

				<div class="cb-approval-quote-label"><?php echo KText::_('AGENT_REQUEST_FIELD_PURPOSE', 'What they want to use it for');?></div>
				<blockquote class="cb-approval-quote cb-agent-request-purpose"><?php echo nl2br(hsc($request->purpose));?></blockquote>
				</section>

				<section class="cb-approval-section cb-approval-decide">
				<h3 class="cb-approval-section-title"><?php echo KText::_('ACCOUNT_REQUEST_SECTION_DECIDE', 'Your decision');?></h3>

				<label class="form-label mb-1" for="cb-agent-request-note-<?php echo $rid;?>"><?php echo KText::_('COMMERCE2_PARTNER_LABEL_MESSAGE_PERSON', 'Message to the person');?></label>
				<textarea class="form-control mb-2 cb-agent-request-message" id="cb-agent-request-note-<?php echo $rid;?>" name="decision_note" rows="2" placeholder="<?php echo hsc(KText::_('COMMERCE2_PARTNER_REQUEST_NOTE_PLACEHOLDER', 'Optional - shown to them with your decision'));?>"><?php echo hsc($this->getCardValue('agent-'.$rid, 'decision_note', ''));?></textarea>

				<div class="cb-approval-actions">
					<button type="submit" name="decision" value="approve" class="btn btn-success cb-agent-request-approve">
						<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
						<?php echo KText::_('COMMERCE2_PARTNER_APPROVE', 'Approve');?>
					</button>
					<button type="submit" name="decision" value="reject" class="btn btn-outline-danger cb-agent-request-reject">
						<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
						<?php echo KText::_('COMMERCE2_PARTNER_DECLINE', 'Decline');?>
					</button>
					<span class="text-body-secondary small"><?php echo KText::_('AGENT_REQUEST_DECISION_MAILED', 'The customer gets your decision by e-mail.');?></span>
				</div>
				</section>

			</div>
		</form>
	</div>

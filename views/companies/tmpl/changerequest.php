<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One card of the Account requests screen: a sales partner or a direct customer's company account
 * asks to change its company details
 * (ConfigboxCommerce2CompanyChange). What was asked (now -> asked for) and their message; "Open the
 * company" leads to the form, where saving applies it; Decline with a note closes it without a
 * change. Rendered by default.php for
 * each request ($this->request); the kind is registered in
 * ConfigboxCommerce2CustomerArea::getRequestTypeRegistry().
 *
 * @var $this ConfigboxViewCompanies
 */
$request = $this->request;
$rid = (int) $request->id;
$changeFields = ConfigboxCommerce2CompanyChange::getFields();
$card = 'change-'.$rid;
$isCustomer = (isset($request->company_type) && $request->company_type === ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER);
?>
	<div class="col-12">
		<form method="post" action="<?php echo $this->urlDeclineChange;?>" class="card h-100 cb-approval-card cb-change-request-card" data-request-id="<?php echo $rid;?>" data-company-id="<?php echo (int) $request->company_id;?>" data-request-type="company_change"<?php echo ConfigboxFormIssuesHelper::getFormAttributes();?>>
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<input type="hidden" name="partner_id" value="<?php echo (int) $request->company_id;?>" />
			<input type="hidden" name="change_request" value="<?php echo $rid;?>" />
			<input type="hidden" name="request_type" value="<?php echo hsc($this->requestType);?>" />
			<div class="card-header cb-approval-head">
					<span class="badge text-bg-primary cb-approval-type"><?php echo KText::_('COMPANY_CHANGE_REQUEST_TYPE', 'Company details change');?></span>
					<span class="h5 m-0 cb-change-request-company"><?php echo hsc($request->company_name);?></span>
					<?php if (trim((string) $request->requester_name) !== '') { ?><span class="text-body-secondary cb-change-request-person"><?php echo hsc(sprintf(KText::_('COMPANY_CHANGE_ASKED_BY', 'asked by %s'), $request->requester_name));?><?php echo ((int) $request->via_agent === 1) ? ' '.hsc(KText::_('COMPANY_CHANGE_VIA_AGENT', '(through their AI agent)')) : '';?></span><?php } ?>
					<span class="text-body-secondary cb-approval-asked"><?php echo KText::_('COMMERCE2_PARTNER_LABEL_REQUESTED_AT', 'Asked');?> <?php echo hsc($request->requested_at ? KenedoTimeHelper::getFormatted($request->requested_at, 'date') : '');?></span>
			</div>

			<div class="card-body cb-approval-body">

				<section class="cb-approval-section cb-approval-told">
				<h3 class="cb-approval-section-title"><?php echo KText::_('ACCOUNT_REQUEST_SECTION_TOLD', 'What they told you');?></h3>
				<?php if ($request->proposed) { ?>
					<table class="table table-sm mb-2 cb-change-request-fields">
						<thead>
							<tr>
								<th scope="col"><?php echo KText::_('COMPANY_CHANGE_COL_FIELD', 'Field');?></th>
								<th scope="col"><?php echo KText::_('COMPANY_CHANGE_COL_NOW', 'Now');?></th>
								<th scope="col"><?php echo KText::_('COMPANY_CHANGE_COL_ASKED', 'Asked for');?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ($request->proposed as $name => $value) {
								$was = isset($request->previous[$name]) ? (string) $request->previous[$name] : ''; ?>
								<tr class="cb-change-request-field" data-field="<?php echo hsc($name);?>">
									<td class="text-body-secondary"><?php echo hsc(isset($changeFields[$name]) ? $changeFields[$name]['label'] : $name);?></td>
									<td class="cb-change-was"><?php echo ($was !== '') ? hsc(ConfigboxCommerce2CompanyChange::displayValue($name, $was)) : '<span class="text-body-secondary">&ndash;</span>';?></td>
									<td class="fw-semibold cb-change-proposed"><?php echo (trim((string) $value) !== '') ? hsc(ConfigboxCommerce2CompanyChange::displayValue($name, $value)) : '<span class="text-body-secondary">&ndash;</span>';?></td>
								</tr>
							<?php } ?>
						</tbody>
					</table>
				<?php } ?>

				<?php if (trim((string) $request->message) !== '') { ?>
					<div class="cb-approval-quote-label"><?php echo KText::_('COMPANY_CHANGE_THEIR_MESSAGE', 'Their message');?></div>
					<blockquote class="cb-approval-quote cb-change-request-message"><?php echo nl2br(hsc($request->message));?></blockquote>
				<?php } ?>
				</section>

				<section class="cb-approval-section cb-approval-decide">
				<h3 class="cb-approval-section-title"><?php echo KText::_('ACCOUNT_REQUEST_SECTION_DECIDE', 'Your decision');?></h3>

				<label class="form-label mb-1" for="cb-change-request-note-<?php echo $rid;?>"><?php echo $isCustomer ? KText::_('COMPANY_CHANGE_DECLINE_NOTE_CUSTOMER', 'Message to the customer when you decline') : KText::_('COMPANY_CHANGE_DECLINE_NOTE', 'Message to the partner when you decline');?></label>
				<textarea class="form-control mb-2 cb-change-request-note" id="cb-change-request-note-<?php echo $rid;?>" name="decision_note" rows="2" placeholder="<?php echo hsc(KText::_('COMMERCE2_PARTNER_REQUEST_NOTE_PLACEHOLDER', 'Optional - shown to them with your decision'));?>"><?php echo hsc($this->getCardValue($card, 'decision_note', ''));?></textarea>

				<div class="cb-approval-actions">
					<a class="btn btn-primary ajax-target-link cb-change-request-open" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=companies&task=edit&id='.(int) $request->company_id, false);?>"><?php echo KText::_('COMPANY_CHANGE_OPEN_COMPANY', 'Open the company to apply it');?></a>
					<button type="submit" class="btn btn-outline-danger cb-change-request-decline">
						<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
						<?php echo KText::_('COMMERCE2_PARTNER_DECLINE', 'Decline');?>
					</button>
					<span class="text-body-secondary small"><?php echo $isCustomer ? KText::_('COMPANY_CHANGE_DECISION_MAILED_CUSTOMER', 'The customer gets your decision by e-mail.') : KText::_('COMPANY_CHANGE_DECISION_MAILED', 'The partner gets your decision by e-mail.');?></span>
				</div>
				</section>

			</div>
		</form>
	</div>

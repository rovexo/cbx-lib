<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Above the company's form: the change request that waits (ConfigboxCommerce2CompanyChange) - of a
 * sales partner, or of a direct customer's company account.
 * Shown inside the form (the view's contentAfterTitle), so the hidden `apply_change_request` is sent
 * with Save - which applies the request (ConfigboxControllerCompanies::afterStore()).
 *
 * The fields below come filled in with what was asked; "Show the current values" opens the form as
 * the record is. Decline sends the note in the background (configbox/companyRecord) and puts the
 * fields back to the record's values.
 *
 * @var $this ConfigboxViewCompany
 */
$request = $this->changeRequest;
$fields = ConfigboxCommerce2CompanyChange::getFields();
// The words say who asked: a sales partner, or a customer (a direct customer's company account).
$isCustomer = (isset($this->record->company_type) && $this->record->company_type === ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER);
?>
<div class="card border-primary mb-3 cb-company-change-panel<?php echo $this->changePrefilled ? ' is-prefilled' : '';?>"
     data-company-id="<?php echo (int) $this->record->id;?>"
     data-url-decline="<?php echo hsc($this->urlDeclineChange);?>"
     data-current="<?php echo hsc(json_encode($this->changeCurrentForm, JSON_UNESCAPED_UNICODE));?>"
     data-texts="<?php echo hsc(json_encode(array('failed' => KText::_('COMMERCE2_COMPANY_ACTION_FAILED', 'That did not work - the server did not answer as expected. Reload the page and try again.')), JSON_UNESCAPED_UNICODE));?>">
	<div class="card-body">

		<div class="d-flex flex-wrap align-items-baseline gap-2 mb-2">
			<span class="badge text-bg-primary"><?php echo KText::_('COMPANY_CHANGE_LIST_YES', 'Change requested');?></span>
			<strong class="cb-company-change-title">
				<?php echo hsc(($this->changeRequesterName !== '')
					? sprintf(KText::_('COMPANY_CHANGE_PANEL_TITLE', '%s asks to change the company details'), $this->changeRequesterName)
					: ($isCustomer
						? KText::_('COMPANY_CHANGE_PANEL_TITLE_NOBODY_CUSTOMER', 'The customer asks to change the company details')
						: KText::_('COMPANY_CHANGE_PANEL_TITLE_NOBODY', 'The sales partner asks to change the company details')));?>
			</strong>
			<span class="text-body-secondary ms-auto"><?php echo KText::_('COMMERCE2_PARTNER_LABEL_REQUESTED_AT', 'Asked');?> <?php echo hsc(KenedoTimeHelper::getFormatted($request->requested_at));?></span>
		</div>

		<?php if ($request->proposed) { ?>
			<table class="table table-sm mb-2 cb-company-change-fields">
				<thead>
					<tr>
						<th scope="col"><?php echo KText::_('COMPANY_CHANGE_COL_FIELD', 'Field');?></th>
						<th scope="col"><?php echo KText::_('COMPANY_CHANGE_COL_NOW', 'Now');?></th>
						<th scope="col"><?php echo KText::_('COMPANY_CHANGE_COL_ASKED', 'Asked for');?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($request->proposed as $name => $value) {
						$was = isset($this->changeCurrent[$name]) ? (string) $this->changeCurrent[$name] : ''; ?>
						<tr class="cb-company-change-field" data-field="<?php echo hsc($name);?>">
							<td class="text-body-secondary"><?php echo hsc(isset($fields[$name]) ? $fields[$name]['label'] : $name);?></td>
							<td class="cb-change-was"><?php echo ($was !== '') ? hsc(ConfigboxCommerce2CompanyChange::displayValue($name, $was)) : '<span class="text-body-secondary">&ndash;</span>';?></td>
							<td class="fw-semibold cb-change-proposed"><?php echo (trim((string) $value) !== '') ? hsc(ConfigboxCommerce2CompanyChange::displayValue($name, $value)) : '<span class="text-body-secondary">&ndash;</span>';?></td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		<?php } ?>

		<?php if (trim((string) $request->message) !== '') { ?>
			<div class="text-body-secondary small mb-1"><?php echo KText::_('COMPANY_CHANGE_THEIR_MESSAGE', 'Their message');?></div>
			<blockquote class="border-start border-3 ps-2 mb-3 cb-company-change-message"><?php echo nl2br(hsc($request->message));?></blockquote>
		<?php } ?>

		<?php if ($this->changeLocked) { ?>
			<p class="text-body-secondary small mb-0 cb-company-change-locked"><?php echo hsc(ConfigboxCommerce2ManagerScope::getSwitchRefusal('requests'));?></p>
		<?php } else { ?>

			<?php if ($this->changePrefilled) { ?>
				<input type="hidden" name="apply_change_request" value="<?php echo (int) $request->id;?>" class="cb-company-change-apply" />
				<p class="small mb-2 cb-company-change-how">
					<?php echo $isCustomer
						? KText::_('COMPANY_CHANGE_PANEL_PREFILLED_CUSTOMER', 'The fields below are filled in with what was asked. Check them, adjust anything that needs it, and save: that applies the request and the customer is told by e-mail.')
						: KText::_('COMPANY_CHANGE_PANEL_PREFILLED', 'The fields below are filled in with what was asked. Check them, adjust anything that needs it, and save: that applies the request and the partner is told by e-mail.');?>
					<a class="ajax-target-link cb-company-change-show-current" href="<?php echo hsc($this->urlChangeShowCurrent);?>"><?php echo KText::_('COMPANY_CHANGE_SHOW_CURRENT', 'Show the current values instead');?></a>
				</p>
			<?php } else { ?>
				<p class="small mb-2 cb-company-change-how">
					<?php echo KText::_('COMPANY_CHANGE_PANEL_CURRENT', 'The fields below show the company as it is now. Saving them does not close the request.');?>
					<a class="ajax-target-link cb-company-change-fill" href="<?php echo hsc($this->urlChangeFill);?>"><?php echo KText::_('COMPANY_CHANGE_FILL', 'Fill in what was asked');?></a>
				</p>
			<?php } ?>

			<div class="row g-2 align-items-end">
				<div class="col-md-8">
					<label class="form-label small mb-1" for="cb-company-change-note"><?php echo $isCustomer ? KText::_('COMPANY_CHANGE_DECLINE_NOTE_CUSTOMER', 'Message to the customer when you decline') : KText::_('COMPANY_CHANGE_DECLINE_NOTE', 'Message to the partner when you decline');?></label>
					<textarea class="form-control form-control-sm cb-company-change-note" id="cb-company-change-note" rows="2" placeholder="<?php echo hsc(KText::_('COMMERCE2_PARTNER_REQUEST_NOTE_PLACEHOLDER', 'Optional - shown to them with your decision'));?>"></textarea>
				</div>
				<div class="col-md-4">
					<button type="button" class="btn btn-sm btn-outline-danger cb-company-change-decline"><?php echo KText::_('COMPANY_CHANGE_DECLINE_BUTTON', 'Decline, change nothing');?></button>
				</div>
			</div>
			<div class="alert py-2 px-3 small mt-2 mb-0 cb-company-change-result" role="status" hidden="hidden"></div>
		<?php } ?>

	</div>
</div>

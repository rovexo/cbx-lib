<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Edit company details" - asking the store to change the company's details
 * (ConfigboxCommerce2CompanyChange), shared by the partner area's and the customer area's Company tab.
 * The company record stays as it is until the store has checked the request.
 *
 * Rendered three times by a company tab (customer area: renderView(), partner area: renderPartOf()), each time with
 * $this->changePart set to what to print:
 *
 *   'button'  the "Edit company details" button that opens the dialog (in the company card's head);
 *             for somebody who may not ask (a member who is not an administrator), a line saying who can
 *   'status'  the newest request: waiting (with Withdraw), applied or declined - nothing once withdrawn
 *   'dialog'  the Bootstrap 5 modal with the form, filled in with the company's values (or with what
 *             waits). configbox/commerce2companychange opens it; configbox/xhrforms sends the form, marks
 *             refused fields inside the dialog, and puts the fresh tab in place once it was sent.
 *
 * The view sets: changeRequest (ConfigboxCommerce2CompanyChange::project() of the newest request or
 * null), changeSections, changeFieldsBySection, changeValues, countries (ISO code => name),
 * urlRequestChange, urlWithdrawChange, mayRequestChange.
 *
 * @var $this ConfigboxViewCommerce2Partner|ConfigboxViewCommerce2customer
 */
$changePart = (string) $this->changePart;

$change = $this->changeRequest;
$dialogId = 'commerce2-company-change-dialog';

if ($changePart === 'button') {

	if ($this->mayRequestChange) { ?>
		<button type="button" class="cb-btn cb-btn-outline cb-btn-sm button-commerce2-company-change-open" data-c2p-dialog="<?php echo $dialogId;?>" aria-haspopup="dialog">
			<?php echo KText::_('COMPANY_CHANGE_EDIT_BUTTON', 'Edit company details');?>
		</button>
	<?php }

	return;
}

if ($changePart === 'status') {

	if (!$change || $change['status'] === ConfigboxCommerce2CompanyChange::STATUS_WITHDRAWN) {
		return;
	}

	$changeClass = array('pending' => 'c2p-status-pending', 'applied' => 'c2p-status-done', 'declined' => 'c2p-status-rejected'); ?>

	<section class="cb-card c2p-card c2p-status c2p-company-facts <?php echo hsc(isset($changeClass[$change['status']]) ? $changeClass[$change['status']] : '');?> commerce2-company-change-status" data-status="<?php echo hsc($change['status']);?>">
		<h2>
			<?php if ($change['status'] === 'pending') { ?>
				<?php echo hsc(sprintf(KText::_('COMPANY_CHANGE_PENDING_ON', 'Change requested on %s - waiting for review'), KenedoTimeHelper::getFormatted($change['requestedAt'], 'date')));?>
			<?php } elseif ($change['status'] === 'applied') { ?>
				<?php echo KText::_('COMPANY_CHANGE_APPLIED_TITLE', 'Your change request was applied');?>
			<?php } else { ?>
				<?php echo KText::_('COMPANY_CHANGE_DECLINED_TITLE', 'Your change request was declined');?>
			<?php } ?>
		</h2>
		<p class="c2p-muted commerce2-company-change-when">
			<?php echo hsc(sprintf(KText::_('COMPANY_CHANGE_SENT_ON', 'Sent %s'), KenedoTimeHelper::getFormatted($change['requestedAt'])));?>
			<?php if ($change['decidedAt']) { ?> &middot; <?php echo hsc(sprintf(KText::_('COMPANY_CHANGE_DECIDED_ON', 'decided %s'), KenedoTimeHelper::getFormatted($change['decidedAt'])));?><?php } ?>
		</p>
		<?php if ($change['changes']) { ?>
			<table class="c2p-change-table commerce2-company-change-fields">
				<thead>
					<tr>
						<th scope="col"><?php echo KText::_('COMPANY_CHANGE_COL_FIELD', 'Field');?></th>
						<th scope="col"><?php echo KText::_('COMPANY_CHANGE_COL_WAS', 'Was');?></th>
						<th scope="col"><?php echo ($change['status'] === 'applied') ? KText::_('COMPANY_CHANGE_COL_NOW', 'Now') : KText::_('COMPANY_CHANGE_COL_ASKED', 'Asked for');?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($change['changes'] as $row) {
						$shown = ($change['status'] === 'applied' && $row['applied'] !== null) ? $row['applied'] : $row['proposed']; ?>
						<tr data-field="<?php echo hsc($row['field']);?>">
							<td><?php echo hsc($row['label']);?></td>
							<td class="c2p-change-was"><?php echo hsc(ConfigboxCommerce2CompanyChange::displayValue($row['field'], $row['was']));?></td>
							<td class="commerce2-company-change-value"><?php echo hsc(ConfigboxCommerce2CompanyChange::displayValue($row['field'], $shown));?></td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		<?php } ?>
		<?php if ($change['message'] !== '') { ?>
			<blockquote class="commerce2-company-change-message"><?php echo nl2br(hsc($change['message']));?></blockquote>
		<?php } ?>
		<?php if ($change['decisionNote'] !== '') { ?>
			<p class="commerce2-company-change-note"><strong><?php echo KText::_('COMPANY_CHANGE_STORE_NOTE', 'From the store:');?></strong> <?php echo nl2br(hsc($change['decisionNote']));?></p>
		<?php } ?>
		<?php if ($change['status'] === 'pending' && $this->mayRequestChange) { ?>
			<form method="post" action="<?php echo hsc($this->urlWithdrawChange);?>" class="c2p-change-actions commerce2-company-change-withdraw-form"<?php echo ConfigboxXhrFormHelper::getActionAttributes('company-change-withdraw', KText::_('COMPANY_CHANGE_WITHDRAW_CONFIRM', 'Withdraw your change request?'));?>>
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
				<button type="button" class="cb-btn cb-btn-outline cb-btn-sm button-commerce2-company-change-edit" data-c2p-dialog="<?php echo $dialogId;?>" aria-haspopup="dialog"><?php echo KText::_('COMPANY_CHANGE_EDIT_REQUEST', 'Change the request');?></button>
				<button type="submit" class="cb-btn cb-btn-outline cb-btn-sm button-commerce2-company-change-withdraw"><?php echo KText::_('COMPANY_CHANGE_WITHDRAW', 'Withdraw');?></button>
			</form>
		<?php } ?>
	</section>

	<?php
	return;
}

if ($changePart !== 'dialog' || !$this->mayRequestChange) {
	return;
}
?>
<div class="modal fade commerce2-company-change-dialog" id="<?php echo $dialogId;?>" tabindex="-1" aria-labelledby="<?php echo $dialogId;?>-title" aria-hidden="true">
	<div class="modal-dialog modal-lg modal-dialog-scrollable">
		<form method="post" action="<?php echo hsc($this->urlRequestChange);?>" class="modal-content c2p-form commerce2-company-change-form" id="commerce2-company-change-form"<?php echo ConfigboxXhrFormHelper::getFormAttributes('company-change');?>>

			<div class="modal-header">
				<h2 class="modal-title" id="<?php echo $dialogId;?>-title"><?php echo KText::_('COMPANY_CHANGE_EDIT_BUTTON', 'Edit company details');?></h2>
				<button type="button" class="cb-icon-btn" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('Cancel'));?>"><?php echo ConfigboxStorefrontIconHelper::get('close');?></button>
			</div>

			<div class="modal-body">
				<p class="c2p-muted c2p-form-intro"><?php echo KText::_('COMPANY_CHANGE_DIALOG_INTRO', 'Change what is not right any more, or only tell us in the message what should change. We check your request before anything changes, and let you know by e-mail.');?></p>
				<?php if ($change && $change['status'] === 'pending') { ?>
					<p class="c2p-note commerce2-company-change-replaces"><?php echo KText::_('COMPANY_CHANGE_ONE_AT_A_TIME', 'Sending another request replaces this one.');?></p>
				<?php } ?>
				<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>

				<?php foreach ($this->changeSections as $sectionKey => $sectionTitle) {
					if (empty($this->changeFieldsBySection[$sectionKey])) { continue; } ?>
					<fieldset class="c2p-section c2p-section-<?php echo hsc($sectionKey);?>">
						<legend><?php echo hsc($sectionTitle);?></legend>
						<div class="c2p-grid">
							<?php foreach ($this->changeFieldsBySection[$sectionKey] as $field) {
								$id = 'commerce2-company-change-'.str_replace('_', '-', $field['name']);
								$value = isset($this->changeValues[$field['name']]) ? $this->changeValues[$field['name']] : '';
								$required = ($field['mode'] === 'required' || $field['locked']); ?>
								<div class="c2p-field c2p-col-<?php echo (int) $field['width'];?> c2p-field-<?php echo hsc($field['name']);?><?php echo $required ? ' is-required' : '';?>">
									<label for="<?php echo hsc($id);?>">
										<?php echo hsc($field['formLabel']);?>
										<?php if ($required) { ?><span class="c2p-required" aria-hidden="true">*</span><?php } ?>
									</label>
									<?php if ($field['input'] === 'textarea') { ?>
										<textarea id="<?php echo hsc($id);?>" name="<?php echo hsc($field['name']);?>" rows="3"<?php echo $required ? ' required="required"' : '';?>><?php echo hsc($value);?></textarea>
									<?php } elseif ($field['input'] === 'country' && $this->countries) { ?>
										<select class="chosen-dropdown c2p-select" data-always-search="1" id="<?php echo hsc($id);?>" name="<?php echo hsc($field['name']);?>"<?php echo $required ? ' required="required"' : '';?>>
											<option value=""><?php echo KText::_('COMMERCE2_PARTNER_CHOOSE_COUNTRY', 'Please choose');?></option>
											<?php foreach ($this->countries as $code => $name) { ?>
												<option value="<?php echo hsc($code);?>"<?php echo (strtoupper($value) === $code) ? ' selected="selected"' : '';?>><?php echo hsc($name);?></option>
											<?php } ?>
										</select>
									<?php } elseif ($field['input'] === 'tel') {
										echo ConfigboxPhoneHelper::renderField($field['name'], $value, array('id' => $id, 'countryField' => 'country_code', 'required' => $required));
									} else {
										$type = ($field['input'] === 'email') ? 'email' : 'text'; ?>
										<input type="<?php echo hsc($type);?>" id="<?php echo hsc($id);?>" name="<?php echo hsc($field['name']);?>" value="<?php echo hsc($value);?>"<?php echo $required ? ' required="required"' : '';?> />
									<?php } ?>
								</div>
							<?php } ?>
						</div>
					</fieldset>
				<?php } ?>

				<div class="c2p-field c2p-field-change_message">
					<label for="commerce2-company-change-message"><?php echo KText::_('COMPANY_CHANGE_MESSAGE_LABEL', 'Message to the store');?> <span class="c2p-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
					<textarea id="commerce2-company-change-message" name="change_message" rows="3"><?php echo hsc(($change && $change['status'] === 'pending') ? $change['message'] : '');?></textarea>
				</div>
			</div>

			<div class="modal-footer">
				<button type="button" class="cb-btn cb-btn-outline" data-bs-dismiss="modal"><?php echo KText::_('Cancel');?></button>
				<button type="submit" class="cb-btn cb-btn-primary button-commerce2-company-change-send"><?php echo KText::_('COMPANY_CHANGE_SEND', 'Send the request');?></button>
			</div>

		</form>
	</div>
</div>

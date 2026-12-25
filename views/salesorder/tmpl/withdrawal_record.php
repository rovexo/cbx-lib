<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Declared by e-mail or post? Record a withdrawal by hand." - folded form on a consumer's order without a withdrawal:
 * the date it came, how, the customer's words, and whether the customer gets the confirmation e-mail
 * (ConfigboxControllerSalesorders::recordWithdrawal(), ConfigboxWithdrawal::recordByHand()).
 *
 * Uses $this->withdrawalCard.
 *
 * @var $this ConfigboxViewSalesOrder
 */
$card = $this->withdrawalCard;
?>
<div class="cb-order-withdrawal-record mb-3">
	<p class="small text-body-secondary mb-1 cb-order-withdrawal-record-intro">
		<?php echo hsc(KText::_('WITHDRAWAL_ADMIN_RECORD_INTRO', 'Declared by e-mail or post?'));?>
		<button type="button" class="cb-disclosure cb-order-withdrawal-record-toggle" aria-expanded="false" aria-controls="cb-order-withdrawal-record-panel"><?php echo hsc(KText::_('WITHDRAWAL_ADMIN_RECORD', 'Record a withdrawal by hand'));?></button>
	</p>
	<div id="cb-order-withdrawal-record-panel" class="card" hidden>
		<div class="card-body">
			<form method="post" action="<?php echo hsc($card['urlRecord']);?>" class="cb-order-withdrawal-record-form" data-cb-busy-form>
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
				<div class="row g-3">
					<div class="col-sm-4">
						<label class="form-label" for="cb-withdrawal-received-on"><?php echo hsc(KText::_('WITHDRAWAL_ADMIN_RECEIVED_ON', 'Received on'));?></label>
						<input type="date" class="form-control" id="cb-withdrawal-received-on" name="received_on" value="<?php echo hsc($card['today']);?>" max="<?php echo hsc($card['today']);?>" required>
					</div>
					<div class="col-sm-8">
						<label class="form-label" for="cb-withdrawal-channel"><?php echo hsc(KText::_('WITHDRAWAL_ADMIN_CHANNEL', 'How it came'));?></label>
						<select class="form-select" id="cb-withdrawal-channel" name="channel">
							<?php foreach ($card['channels'] as $key => $label) { ?>
								<option value="<?php echo hsc($key);?>"><?php echo hsc($label);?></option>
							<?php } ?>
						</select>
					</div>
					<div class="col-12">
						<label class="form-label" for="cb-withdrawal-statement"><?php echo hsc(KText::_('WITHDRAWAL_ADMIN_STATEMENT', 'What the customer wrote (optional)'));?></label>
						<textarea class="form-control" id="cb-withdrawal-statement" name="statement" rows="3" maxlength="4000"></textarea>
					</div>
					<div class="col-12">
						<div class="form-check">
							<input class="form-check-input" type="checkbox" name="notify" value="1" id="cb-withdrawal-notify" checked>
							<label class="form-check-label" for="cb-withdrawal-notify"><?php echo hsc(KText::_('WITHDRAWAL_ADMIN_NOTIFY', 'Send the customer the confirmation e-mail'));?></label>
						</div>
					</div>
				</div>
				<button type="submit" class="btn btn-primary mt-3 cb-order-withdrawal-record-submit" data-busy-label="<?php echo hsc(KText::_('ORDER_REFUND_SAVING', 'Saving...'));?>"><?php echo hsc(KText::_('WITHDRAWAL_ADMIN_RECORD_SUBMIT', 'Record the withdrawal'));?></button>
			</form>
		</div>
	</div>
</div>

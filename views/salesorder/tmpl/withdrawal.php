<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The customer's withdrawal from the contract on the back-office order (ConfigboxWithdrawal): when and how it came, the
 * items, the customer's message, the confirmation, when the refund is due, and where it stands - goods received back,
 * refunded (ConfigboxOrderRefund). Actions: "Mark goods as received back" and "Mark as refunded" (opens the refund
 * card's form, part `refund_form`). Without a withdrawal on a consumer's order: only "Record a withdrawal by hand"
 * (part `withdrawal_record`).
 *
 * Uses $this->withdrawal, $this->withdrawalItems and $this->withdrawalCard (see ConfigboxViewSalesOrder).
 *
 * @var $this ConfigboxViewSalesOrder
 */
$withdrawal = $this->withdrawal;
$card = $this->withdrawalCard;

if (!$withdrawal) {
	if ($card && $card['canRecord'] && $card['canChange']) {
		$this->renderView('withdrawal_record');
	}
	return;
}

// The refund is due 14 days after the declaration (Art. 13 Directive 2011/83/EU)
$refundDue = KenedoTimeHelper::getFormatted(gmdate('Y-m-d H:i:s', strtotime((string) $withdrawal->declared_at.' UTC') + 14 * 86400), 'date');
$refundState = $card ? $card['refundState'] : null;
$received = !empty($withdrawal->goods_received_at);
$refunded = ($refundState && $refundState->state === 'full');

$channelLabels = array(
	'online' => KText::_('WITHDRAWAL_ADMIN_ONLINE', 'online in the customer area'),
	'email'  => KText::_('WITHDRAWAL_ADMIN_BY_EMAIL', 'by e-mail, recorded by hand'),
	'post'   => KText::_('WITHDRAWAL_ADMIN_BY_POST', 'by post, recorded by hand'),
	'phone'  => KText::_('WITHDRAWAL_ADMIN_BY_PHONE', 'by phone, recorded by hand'),
	'other'  => KText::_('WITHDRAWAL_ADMIN_BY_OTHER', 'recorded by hand'),
);
$channel = !empty($withdrawal->channel) ? (string) $withdrawal->channel : 'online';
$how = isset($channelLabels[$channel]) ? $channelLabels[$channel] : $channelLabels['other'];
if (!empty($withdrawal->recorded_by_name)) {
	$how = sprintf(KText::_('WITHDRAWAL_ADMIN_HOW_BY', '%1$s (%2$s)'), $how, $withdrawal->recorded_by_name);
}

if ($refunded) {
	$badge = array('text-bg-success', KText::_('WITHDRAWAL_ADMIN_STATE_DONE', 'Refunded'));
}
elseif ($received) {
	$badge = array('text-bg-info', KText::_('WITHDRAWAL_ADMIN_STATE_RECEIVED', 'Goods received back'));
}
else {
	$badge = array('text-bg-warning', KText::_('WITHDRAWAL_ADMIN_STATE_OPEN', 'Declared – open'));
}
?>
<div class="card mb-3 cb-order-withdrawal" role="status" data-withdrawal-state="<?php echo $refunded ? 'refunded' : ($received ? 'received' : 'open');?>">
	<div class="card-body">
		<div class="d-flex flex-wrap align-items-center gap-2 mb-2">
			<h3 class="h6 mb-0 cb-order-withdrawal-title"><?php echo hsc(KText::_('WITHDRAWAL_ADMIN_HEADING', 'Withdrawal'));?></h3>
			<span class="badge <?php echo $badge[0];?> cb-order-withdrawal-badge"><?php echo hsc($badge[1]);?></span>
		</div>
		<dl class="row mb-0 cb-order-withdrawal-rows">
			<dt class="col-sm-4 fw-normal text-body-secondary"><?php echo hsc(KText::_('WITHDRAWAL_ADMIN_DECLARED_AT', 'Declared'));?></dt>
			<dd class="col-sm-8 cb-order-withdrawal-declared"><?php echo hsc(KenedoTimeHelper::getFormatted($withdrawal->declared_at, '').' · '.$how);?></dd>
			<?php if ($this->withdrawalItems) { ?>
				<dt class="col-sm-4 fw-normal text-body-secondary"><?php echo hsc(KText::_('WITHDRAWAL_ADMIN_ITEMS', 'Items'));?></dt>
				<dd class="col-sm-8 cb-order-withdrawal-items"><?php echo hsc(implode(', ', $this->withdrawalItems));?></dd>
			<?php } ?>
			<?php if (trim((string) $withdrawal->statement) !== '') { ?>
				<dt class="col-sm-4 fw-normal text-body-secondary"><?php echo hsc(KText::_('WITHDRAWAL_ADMIN_MESSAGE', 'Message'));?></dt>
				<dd class="col-sm-8 cb-order-withdrawal-statement"><?php echo nl2br(hsc($withdrawal->statement));?></dd>
			<?php } ?>
			<dt class="col-sm-4 fw-normal text-body-secondary"><?php echo hsc(KText::_('WITHDRAWAL_ADMIN_CONFIRMATION', 'Confirmation'));?></dt>
			<dd class="col-sm-8 cb-order-withdrawal-mail">
				<?php echo hsc(((int) $withdrawal->confirmation_sent === 1)
					? sprintf(KText::_('WITHDRAWAL_ADMIN_CONFIRMED', 'The confirmation went to %s.'), $withdrawal->email)
					: KText::_('WITHDRAWAL_ADMIN_NOT_CONFIRMED', 'No confirmation e-mail could be sent – please confirm the withdrawal to the customer yourself.'));?>
			</dd>
			<?php if ($received) { ?>
				<dt class="col-sm-4 fw-normal text-body-secondary"><?php echo hsc(KText::_('WITHDRAWAL_ADMIN_GOODS_BACK', 'Goods back'));?></dt>
				<dd class="col-sm-8 cb-order-withdrawal-received"><?php echo hsc(KenedoTimeHelper::getFormatted($withdrawal->goods_received_at, 'date')
					.(!empty($withdrawal->goods_received_by_name) ? ' · '.$withdrawal->goods_received_by_name : ''));?></dd>
			<?php } ?>
			<?php if ($refundState && $refundState->state !== 'none') { ?>
				<dt class="col-sm-4 fw-normal text-body-secondary"><?php echo hsc(KText::_('WITHDRAWAL_ADMIN_REFUNDED', 'Refunded'));?></dt>
				<dd class="col-sm-8 cb-order-withdrawal-refunded"><?php echo hsc(sprintf(KText::_('WITHDRAWAL_ADMIN_REFUNDED_ON', '%1$s on %2$s'),
					ConfigboxCurrencyHelper::getFormattedIn($refundState->amount, $refundState->currency), KenedoTimeHelper::getFormatted($refundState->lastDate, 'date')));?></dd>
			<?php } ?>
			<?php if (!$refunded && $card && $card['refundRefusal'] !== '' && $refundState && $refundState->state === 'none') { ?>
				<?php // Not paid: no refund is due - the order is cancelled instead ?>
				<dt class="col-sm-4 fw-normal text-body-secondary"><?php echo hsc(KText::_('WITHDRAWAL_ADMIN_REFUNDED', 'Refunded'));?></dt>
				<dd class="col-sm-8 cb-order-withdrawal-refund-none"><?php echo hsc($card['refundRefusal']);?></dd>
			<?php } elseif (!$refunded) { ?>
				<dt class="col-sm-4 fw-normal text-body-secondary"><?php echo hsc(KText::_('WITHDRAWAL_ADMIN_REFUND_DUE', 'Refund due by'));?></dt>
				<dd class="col-sm-8 cb-order-withdrawal-refund-due"><?php echo hsc($refundDue);?></dd>
			<?php } ?>
		</dl>
		<?php if ($card && $card['canChange'] && (!$received || $card['canRefund'])) { ?>
			<div class="d-flex flex-wrap gap-2 mt-3 cb-order-withdrawal-actions">
				<?php if (!$received) { ?>
					<form method="post" action="<?php echo hsc($card['urlGoodsReceived']);?>" class="d-inline cb-order-withdrawal-received-form" data-cb-busy-form>
						<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
						<input type="hidden" name="received_on" value="<?php echo hsc($card['today']);?>">
						<button type="submit" class="btn btn-sm btn-outline-secondary cb-order-withdrawal-mark-received" data-busy-label="<?php echo hsc(KText::_('ORDER_REFUND_SAVING', 'Saving...'));?>"><?php echo hsc(KText::_('WITHDRAWAL_ADMIN_MARK_RECEIVED', 'Mark goods as received back'));?></button>
					</form>
				<?php } ?>
				<?php if ($card['canRefund']) { ?>
					<a href="#cb-order-refund-panel" class="btn btn-sm btn-outline-secondary cb-order-withdrawal-mark-refunded" data-cb-open-refund><?php echo hsc(KText::_('ORDER_REFUND_MARK', 'Mark as refunded'));?></a>
				<?php } ?>
			</div>
		<?php } ?>
	</div>
</div>

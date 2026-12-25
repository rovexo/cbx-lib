<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The order's refunds (ConfigboxOrderRefund): where it stands, each refund with its lines, note, reference and credit
 * note (upload, replace, remove, download), and "Mark as refunded": tick the lines taken back with their quantity (all
 * of them = a full refund), the date, a note for the customer and the store's own reference. CBX moves no money - the
 * store refunds through its bank or payment service and records it here. Only an order that is paid, fully or in
 * part, can be refunded, up to what was paid: otherwise the card says why ($this->refundCard['refusal'] - an unpaid
 * order is cancelled instead) in place of the form.
 *
 * Uses $this->refundCard (see ConfigboxViewSalesOrder::$refundCard). The form is part `refund_form`, a refund's row
 * part `refund_entry` (with $this->refundEntry set), so each can be overridden alone.
 *
 * @var $this ConfigboxViewSalesOrder
 */
$card = $this->refundCard;
$state = $card['state'];
$labels = array(
	'none' => KText::_('ORDER_REFUND_STATE_NONE', 'Not refunded'),
	'partial' => KText::_('ORDER_REFUND_STATE_PARTIAL', 'Refunded in part'),
	'full' => KText::_('ORDER_REFUND_STATE_FULL', 'Refunded'),
);
?>
<div class="card cb-doc-card cb-order-refunds mt-4" data-refund-state="<?php echo hsc($state->state);?>">
	<div class="card-body">
		<h3 class="cb-doc-heading"><?php echo KText::_('ORDER_REFUND_TITLE', 'Refunds and credit notes');?></h3>
		<p class="cb-order-refund-state mb-3">
			<span class="badge <?php echo ($state->state === 'none') ? 'text-bg-secondary' : 'text-bg-info';?> cb-order-refund-badge"><?php echo hsc($labels[$state->state]);?></span>
			<?php if ($state->state !== 'none') { ?>
				<span class="ms-2 cb-order-refund-total"><?php echo hsc(sprintf(KText::_('ORDER_REFUND_TOTAL', '%s refunded in all'), ConfigboxCurrencyHelper::getFormattedIn($state->amount, $state->currency)));?></span>
			<?php } ?>
		</p>

		<?php foreach ($card['refunds'] as $refund) {
			$this->refundEntry = $refund;
			$this->renderView('refund_entry');
		} ?>

		<?php if ($state->state !== 'full' && $card['refusal'] !== '') { ?>
			<p class="alert alert-info mb-0 cb-order-refund-refusal" role="status"><?php echo hsc($card['refusal']);?></p>
		<?php } elseif ($state->state !== 'full') { ?>
			<?php $this->renderView('refund_form'); ?>
		<?php } ?>
	</div>
</div>

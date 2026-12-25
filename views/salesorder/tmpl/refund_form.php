<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Mark as refunded" (folded): the order's lines to tick, each with the quantity taken back and what that comes to, the
 * refund's total, the date, a note the customer sees, the store's own reference and whether the customer is told by
 * e-mail. The amounts update as lines are ticked (configbox/adminOrders::initSalesOrderOnce, data-unit-gross); the
 * server works them out again from the frozen order. Uses $this->refundCard.
 *
 * @var $this ConfigboxViewSalesOrder
 */
$card = $this->refundCard;
$lines = array_filter($card['lines'], function ($line) { return $line->remaining > 0; });
?>
<div class="cb-order-refund-mark mt-2">
	<button type="button" class="cb-disclosure cb-order-refund-toggle" aria-expanded="false" aria-controls="cb-order-refund-panel">
		<?php echo KText::_('ORDER_REFUND_MARK', 'Mark as refunded');?>
	</button>
	<div id="cb-order-refund-panel" hidden>
		<form method="post" action="<?php echo hsc($card['urlMark']);?>" class="mt-3 cb-order-refund-form" data-cb-busy-form data-currency="<?php echo hsc($card['currency']);?>">
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<table class="table table-sm align-middle cb-order-refund-lines-table">
				<thead>
					<tr>
						<th scope="col" class="cb-order-refund-col-tick"><input class="form-check-input cb-order-refund-tick-all" type="checkbox" aria-label="<?php echo hsc(KText::_('ORDER_REFUND_TICK_ALL', 'All lines'));?>"></th>
						<th scope="col"><?php echo KText::_('ORDER_REFUND_COL_LINE', 'Line');?></th>
						<th scope="col"><?php echo KText::_('ORDER_REFUND_COL_QUANTITY', 'Qty');?></th>
						<th scope="col" class="text-end"><?php echo KText::_('ORDER_REFUND_COL_AMOUNT', 'Amount');?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($lines as $line) {
						$lineId = (int) $line->lineId; ?>
						<tr class="cb-order-refund-line" data-line-id="<?php echo $lineId;?>" data-unit-gross="<?php echo hsc(number_format($line->unitGross, 2, '.', ''));?>">
							<td><input class="form-check-input cb-order-refund-tick" type="checkbox" name="refund_line[<?php echo $lineId;?>]" value="1" id="cb-refund-line-<?php echo $lineId;?>"></td>
							<td>
								<label for="cb-refund-line-<?php echo $lineId;?>"><?php echo hsc($line->title);?></label>
								<?php if ($line->refunded > 0) { ?><div class="small text-body-secondary"><?php echo hsc(sprintf(KText::_('ORDER_REFUND_ALREADY', '%1$d of %2$d refunded already'), $line->refunded, $line->quantity));?></div><?php } ?>
							</td>
							<td class="text-nowrap">
								<input type="number" class="form-control form-control-sm d-inline-block cb-order-refund-quantity" name="refund_quantity[<?php echo $lineId;?>]" min="0" max="<?php echo (int) $line->remaining;?>" value="0" aria-label="<?php echo hsc(sprintf(KText::_('ORDER_REFUND_QUANTITY_OF', 'Quantity of %s'), $line->title));?>">
								<span class="small text-body-secondary ms-1"><?php echo hsc(sprintf(KText::_('ORDER_REFUND_OF', 'of %d'), $line->remaining));?></span>
							</td>
							<td class="text-end cb-order-refund-line-amount"><?php echo hsc(ConfigboxCurrencyHelper::getFormattedIn(0, $card['currency']));?></td>
						</tr>
					<?php } ?>
				</tbody>
				<tfoot>
					<tr>
						<td></td>
						<th scope="row" colspan="2"><?php echo KText::_('ORDER_REFUND_TOTAL_LABEL', 'Refund (incl. VAT)');?></th>
						<td class="text-end fw-bold cb-order-refund-total-amount"><?php echo hsc(ConfigboxCurrencyHelper::getFormattedIn(0, $card['currency']));?></td>
					</tr>
				</tfoot>
			</table>
			<p class="small text-body-secondary"><?php echo KText::_('ORDER_REFUND_MARK_INTRO', 'All lines ticked = full refund. The refund counts in the OSS quarter of its date. Record here what you refunded through your bank or payment service – ConfigBox moves no money.');?></p>
			<div class="row g-3 cb-order-refund-fields">
				<div class="col-sm-4">
					<label class="form-label" for="cb-refund-date"><?php echo KText::_('ORDER_REFUND_DATE', 'Refunded on');?></label>
					<input type="date" class="form-control cb-order-refund-date-input" id="cb-refund-date" name="refunded_on" value="<?php echo hsc($card['today']);?>" required>
				</div>
				<div class="col-sm-8">
					<label class="form-label" for="cb-refund-reference"><?php echo KText::_('ORDER_REFUND_REFERENCE_LABEL', 'Your reference (optional)');?></label>
					<input type="text" class="form-control cb-order-refund-reference-input" id="cb-refund-reference" name="reference" maxlength="255">
					<div class="form-text"><?php echo KText::_('ORDER_REFUND_REFERENCE_HINT', 'For example your credit note number or the payment service\'s refund ID. Only you see it.');?></div>
				</div>
				<div class="col-12">
					<label class="form-label" for="cb-refund-note"><?php echo KText::_('ORDER_REFUND_NOTE_LABEL', 'Note (the customer sees it)');?></label>
					<textarea class="form-control cb-order-refund-note-input" id="cb-refund-note" name="note" rows="2"></textarea>
				</div>
				<div class="col-12">
					<div class="form-check">
						<input class="form-check-input cb-order-refund-notify" type="checkbox" name="notify" value="1" id="cb-refund-notify" checked>
						<label class="form-check-label" for="cb-refund-notify"><?php echo KText::_('ORDER_REFUND_NOTIFY', 'Tell the customer by e-mail');?></label>
					</div>
				</div>
			</div>
			<div class="mt-3">
				<button type="submit" class="btn btn-primary cb-order-refund-submit" data-busy-label="<?php echo hsc(KText::_('ORDER_REFUND_SAVING', 'Saving…'));?>"><?php echo KText::_('ORDER_REFUND_SUBMIT', 'Save refund');?></button>
			</div>
		</form>
	</div>
</div>

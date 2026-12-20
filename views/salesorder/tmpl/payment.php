<?php
defined('CB_VALID_ENTRY') or die();
/**
 * How a Commerce order is paid: the way of payment it was placed with (a method, on account), the payment's state with
 * its date and transaction number, the method's note on how it is paid, and every payment attempt. A line more needs no
 * override: the event onConfigboxGetDocumentFacts adds it ($document 'salesorder', $box 'payment').
 *
 * Uses $this->orderRow, paymentFacts, paymentNote, paymentAttempts, paidTwiceText.
 *
 * @var $this ConfigboxViewSalesOrder
 */
?>
<section class="cb-doc-box mb-3 cb-order-payment">
	<h3 class="cb-doc-heading"><?php echo KText::_('ORDER_PAYMENT_TITLE', 'Payment');?></h3>
	<?php if ($this->paidTwiceText !== '') { ?>
		<div class="alert alert-warning cb-order-paid-twice" role="note"><?php echo hsc($this->paidTwiceText);?></div>
	<?php } ?>
	<div class="cb-order-payment-body">
		<div>
			<?php echo ConfigboxCommerceHelper::getDocumentFactsHtml('salesorder', 'payment', $this->paymentFacts, $this->orderRow);?>
			<?php if ($this->paymentNote !== '') { ?>
				<div class="text-body-secondary mt-2 cb-order-payment-note"><?php echo nl2br(hsc($this->paymentNote));?></div>
			<?php } ?>
		</div>
		<?php if ($this->paymentAttempts) { ?>
			<div class="table-responsive">
				<table class="table table-sm mb-0 cb-order-payment-attempts">
					<caption class="caption-top pt-0"><?php echo KText::_('ORDER_PAYMENT_ATTEMPTS', 'Payment attempts');?></caption>
					<thead>
						<tr>
							<th scope="col"><?php echo KText::_('ORDER_PAYMENT_ATTEMPT_DATE', 'Date');?></th>
							<th scope="col"><?php echo KText::_('ORDER_PAYMENT_STATE', 'Payment');?></th>
							<th scope="col" class="text-end"><?php echo KText::_('ORDER_PAYMENT_ATTEMPT_AMOUNT', 'Amount');?></th>
							<th scope="col"><?php echo KText::_('ORDER_PAYMENT_TRANSACTION', 'Transaction number');?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($this->paymentAttempts as $attempt) { ?>
							<tr class="cb-order-payment-attempt" data-status="<?php echo hsc($attempt->status);?>">
								<td class="text-nowrap"><?php echo hsc(KenedoTimeHelper::getFormatted((string) ($attempt->updated_at ?: $attempt->created_at)));?></td>
								<td><?php echo hsc($this->getAttemptStatusLabel($attempt));?></td>
								<td class="text-end text-nowrap"><?php echo hsc(ConfigboxCurrencyHelper::getFormattedIn($attempt->amount, $attempt->currency));?></td>
								<td class="cb-order-payment-attempt-transaction"><?php echo hsc((string) $attempt->transaction_id);?></td>
							</tr>
						<?php } ?>
					</tbody>
				</table>
			</div>
		<?php } ?>
	</div>
</section>

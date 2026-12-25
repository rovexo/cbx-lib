<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What the store refunded, above the order's lines: "Refunded on 12 Jan 2027 - EUR 318.00 for Tool wall panel x 2.",
 * the store's note, and where the credit note is. Uses $this->documents.
 *
 * @var $this ConfigboxViewCommerce2Order
 */
$docs = $this->documents;
?>
<?php foreach ($docs['refunds'] as $refund) { ?>
	<div class="cb-notice commerce2-order-refund-notice" role="note" data-refund-id="<?php echo (int) $refund['id'];?>">
		<?php echo ConfigboxStorefrontIconHelper::get('info');?>
		<div>
			<p class="commerce2-order-refund-line"><?php
				echo hsc(sprintf(KText::_('COMMERCE2_ORDER_REFUND_LINE', 'Refunded on %1$s – %2$s for %3$s.'), KenedoTimeHelper::getFormattedOnly($refund['date'], 'date'), ConfigboxCurrencyHelper::getFormattedIn($refund['amount'], $refund['currency']), implode(', ', $refund['lines'])));
				if ($refund['urlCreditNote'] !== '') {
					echo ' '.KText::_('COMMERCE2_ORDER_REFUND_CREDIT_NOTE_BELOW', 'The credit note is under Documents.');
				} ?></p>
			<?php if ($refund['note'] !== '') { ?><p class="commerce2-order-refund-note"><?php echo nl2br(hsc($refund['note']));?></p><?php } ?>
		</div>
	</div>
<?php } ?>

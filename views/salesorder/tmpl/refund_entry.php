<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One refund in the order's refund card: "Refunded" with date, amount and what went back, the note, the store's
 * reference, its credit note (part `credit_note`) and Remove refund. Uses $this->refundEntry (ConfigboxOrderRefund::get())
 * and $this->refundCard.
 *
 * @var $this ConfigboxViewSalesOrder
 */
$refund = $this->refundEntry;
$card = $this->refundCard;
$id = (int) $refund->id;
$items = array();
foreach ($refund->lines as $line) {
	$items[] = sprintf('%s × %d', isset($card['titles'][(int) $line->line_id]) ? $card['titles'][(int) $line->line_id] : '#'.(int) $line->line_id, (int) $line->quantity);
}
?>
<div class="border rounded p-3 mb-3 cb-order-refund" data-refund-id="<?php echo $id;?>">
	<div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
		<p class="mb-1 cb-order-refund-summary">
			<span class="badge text-bg-info me-1"><?php echo KText::_('ORDER_REFUND_STATE_FULL', 'Refunded');?></span>
			<span class="cb-order-refund-date"><?php echo hsc(KenedoTimeHelper::getFormattedOnly((string) $refund->refunded_on, 'date'));?></span>
			&middot; <span class="cb-order-refund-amount"><?php echo hsc(ConfigboxCurrencyHelper::getFormattedIn($refund->amount, $refund->currency));?></span>
			&middot; <span class="cb-order-refund-lines"><?php echo hsc(implode(', ', $items));?></span>
		</p>
		<form method="post" action="<?php echo hsc($card['urlRemove']);?>" class="d-inline cb-order-refund-remove-form" data-cb-confirm="<?php echo hsc(KText::_('ORDER_REFUND_REMOVE_CONFIRM', 'Remove this refund? Its credit note is deleted, and the tax returns count the order as before.'));?>">
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<input type="hidden" name="refund_id" value="<?php echo $id;?>">
			<button type="submit" class="btn btn-sm btn-link text-danger p-0 cb-order-refund-remove"><?php echo KText::_('ORDER_REFUND_REMOVE', 'Remove refund');?></button>
		</form>
	</div>
	<p class="small text-body-secondary mb-2">
		<?php echo hsc(sprintf(KText::_('ORDER_REFUND_NET_TAX', 'Net %1$s, tax %2$s'), ConfigboxCurrencyHelper::getFormattedIn($refund->net, $refund->currency), ConfigboxCurrencyHelper::getFormattedIn($refund->tax, $refund->currency)));?>
		<?php if (!empty($refund->reference)) { ?>
			&middot; <span class="cb-order-refund-reference"><?php echo KText::_('ORDER_REFUND_REFERENCE', 'Your reference');?>: <?php echo hsc($refund->reference);?></span>
		<?php } ?>
	</p>
	<?php if (!empty($refund->note)) { ?>
		<p class="small mb-2 cb-order-refund-note"><?php echo nl2br(hsc($refund->note));?></p>
	<?php } ?>
	<?php $this->renderView('credit_note'); ?>
</div>

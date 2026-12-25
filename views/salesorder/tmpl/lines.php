<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The lines of a Commerce order as they were ordered: product, SKU, configuration code and selections, quantity, unit
 * price and line total (net), the store's own price with its reason, and on a sales partner's order the partner's
 * price to its customer. Read-only - an order's prices are frozen.
 *
 * Uses $this->order, lineRows, methods getLineCodeHtml() (the configuration code) and getLineSelectionsHtml() (the selections, ConfigboxSelectionList::renderLineDetails()).
 *
 * @var $this ConfigboxViewSalesOrder
 */
$order = $this->order;
$money = function($amount) use ($order) {
	return hsc(ConfigboxCurrencyHelper::getFormattedIn($amount, $order['currency']));
};
?>
<section class="cb-doc-prices cb-order-lines-section">
<div class="table-responsive">
<table class="table table-sm mb-0 cb-order-lines">
	<thead>
		<tr>
			<th scope="col"><?php echo KText::_('COMMERCE2_STORE_LINE_ITEM');?></th>
			<th scope="col" class="text-end cb-order-col-qty"><?php echo KText::_('COMMERCE2_STORE_LINE_QTY');?></th>
			<th scope="col" class="text-end cb-order-col-amount"><?php echo KText::_('COMMERCE2_QUOTE_UNIT_PRICE_NET', 'Unit price, net');?></th>
			<th scope="col" class="text-end cb-order-col-amount"><?php echo KText::_('QUOTE_PRICING_LINE_TOTAL', 'Line total, net');?></th>
		</tr>
	</thead>
	<tbody>
		<?php foreach ($order['lines'] as $line) {
			$lineRow = isset($this->lineRows[(int) $line['lineId']]) ? $this->lineRows[(int) $line['lineId']] : null;
			$own = ($lineRow && $lineRow->price_override_net !== null && $lineRow->price_override_net !== ''); ?>
			<tr class="cb-order-line<?php echo $own ? ' cb-order-line-own' : '';?>" data-line-id="<?php echo (int) $line['lineId'];?>">
				<td>
					<div class="fw-semibold cb-order-line-title"><?php echo hsc($line['title']);?></div>
					<?php if ($line['sku'] !== '') { ?>
						<div class="small cb-order-line-sku"><?php echo KText::_('ORDER_LINE_SKU', 'SKU');?>: <?php echo hsc($line['sku']);?></div>
					<?php } ?>
					<?php echo $this->getLineCodeHtml($line['lineId']);?>
					<?php echo $this->getLineSelectionsHtml($line['lineId']);?>
					<?php if ($lineRow && $lineRow->partner_unit_price_net !== null) { ?>
						<div class="small text-body-secondary cb-order-line-partner-price"><?php echo hsc(sprintf(KText::_('LINE_PRICES_PARTNER_CHARGES', 'The sales partner charges its customer %s'), ConfigboxCurrencyHelper::getFormattedIn($lineRow->partner_unit_price_net, $order['currency'])));?></div>
					<?php } ?>
				</td>
				<td class="text-end"><?php echo hsc(ConfigboxCurrencyHelper::getFormattedInteger($line['quantity']));?></td>
				<td class="text-end">
					<span class="text-nowrap"><?php echo $money($line['unitPriceNet']);?></span>
					<?php if ($own) { ?>
						<div class="small text-body-secondary cb-order-line-own-note">
							<?php echo hsc(((float) $lineRow->price_override_net < (float) $lineRow->unit_price_net) ? KText::_('LINE_PRICES_OWN_BELOW_LIST', 'Own price, below the list price') : KText::_('LINE_PRICES_OWN', 'Own price'));?>
							· <?php echo hsc(sprintf(KText::_('ORDER_LINE_LIST_PRICE', 'list price %s'), ConfigboxCurrencyHelper::getFormattedIn($lineRow->unit_price_net, $order['currency'])));?>
							<?php if (trim((string) $lineRow->override_reason) !== '') { ?><br><?php echo hsc($lineRow->override_reason);?><?php } ?>
						</div>
					<?php } ?>
				</td>
				<td class="text-end text-nowrap cb-order-line-total"><?php echo $money($line['lineTotalNet']);?></td>
			</tr>
		<?php } ?>
	</tbody>
</table>
</div>
</section>

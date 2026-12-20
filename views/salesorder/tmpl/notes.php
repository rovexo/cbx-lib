<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The buyer's own words with a Commerce order: their reference, cost centre and note. Nothing when there are none.
 *
 * Uses $this->order.
 *
 * @var $this ConfigboxViewSalesOrder
 */
$order = $this->order;
$words = array(
	'cb-order-customer-reference' => array(KText::_('COMMERCE2_LABEL_CUSTOMER_REFERENCE', 'Customer reference'), $order['customerReference']),
	'cb-order-cost-center'        => array(KText::_('COMMERCE2_LABEL_COST_CENTER', 'Cost centre'), $order['costCenter']),
	'cb-order-buyer-note'         => array(KText::_('COMMERCE2_QUOTE_LABEL_BUYER_NOTE', 'Note from the buyer'), $order['note']),
);
$words = array_filter($words, function($word) { return trim((string) $word[1]) !== ''; });
if (!$words) {
	return;
}
?>
<div class="cb-doc-boxes mb-3 cb-order-words">
	<?php foreach ($words as $class => $word) { ?>
		<div>
			<div class="text-body-secondary"><?php echo hsc($word[0]);?></div>
			<div class="<?php echo $class;?>"><?php echo nl2br(hsc($word[1]));?></div>
		</div>
	<?php } ?>
</div>

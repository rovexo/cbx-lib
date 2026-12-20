<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The order overview without a single price: what is in it, how many and how it is configured, the
 * delivery and the payment method. The customer's own page of a cart that is not ordered yet
 * (ConfigboxViewUserorder) shows it where the customer may not see the prices
 * (ConfigboxConfiguratorApiHelper::mayShowRecordPrices()). A file of its own rather than conditions in
 * default.php, so an override of that one shows no price here.
 *
 * @var $this ConfigboxViewRecord
 */
?>
<div <?php echo $this->getViewAttributes();?>>
	<div class="order-overview order-overview-without-prices">
		<table class="order-overview-table table">
			<thead>
				<tr>
					<th class="item-name"><?php echo KText::_('RECORD_ITEM', 'Item');?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($this->orderRecord->positions as $position) { ?>
					<tr class="position-total position-product-id-<?php echo (int) $position->product_id;?>">
						<td class="item-name">
							<span class="position-title"><?php echo (int) $position->quantity;?> × <?php echo hsc($position->productTitle);?></span>
							<?php foreach ((array) $position->configuration as $selection) { ?>
								<?php if ($selection->show_in_overviews) { ?>
									<div class="position-selection"><?php echo hsc($selection->questionTitle);?>: <?php echo $selection->answer_id ? hsc($selection->optionTitle) : ConfigboxQuestion::getOutputValueHtml($selection->question_type, $selection->output_value);?></div>
								<?php } ?>
							<?php } ?>
						</td>
					</tr>
				<?php } ?>
				<?php if ($this->orderRecord->delivery) { ?>
					<tr class="total-delivery">
						<td class="item-name">
							<span class="delivery-text"><?php echo KText::_('Delivery:');?></span>
							<span class="delivery-title"><?php echo hsc($this->orderRecord->delivery->title);?></span>
						</td>
					</tr>
				<?php } ?>
				<?php if ($this->orderRecord->payment) { ?>
					<tr class="total-payment">
						<td class="item-name">
							<span class="payment-text"><?php echo KText::_('Payment method');?>:</span>
							<span class="payment-title"><?php echo hsc($this->orderRecord->payment->title);?></span>
						</td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>
</div>

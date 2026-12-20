<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The account page's order history ($this->orderRecords), shown when there is one.
 * @var $this ConfigboxViewUser
 */
if (!count($this->orderRecords)) {
	return;
}
$showPrices = ConfigboxConfiguratorApiHelper::canSeePricing();
?>
<section class="cb-account-section cb-account-orders" aria-labelledby="cb-account-orders-title">
	<h2 class="cb-title" id="cb-account-orders-title"><?php echo KText::_('Order history');?></h2>
	<div class="cb-card cb-account-table-card">
		<table class="cb-account-table">
			<thead>
				<tr>
					<th scope="col" class="orders-id"><?php echo KText::_('Order ID');?></th>
					<th scope="col" class="orders-date"><?php echo KText::_('Date');?></th>
					<?php if ($showPrices) { ?>
						<th scope="col" class="orders-total"><?php echo KText::_('Total');?></th>
					<?php } ?>
					<th scope="col" class="orders-status"><?php echo KText::_('Status');?></th>
					<th scope="col" class="orders-actions"><span class="visually-hidden"><?php echo KText::_('Actions');?></span></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($this->orderRecords as $orderRecord) { ?>
					<tr class="order-status-<?php echo intval($orderRecord->status);?>">
						<td class="orders-id"><?php echo (int)$orderRecord->id;?></td>
						<td class="orders-date"><?php echo hsc( KenedoTimeHelper::getFormatted($orderRecord->created_on) );?></td>
						<?php if ($showPrices) { ?>
							<td class="orders-total"><?php echo ConfigboxConfiguratorApiHelper::mayShowRecordPrices($orderRecord) ? cbprice($orderRecord->payableAmount) : '';?></td>
						<?php } ?>
						<td class="orders-status"><?php echo hsc($orderRecord->statusString);?></td>
						<td class="orders-actions">
							<?php if ($orderRecord->toUserOrders) { ?>
								<a class="cb-link" href="<?php echo KLink::getRoute('index.php?option=com_configbox&view=userorder&order_id='.(int)$orderRecord->id);?>"><?php echo KText::_('Display')?></a>
							<?php } else { ?>
								<a class="cb-link" href="<?php echo KLink::getRoute('index.php?option=com_configbox&view=cart&cart_id='.(int)$orderRecord->cart_id);?>"><?php echo KText::_('Display')?></a>
							<?php } ?>

							<?php if ($orderRecord->invoice_released) { ?>
								<span class="download-invoice">
									<a class="cb-link" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=invoice&output_mode=view_only&order_id='.(int)$orderRecord->id, true);?>"><?php echo KText::_('Download invoice')?></a>
								</span>
							<?php } ?>

							<?php if (ConfigboxPermissionHelper::isPermittedAction('removeOrderRecord', $orderRecord)) { ?>
								<?php // A form, not a link: removing changes something and takes a POST with the form token (KenedoController request guards). ?>
								<form method="post" action="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=user&view=user&task=removeOrder', true);?>" class="form-remove-order">
									<input type="hidden" name="cid[]" value="<?php echo (int)$orderRecord->id;?>" />
									<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
									<button type="submit" class="cb-link cb-link-quiet button-remove-order"><?php echo KText::_('Remove')?></button>
								</form>
							<?php } ?>
						</td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>
</section>

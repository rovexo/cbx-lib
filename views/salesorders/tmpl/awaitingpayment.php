<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The orders that wait for their online payment (ConfigboxCommerce2Provisional), apart from the list of orders: none of
 * them is an order yet. Each opens read-only on the order page. Rows go by themselves after a number of days when no
 * money moved.
 *
 * Uses $this->provisionalOrders, urlOrders.
 *
 * @var $this ConfigboxViewSalesOrders
 */
?>
<div <?php echo $this->getViewAttributes();?>>
<div class="cb-orders-awaiting-payment-list mb-3">

	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo KText::_('ORDERS_AWAITING_PAYMENT_TITLE', 'Online payments not gone through');?></h1>
		<div class="cb-task-buttons">
			<a class="btn btn-outline-secondary ajax-target-link cb-orders-awaiting-payment-back" href="<?php echo $this->urlOrders;?>"><?php echo KText::_('AGENT_ORDERS_TO_ORDERS', 'All orders');?></a>
		</div>
	</div>

	<p class="text-body-secondary">
		<?php echo hsc(sprintf(KText::_('ORDERS_AWAITING_PAYMENT_INTRO', 'Customers started these online payments, and the money is not in. None of them is an order yet: each becomes one with its own number once it is paid. Customers do not see them. One where no money moved goes after %s days.'), ConfigboxCommerce2Provisional::getRetentionDays()));?>
	</p>

	<?php if (!$this->provisionalOrders) { ?>
		<div class="card"><div class="card-body text-body-secondary cb-orders-awaiting-payment-empty"><?php echo KText::_('ORDERS_AWAITING_PAYMENT_EMPTY', 'There is no online payment that has not gone through.');?></div></div>
	<?php } else { ?>
		<div class="table-responsive">
			<table class="table table-sm align-middle cb-orders-awaiting-payment-table">
				<thead>
					<tr>
						<th scope="col"><?php echo KText::_('ORDERS_AWAITING_PAYMENT_STARTED', 'Started');?></th>
						<th scope="col"><?php echo KText::_('COMMERCE2_DOC_LABEL_CUSTOMER');?></th>
						<th scope="col"><?php echo KText::_('ORDER_PAYMENT_STATE', 'Payment');?></th>
						<th scope="col" class="text-end"><?php echo KText::_('ORDER_PAYMENT_ATTEMPT_AMOUNT', 'Amount');?></th>
					</tr>
				</thead>
				<tbody>
					<?php $statuses = ConfigboxCommerceEnums::paymentStatus();
					foreach ($this->provisionalOrders as $row) {
						$customer = Commerce2QuoteService::projectParty((int) $row->customer_party_id); ?>
						<tr class="cb-orders-awaiting-payment-row" data-order-id="<?php echo (int) $row->id;?>">
							<td class="text-nowrap"><a class="ajax-target-link" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=salesorders&task=edit&id='.(int) $row->id, false);?>"><?php echo hsc(KenedoTimeHelper::getFormatted((string) $row->created_at));?></a></td>
							<td><?php echo hsc($customer ? $customer['name'] : '—');?></td>
							<td><?php echo hsc(($row->payment_status !== null && isset($statuses[$row->payment_status])) ? $statuses[$row->payment_status] : '—');?></td>
							<td class="text-end text-nowrap"><?php echo hsc(ConfigboxCurrencyHelper::getFormattedIn($row->total_gross, $row->currency));?></td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	<?php } ?>

</div>
</div>

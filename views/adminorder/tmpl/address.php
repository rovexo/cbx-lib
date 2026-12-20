<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Who a classic order is billed and delivered to, and its other facts. A line more in a box needs no override:
 * the event onConfigboxGetDocumentFacts adds it.
 *
 * Uses $this->orderRecord, billingFacts, shippingFacts, otherFacts, showPlatformUserEditLink, urlPlatformUserEditForm.
 *
 * @var $this ConfigboxViewAdminorder
 */
$order = $this->orderRecord;
?>
<section class="card mb-3 cb-doc-card cb-order-address">
	<div class="card-body">
		<h2 class="cb-doc-heading"><?php echo KText::_('Order billing and shipping information');?></h2>

		<div class="cb-doc-boxes mb-3">
			<div class="cb-doc-box cb-order-info--billing">
				<h3 class="cb-doc-heading"><?php echo KText::_('Billing');?></h3>
				<?php echo ConfigboxCommerceHelper::getDocumentFactsHtml('order', 'billing', $this->billingFacts, $order);?>
			</div>
			<?php if ($this->shippingFacts) { ?>
				<div class="cb-doc-box cb-order-info--delivery">
					<h3 class="cb-doc-heading"><?php echo KText::_('Delivery');?></h3>
					<?php echo ConfigboxCommerceHelper::getDocumentFactsHtml('order', 'shipping', $this->shippingFacts, $order);?>
				</div>
			<?php } ?>
			<div class="cb-doc-box cb-order-info--others">
				<h3 class="cb-doc-heading"><?php echo KText::_('Other info');?></h3>
				<?php echo ConfigboxCommerceHelper::getDocumentFactsHtml('order', 'other', $this->otherFacts, $order);?>
			</div>
		</div>

		<?php if (!empty($order->user_id)) { ?>
			<p class="text-body-secondary"><?php echo KText::_('Please note that customer account data and the order billing and shipping information is stored separately. You cannot change an order\'s billing and shipping information.');?></p>
		<?php } ?>

		<div class="d-flex flex-wrap gap-2">
			<?php if (!empty($order->user_id)) { ?>
				<a class="btn btn-outline-secondary cb-order-customer-link" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=admincustomers&task=edit&id='.$order->user_id);?>"><?php echo KText::_('Go to customer account data');?></a>
			<?php } ?>
			<?php if ($this->showPlatformUserEditLink) { ?>
				<a class="btn btn-outline-secondary kenedo-new-tab cb-order-platform-user-link" href="<?php echo $this->urlPlatformUserEditForm;?>"><?php echo KText::_('Go to platform user edit form');?></a>
			<?php } ?>
		</div>
	</div>
</section>

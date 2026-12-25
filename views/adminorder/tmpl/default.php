<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdminorder */

// Each part is a template of its own, so a store can override one alone:
// docs/customization/com_configbox_back_office_documents.md.
$order = $this->orderRecord;
?>
<div <?php echo $this->getViewAttributes();?>>
<div class="<?php $this->renderViewCssClasses();?>" data-view-id="<?php echo hsc($this->view);?>">

<div class="cb-form">

	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo KText::sprintf('Order ID %s', $order->id);?> (<?php echo KText::sprintf('Ordered on %s', KenedoTimeHelper::getFormatted($order->created_on));?>)</h1>
		<div class="cb-task-buttons"><a class="btn btn-outline-secondary ajax-target-link cb-order-back" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminorders');?>"><?php echo KText::_('Back');?></a></div>
	</div>

	<div class="text-body-secondary mb-3 cb-order-meta">CBX Grand Order ID: <?php echo $order->cart_id;?>, <?php echo KText::_('Store ID');?>: <?php echo $order->store_id;?></div>

	<section class="card mb-3 cb-doc-card cb-order-products">
		<div class="card-body">
			<h2 class="cb-doc-heading"><?php echo KText::_('Ordered Products');?></h2>
			<?php echo $this->orderRecordHtml;?>
		</div>
	</section>

	<?php // What is done with the order: its status, its slip, its invoice. ?>
	<div class="cb-doc-boxes mb-3 cb-order-controls">

		<?php $this->renderView('status');?>

		<?php $this->renderView('slip');?>

		<?php if ($this->showInvoicingBox) { ?>
			<?php $this->renderView('invoice');?>
		<?php } ?>

	</div>

	<?php // The materials of the order: the bill of materials add-on. Kept while it is off, shown again when it returns. ?>
	<?php if (ConfigboxBomHelper::isAvailable()) { $this->renderView('materials'); } ?>

	<?php $customHtml = ConfigboxCommerceHelper::getDocumentFactsHtml('order', 'custom', $this->customFacts, $order); ?>
	<?php if ($customHtml !== '') { ?>
		<section class="card mb-3 cb-doc-card cb-order-custom-values">
			<div class="card-body">
				<h2 class="cb-doc-heading"><?php echo KText::_('Custom Order Values');?></h2>
				<?php echo $customHtml;?>
			</div>
		</section>
	<?php } ?>

	<?php
	// What the payment service keeps about the payment: its connector's own template.
	$pspDetailsFile = !empty($order->payment->id) ? ConfigboxPspHelper::getPspConnectorFolder($order->payment->connector_name).'/order_details.php' : '';
	if ($pspDetailsFile !== '' && is_file($pspDetailsFile)) { ?>
		<section class="card mb-3 cb-doc-card cb-order-payment-info">
			<div class="card-body">
				<?php include($pspDetailsFile);?>
			</div>
		</section>
	<?php } ?>

	<?php $this->renderView('address');?>

	<?php $this->renderView('vatidcheck');?>

	<form id="adminForm" name="adminForm" method="post">
		<div>
			<input type="hidden" name="task" value="" />
			<input type="hidden" name="controller" value="adminorders" />
			<input type="hidden" name="view" value="adminorders" />
			<input type="hidden" name="option" value="com_configbox" />
			<input type="hidden" name="cid" value="<?php echo (int) $order->id;?>" />
		</div>
	</form>

</div>
</div>
</div>

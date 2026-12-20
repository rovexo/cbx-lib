<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The invoice of a classic order: its download, or how it is released in the store's invoicing mode.
 *
 * Uses $this->orderRecord, invoiceData, invoiceGenerationMode, invoicePrefix, nextInvoiceSerial. The script
 * configbox/adminOrders works on cb-order-release-invoice (data-order-id, data-url) and cb-order-invoice-form.
 *
 * @var $this ConfigboxViewAdminorder
 */
$order = $this->orderRecord;
?>
<section class="card cb-doc-card cb-order-invoice">
	<div class="card-body">
		<h2 class="cb-doc-heading"><?php echo KText::_('Invoice');?></h2>

		<?php if ($order->invoice_released) { ?>

			<p><?php echo KText::sprintf('Invoice %s is released.', hsc($this->invoiceData->invoice_number_prefix.$this->invoiceData->invoice_number_serial));?></p>
			<a class="btn btn-outline-secondary" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=invoice&output_mode=view_only&task=display&order_id='.$order->id);?>"><?php echo KText::_('Download');?></a>

		<?php } else { ?>

			<p><?php echo KText::_('Invoice is not yet released.');?></p>

			<?php if ($this->invoiceGenerationMode == 1) { ?>

				<div>
					<button type="button" class="btn btn-outline-secondary cb-order-release-invoice" data-order-id="<?php echo (int) $order->id;?>" data-url="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminorders&task=release_invoice&order_id='.$order->id.'&output_mode=view_only', false));?>">
						<span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span>
						<?php echo KText::_('Release');?>
					</button>
				</div>

			<?php } elseif ($this->invoiceGenerationMode == 2) { ?>

				<form class="cb-order-invoice-form" enctype="multipart/form-data" method="post" action="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminorders&output_mode=view_only', false));?>">
					<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
					<input type="hidden" name="order_id" value="<?php echo (int) $order->id;?>" />
					<input type="hidden" name="controller" value="adminorders" />
					<input type="hidden" name="option" value="com_configbox" />
					<input type="hidden" name="task" value="insert_invoice" />
					<div class="mb-2 cb-order-invoice-prefix">
						<label class="form-label mb-1" for="invoice_number_prefix"><?php echo KText::_('Invoice Number Prefix');?></label>
						<input class="form-control" id="invoice_number_prefix" type="text" name="invoice_number_prefix" value="<?php echo hsc($this->invoicePrefix);?>" />
					</div>
					<div class="mb-2 cb-order-invoice-serial">
						<label class="form-label mb-1" for="invoice_number_serial"><?php echo KText::_('Invoice Number Serial');?></label>
						<input class="form-control" id="invoice_number_serial" type="text" name="invoice_number_serial" value="<?php echo hsc($this->nextInvoiceSerial);?>" />
					</div>
					<div class="mb-3 cb-order-invoice-file">
						<label class="form-label mb-1" for="invoice_file"><?php echo KText::_('Invoice File');?></label>
						<input class="form-control" id="invoice_file" type="file" name="invoice_file" />
					</div>
					<button type="submit" class="btn btn-outline-secondary">
						<span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span>
						<?php echo KText::_('Release Invoice');?>
					</button>
				</form>

			<?php } ?>

		<?php } ?>
	</div>
</section>

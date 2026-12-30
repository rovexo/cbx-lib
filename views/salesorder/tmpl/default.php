<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewSalesOrder */

// The order as it was placed, above the record's form. Each part is a template of its own, so a store can override
// one alone: docs/customization/com_configbox_back_office_documents.md.
if ($this->agentFacts) {
	$this->renderView('agent');
}

if ($this->order) { ?>
	<div class="card mb-3 cb-order-summary<?php echo $this->isProvisional ? ' cb-order-provisional' : '';?>" data-origin="<?php echo hsc($this->originKey);?>" data-payment-state="<?php echo hsc($this->paymentState);?>">
		<div class="card-body">
			<?php
			$this->renderView('head');
			$this->renderView('facts');
			$this->renderView('buyertype');
			$this->renderView('delivery');
			$this->renderView('payment');
			$this->renderView('notes');
			$this->renderView('legal');
			$this->renderView('lines');
			$this->renderView('amounts');
			$this->renderView('vatidcheck');
			?>
		</div>
	</div>
<?php }

// An order that waits for its online payment is nobody's order yet: nothing of it is edited. The record's form is
// folded under "Edit the order" (part editform).
if (!$this->isProvisional) {
	$this->renderView('editform');
}

// Where the parcels are, and adding one (Rovexo\CbxCore\Sales\Shipping\Shipments)
if ($this->showShipments) {
	$this->renderView('shipments');
}

// The invoice (ConfigboxCommerceInvoice) and the refunds with their credit notes (ConfigboxOrderRefund) - forms of
// their own, so outside the record's form
if ($this->invoiceCard) {
	$this->renderView('invoice');
}
if ($this->refundCard) {
	$this->renderView('refund');
}

// The order's e-mails, with Send again (ConfigboxCommerce2OrderMail) - none for an order that waits for its payment
if ($this->orderMails) {
	$this->renderView('mails');
}

// The materials frozen with the order (bill of materials add-on), as classic orders show them - read-only.
if (!empty($this->record->id) && !$this->isProvisional && ConfigboxBomHelper::isAvailable()) { ?>
	<div class="cb-salesorder-materials mt-4">
		<?php echo $this->getMaterialsHtml();?>
	</div>
<?php }

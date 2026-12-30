<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The order's shipments, each with its status (part 'shipment'), "Update now" and "Add a shipment".
 * Uses $this->shipments, mayChangeShipments, carrierNames, shipmentUrls.
 *
 * @var $this ConfigboxViewSalesOrder
 */
$texts = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Shipments\ShipmentTexts::class);
$arrived = $texts->getArrivedText($this->shipments);
$canUpdate = (bool) array_filter($this->shipments, function($shipment) { return $shipment->accountId > 0 && !$shipment->status->isFinal(); });
?>
<div class="card cb-doc-card cb-order-shipments mt-4" id="cb-order-shipments">
	<div class="card-body">
		<div class="cb-order-shipments-head">
			<h3 class="cb-doc-heading"><?php echo hsc(KText::_('CBX_SHIPMENTS', 'Shipments'));?></h3>
			<?php if ($arrived !== '') { ?>
				<span class="text-body-secondary"><?php echo hsc($arrived);?></span>
			<?php } ?>
			<?php if ($this->dispatchOrder && $this->dispatchOrder->countSent() > 0 && $this->dispatchOrder->getPiecesToSend()) { ?>
				<span class="text-body-secondary" data-cb-order-sent><?php echo hsc(sprintf(KText::_('CBX_ORDER_PIECES_SENT', '%1$s of %2$s pieces have been sent'), $this->dispatchOrder->countSent(), $this->dispatchOrder->countPieces()));?></span>
			<?php } ?>
			<?php if ($this->canPack) { ?>
				<a class="btn btn-sm btn-primary cb-order-pack" href="<?php echo hsc($this->urlPack);?>"><?php echo hsc(($this->dispatchOrder->countSent() > 0) ? KText::_('CBX_ORDER_PACK_REST', 'Pack the rest') : KText::_('CBX_ORDER_PACK', 'Pack this order'));?></a>
			<?php } ?>
			<?php if ($canUpdate && $this->mayChangeShipments) { ?>
				<form method="post" action="<?php echo hsc($this->shipmentUrls['update']);?>" class="cb-order-shipments-update" data-cb-busy-form>
					<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
					<input type="hidden" name="id" value="<?php echo (int) $this->orderRow->id;?>" />
					<button type="submit" class="btn btn-sm btn-outline-secondary">
						<span class="cb-idle"><?php echo hsc(KText::_('CBX_SHIPMENTS_UPDATE', 'Update now'));?></span>
						<span class="cb-busy-label"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo hsc(KText::_('CBX_SHIPMENTS_UPDATING', 'Asking the carriers…'));?></span>
					</button>
				</form>
			<?php } ?>
		</div>

		<?php if (!$this->shipments && !($this->dispatchOrder && $this->dispatchOrder->packages)) { ?>
			<p class="text-body-secondary"><?php echo hsc(KText::_('CBX_SHIPMENTS_NONE', 'Nothing has been shipped yet.'));?></p>
		<?php } ?>

		<?php foreach ($this->shipments as $shipment) {
			$this->shipment = $shipment;
			$this->renderView('shipment');
		} ?>
		<?php if ($this->dispatchOrder) { $this->renderView('parcels'); } ?>

		<?php if ($this->mayChangeShipments) { ?>
			<form method="post" action="<?php echo hsc($this->shipmentUrls['add']);?>" class="cb-order-shipment-add" data-cb-busy-form>
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
				<input type="hidden" name="id" value="<?php echo (int) $this->orderRow->id;?>" />
				<h4 class="cb-doc-heading"><?php echo hsc(KText::_('CBX_SHIPMENT_ADD_TITLE', 'Add a shipment'));?></h4>
				<div class="cb-order-shipment-add-fields">
					<div>
						<label class="form-label" for="cb-shipment-carrier"><?php echo hsc(KText::_('CBX_CARRIER', 'Carrier'));?></label>
						<input type="text" class="form-control" id="cb-shipment-carrier" name="shipment_carrier" maxlength="64" list="cb-shipment-carriers" autocomplete="off" required />
						<datalist id="cb-shipment-carriers">
							<?php foreach ($this->carrierNames as $name) { ?><option value="<?php echo hsc($name);?>"></option><?php } ?>
						</datalist>
					</div>
					<div>
						<label class="form-label" for="cb-shipment-number"><?php echo hsc(KText::_('ORDER_MAIL_TRACKING', 'Tracking number'));?></label>
						<input type="text" class="form-control" id="cb-shipment-number" name="shipment_number" maxlength="128" autocomplete="off" spellcheck="false" required />
					</div>
					<button type="submit" class="btn btn-primary">
						<span class="cb-idle"><?php echo hsc(KText::_('CBX_SHIPMENT_ADD', 'Add'));?></span>
						<span class="cb-busy-label"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo hsc(KText::_('CBX_SHIPMENT_ADDING', 'Adding…'));?></span>
					</button>
				</div>
				<div class="form-check">
					<input type="checkbox" class="form-check-input" id="cb-shipment-notify" name="notify" value="1" checked />
					<label class="form-check-label" for="cb-shipment-notify"><?php echo hsc(KText::_('CBX_SHIPMENT_NOTIFY', 'Tell the customer by e-mail'));?></label>
				</div>
			</form>
		<?php } ?>
	</div>
</div>

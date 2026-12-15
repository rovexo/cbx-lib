<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewSalesOrder */

$earnings = (!empty($this->record->id)) ? Commerce2CommissionService::getEarnings('order', (int) $this->record->id) : null;

// Which AI agent placed it, and the store's approval when the store holds agent orders.
$agentOrder = null;

if (!empty($this->record->id)) {
	$agentDb = KenedoPlatform::getDb();
	$agentDb->setQuery("SELECT * FROM `#__cbx_order` WHERE `id` = ".(int) $this->record->id);
	$agentOrder = $agentDb->loadObject();
}

$agentLabel = $agentOrder ? ConfigboxAgentAccess::getAgentLabel($agentOrder) : '';

if ($agentLabel !== '') {
	$storeApproval = ConfigboxAgentAccess::projectStoreApproval($agentOrder); ?>
	<div class="card mb-3 cb-order-by-agent">
		<div class="card-body d-flex flex-wrap align-items-center gap-3 small">
			<span class="badge text-bg-info"><?php echo KText::_('AGENT_DOC_PLACED_BY_AGENT', 'Placed by an AI agent');?></span>
			<div><span class="text-body-secondary"><?php echo KText::_('AGENT_DOC_AGENT', 'Agent');?>:</span> <strong class="cb-order-agent-name"><?php echo hsc($agentLabel);?></strong></div>
			<?php
			// Everything the agent did on the way to this order (and to the quote it came from).
			$agentEntries = ConfigboxAgentLogHelper::countLedTo('order', (int) $this->record->id);
			if ($agentEntries) { ?>
				<a class="btn btn-sm btn-outline-secondary ms-auto ajax-target-link cb-order-agent-activity" href="<?php echo hsc(KLink::getRoute(ConfigboxAgentLogHelper::getAdminLink(array('ledto' => 'order:'.(int) $this->record->id)), false));?>"><?php echo KText::_('AGENTLOG_WHAT_THE_AGENT_DID', 'What the agent did for this');?> <span class="badge text-bg-secondary"><?php echo (int) $agentEntries;?></span></a>
			<?php } ?>
			<?php if ($storeApproval) { ?>
				<div class="cb-order-store-approval"><span class="text-body-secondary"><?php echo KText::_('AGENT_DOC_APPROVED_AT', 'Approved by the store');?>:</span> <?php echo hsc(!empty($storeApproval['decidedAt']) ? KenedoTimeHelper::getFormatted($storeApproval['decidedAt']) : '');?></div>
				<?php if (!empty($storeApproval['note'])) { ?>
					<div class="cb-order-store-approval-note"><span class="text-body-secondary"><?php echo KText::_('AGENT_ORDER_YOUR_MESSAGE', 'Your message with the decision');?>:</span> <?php echo hsc($storeApproval['note']);?></div>
				<?php } ?>
			<?php } ?>
		</div>
	</div>
<?php }

if ($earnings) {
	$partner = ConfigboxCommerce2Partner::getPartner((int) $this->record->sales_partner_id); ?>
	<div class="card mb-3 cb-order-partner-earnings">
		<div class="card-body d-flex flex-wrap gap-4 small">
			<div><span class="text-body-secondary"><?php echo KText::_('COMMERCE2_LABEL_SALES_PARTNER', 'Sales partner');?>:</span> <strong><?php echo hsc($partner ? $partner->company_name : '');?></strong></div>
			<div><span class="text-body-secondary"><?php echo KText::_('COMMERCE2_PARTNER_EARNS', 'The sales partner earns');?>:</span> <strong><?php echo hsc($earnings['total'].' '.$earnings['currency']);?></strong></div>
			<div><span class="text-body-secondary"><?php echo KText::_('COMMERCE2_LABEL_COMMISSION_TOTAL', 'Commission');?>:</span> <?php echo hsc($earnings['commission']);?></div>
			<div><span class="text-body-secondary"><?php echo KText::_('COMMERCE2_LABEL_OVERAGE_SHORT', 'Overage share');?>:</span> <?php echo hsc($earnings['overage']);?></div>
			<?php if ($earnings['customerTotalNet'] !== null) { ?>
				<div><span class="text-body-secondary"><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_PAYS', 'Its customer pays, net');?>:</span> <?php echo hsc($earnings['customerTotalNet']);?></div>
			<?php } ?>
		</div>
	</div>
<?php }

// The order's tax per frozen rate - the form below only has the bare tax total, and wherever a tax amount
// is shown its rate goes with it.
if ($agentOrder) {
	$orderTaxes = Commerce2QuoteService::getTaxesByRate('order', (int) $agentOrder->id);
	if (count($orderTaxes) > 0) { ?>
		<div class="card mb-3 cb-order-taxes">
			<div class="card-body d-flex flex-wrap justify-content-end gap-4 small">
				<?php if ((float) $agentOrder->total_discount != 0.0) { ?>
					<div class="cb-order-discount"><span class="text-body-secondary"><?php echo KText::_('COMMERCE2_STORE_DISCOUNT', 'Discount');?>:</span> <strong>-<?php echo hsc(Commerce2QuoteService::decimal($agentOrder->total_discount).' '.$agentOrder->currency);?></strong></div>
				<?php } ?>
				<div><span class="text-body-secondary"><?php echo KText::_('COMMERCE2_STORE_TOTAL_NET');?>:</span> <strong><?php echo hsc(Commerce2QuoteService::decimal($agentOrder->total_net).' '.$agentOrder->currency);?></strong></div>
				<?php foreach ($orderTaxes as $tax) { ?>
					<div class="cb-order-tax-rate"><span class="text-body-secondary"><?php echo hsc(Commerce2QuoteService::taxAtRateLabel($tax['rate']));?>:</span> <strong><?php echo hsc($tax['amount'].' '.$agentOrder->currency);?></strong></div>
				<?php } ?>
				<div><span class="text-body-secondary"><?php echo KText::_('COMMERCE2_STORE_TOTAL_GROSS');?>:</span> <strong><?php echo hsc(Commerce2QuoteService::decimal($agentOrder->total_gross).' '.$agentOrder->currency);?></strong></div>
			</div>
		</div>
	<?php }
	// How the order is taxed - shown also when there is no tax to list (a VAT-free order).
	$taxTreatment = ConfigboxTaxTreatment::forSalesOrder((int) $agentOrder->id);
	if ($taxTreatment->kind !== '') { ?>
	<div class="small text-body-secondary mb-3 text-end cb-order-tax-treatment" data-tax-treatment="<?php echo hsc($taxTreatment->kind);?>">
		<?php echo KText::_('TAX_TREATMENT_LABEL', 'VAT');?>: <span class="text-body"><?php echo hsc($taxTreatment->label);?></span>
		<?php if ($taxTreatment->buyerVatId !== '') { ?> &middot; <?php echo hsc(sprintf(KText::_('TAX_TREATMENT_CUSTOMER_VAT_ID', 'Customer VAT ID %s'), $taxTreatment->buyerVatId));?><?php } ?>
	</div>
	<?php }
}

require(KPATH_DETAILS_TMPL);

// The materials frozen with the order (bill of materials add-on), as classic orders show them - read-only.
if (!empty($this->record->id) && ConfigboxBomHelper::isAvailable()) { ?>
	<div class="cb-salesorder-materials mt-4">
		<?php include(__DIR__.'/../../adminorder/tmpl/materials.php'); ?>
	</div>
<?php }
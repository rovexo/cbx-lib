<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Buyer reference for e-invoices" - the signed-in person's own buyer reference (EN 16931 BT-10; the Leitweg-ID of
 * German public authorities), in the customer area (Addresses). Printed on their invoices and written into XRechnung
 * and Peppol e-invoices (ConfigboxCommerceInvoice::getBuyerReference()).
 *
 * @var $this ConfigboxViewCommerce2customer
 */
?>
<form method="post" action="<?php echo hsc($this->urlSaveBuyerReference);?>" class="cb-card c2p-card c2p-form commerce2-buyer-reference-form"<?php echo ConfigboxXhrFormHelper::getFormAttributes('buyerreference');?>>
	<h2><?php echo KText::_('BUYER_REFERENCE_CARD_TITLE', 'Buyer reference for e-invoices');?></h2>
	<p class="c2p-muted c2p-form-intro commerce2-buyer-reference-intro"><?php echo KText::_('BUYER_REFERENCE_CARD_INTRO', 'If your organisation needs a reference on its invoices - German public authorities need their Leitweg-ID - enter it here. It goes on every invoice to you.');?></p>

	<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
	<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
	<div class="c2p-grid">
		<div class="c2p-field c2p-col-12 c2p-field-buyer_reference">
			<label for="commerce2-buyer-reference"><?php echo KText::_('BUYER_REFERENCE_LABEL', 'Buyer reference (Leitweg-ID)');?></label>
			<input type="text" id="commerce2-buyer-reference" name="buyer_reference" maxlength="255" value="<?php echo hsc($this->ownBuyerReference);?>" autocomplete="off">
		</div>
	</div>
	<div class="c2p-form-actions">
		<button type="submit" class="cb-btn cb-btn-primary commerce2-buyer-reference-save">
			<?php echo KText::_('Save');?>
		</button>
	</div>
</form>

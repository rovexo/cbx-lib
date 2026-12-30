<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * Section 3, "Delivery" - only where the store offers delivery methods in the checkout (Settings, Shipping;
 * $this->deliveryOn): how the order reaches the buyer and what that costs. What it shows is $this->deliveryOffer
 * (Rovexo\CbxCore\Sales\Delivery\DeliveryOffer): the options for the delivery address, the chosen one, or why there
 * is nothing to choose. The inner block (part 'deliverybody', [data-cbx-delivery-body]) is asked for again with the
 * summary whenever the address, the buyer or the choice changes (configbox/checkoutdelivery puts it in place);
 * [data-cbx-delivery-busy] shows meanwhile. The message line says what "Place order" found missing here.
 *
 * Hooks for a store's script: [data-cbx-delivery] (the section), input[name="delivery_option"], and the bubbling
 * event `cbxDeliveryChanged` on the section (detail: key, title, isPickup, state).
 */
if (!$this->deliveryOn) {
	return;
}
$this->sectionKey = 'delivery';
$this->sectionNumber = 3;
$this->sectionTitle = KText::_('CHECKOUT_DELIVERY_LABEL', 'Delivery');
// Carriers are asked for their prices: that takes a few seconds, and the line says what it waits for
$asksCarriers = (bool) \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierAccounts::class)->getActive();
$findingText = $asksCarriers ? KText::_('CBX_DELIVERY_GETTING_PRICES', 'Getting the delivery prices for your address…') : KText::_('CBX_DELIVERY_FINDING', 'Finding delivery options…');
?>
<section class="cb-card cb-section commerce2-section cbx-delivery" data-section="delivery" data-cbx-delivery aria-labelledby="commerce2-section-title-delivery"
	<?php // A buyer the server sent back: what they had chosen, for a section that waits for the address the script puts back ?>
	data-kept-key="<?php echo hsc(isset($this->keptEntries['delivery_option']) ? (string) $this->keptEntries['delivery_option'] : '');?>" data-kept-title="<?php echo hsc(isset($this->keptEntries['delivery_option_title']) ? (string) $this->keptEntries['delivery_option_title'] : '');?>"
	data-text-choose="<?php echo hsc(KText::_('CBX_DELIVERY_CHOOSE', 'Choose how you want your order delivered.'));?>"
	data-text-finding="<?php echo hsc($findingText);?>"
	data-text-finding-for="<?php echo hsc($asksCarriers ? $findingText : KText::_('CBX_DELIVERY_FINDING_FOR', 'Finding delivery options for %s…'));?>"
	data-text-checking="<?php echo hsc(KText::_('CBX_DELIVERY_CHECKING', 'Checking…'));?>"
	data-text-updating="<?php echo hsc(KText::_('CBX_DELIVERY_UPDATING', 'Updating…'));?>"
	data-text-updating-total="<?php echo hsc(KText::_('CBX_DELIVERY_UPDATING_TOTAL', 'Updating your total…'));?>"
	<?php // The line above the order button, when a press came before the total was known (configbox/commerce2checkout, finishOrderPress()) ?>
	data-text-press-again-total="<?php echo hsc(KText::_('CBX_DELIVERY_PRESS_AGAIN_TOTAL', 'Your total is now %s. Please check it and press the button again.'));?>"
	data-text-press-again-method="<?php echo hsc(KText::_('CBX_DELIVERY_PRESS_AGAIN_METHOD', 'Your delivery is now: %s. Please check it and press the button again.'));?>"
	data-text-press-again-failed="<?php echo hsc(KText::_('CBX_DELIVERY_PRESS_AGAIN_FAILED', 'We couldn\'t work out your total, so nothing was ordered. Please press the button again.'));?>"
	data-label-ship-to="<?php echo hsc(KText::_('COMMERCE2_CHECKOUT_REVIEW_SHIP_TO'));?>"
	data-label-pickup-at="<?php echo hsc(KText::_('CBX_DELIVERY_PICKUP_AT', 'Pick-up at'));?>">
	<?php $this->renderView('sectionhead'); ?>
	<div class="commerce2-section-body">
		<div class="cbx-delivery-busy" data-cbx-delivery-busy hidden>
			<p class="cb-hint cbx-delivery-busy-text" role="status"><span class="cbx-delivery-spinner" aria-hidden="true"></span><span data-cbx-delivery-busy-text><?php echo hsc($findingText);?></span></p>
			<div class="cbx-delivery-skeleton" aria-hidden="true"></div>
			<div class="cbx-delivery-skeleton" aria-hidden="true"></div>
		</div>
		<div class="cbx-delivery-body" data-cbx-delivery-body>
			<?php $this->renderView('deliverybody'); ?>
		</div>
		<p class="cb-error-text cbx-delivery-message" id="cbx-delivery-message" role="alert" data-cbx-delivery-message></p>
		<?php
		// "Delivery information": the store's own page about costs, destinations and times. Under the line that says what
		// is missing, so that line stays with the methods; not shown while the section waits for the address (CSS).
		$this->renderView('deliveryinfolink');
		?>
	</div>
</section>

<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * Section 4, the review and the one button. The rows repeat the choices above (configbox/commerce2checkout fills
 * them, [data-review]; until filled the address rows name the step that holds the address and the payment row says
 * $this->reviewPaymentNone, all from data-review-none); the reassurance follows the method ($this->trustNote and the
 * data-trust-* alternatives), is hidden until one is chosen and left out for an order on account, which the payment
 * section names. The
 * button says "Place order" or, for a method that pays online, "Pay" and the total ($this->placeOrderLabel,
 * $this->payLabelPattern with %s for the total, $this->figures->gross); busy it says $this->placingLabel or
 * $this->payingLabel; the hidden order_button ([data-cb-order-button]) sends its words, kept in the acceptance record. Under the rows the lines ordered (part 'reviewline' each: quantity, delivery time, made to the
 * customer's specification, the configuration folded). Above the button: part 'madetospec' (no right of withdrawal for products made to the customer's
 * specification) and part 'legal' (the links to the store's texts and the box to accept them). Between them and the
 * button an empty line for screen readers and eyes ([data-cbx-order-note]): configbox/commerce2checkout fills it when a
 * press came before the total was known and the total or the delivery method is another one now.
 */
$this->sectionKey = 'review';
$this->sectionNumber = 4 + $this->deliverySections;
$this->sectionTitle = KText::_('COMMERCE2_CHECKOUT_STEP_REVIEW');
?>
<section class="cb-card cb-section commerce2-section" data-section="review" aria-labelledby="commerce2-section-title-review">
	<?php $this->renderView('sectionhead'); ?>
	<div class="commerce2-section-body">

		<table class="cb-summary-table commerce2-review">
			<tbody>
				<tr class="commerce2-review-row">
					<th scope="row"><?php echo KText::_('COMMERCE2_CHECKOUT_REVIEW_SHIP_TO');?></th>
					<td data-review="shipping" data-review-none="<?php echo hsc($this->reviewAddressNoneShipping);?>"><?php echo hsc($this->reviewAddressNoneShipping);?></td>
				</tr>
				<tr class="commerce2-review-row">
					<th scope="row"><?php echo KText::_('COMMERCE2_CHECKOUT_REVIEW_BILL_TO');?></th>
					<td data-review="billing" data-review-none="<?php echo hsc($this->reviewAddressNoneBilling);?>"><?php echo hsc($this->reviewAddressNoneBilling);?></td>
				</tr>
<?php $this->renderView('reviewdelivery'); ?>
				<tr class="commerce2-review-row">
					<th scope="row"><?php echo KText::_('COMMERCE2_CHECKOUT_REVIEW_PAYMENT');?></th>
					<td data-review="payment" data-review-none="<?php echo hsc($this->reviewPaymentNone);?>"><?php echo hsc($this->reviewPaymentNone);?></td>
				</tr>
			</tbody>
		</table>

		<?php if (!$this->ordersOnAccount) { ?>
			<p class="cb-hint commerce2-trust-note" data-trust-invoice="<?php echo hsc($this->trustNoteInvoice);?>" data-trust-online="<?php echo hsc($this->trustNoteOnline);?>" data-trust-other="<?php echo hsc($this->trustNoteOther);?>"<?php echo $this->trustNoteHidden ? ' hidden' : '';?>>
				<?php echo ConfigboxStorefrontIconHelper::get('shield');?>
				<span class="commerce2-trust-text"><?php echo hsc($this->trustNote);?></span>
			</p>
		<?php } ?>

		<?php
		// What is ordered: each line with its delivery time and its configuration, folded (part 'reviewline')
		if ($this->hasItems && !empty($this->cart->positions)) { ?>
			<ul class="commerce2-review-lines">
				<?php foreach ($this->cart->positions as $key => $position) {
					$this->reviewPosition = $position;
					$this->reviewPositionKey = $key;
					$this->renderView('reviewline');
				} ?>
			</ul>
		<?php } ?>

		<?php
		// Before the button: what the customer must know and accept (parts 'madetospec' and 'legal')
		$this->renderView('madetospec');
		$this->renderView('legal');
		?>

		<?php // Says why a press of the button ordered nothing yet: the total changed meanwhile, or it could not be worked out ?>
		<div class="commerce2-order-note" role="status" data-cbx-order-note></div>

		<div class="commerce2-place-order-row">
		<?php // The words on the button as the customer clicked it, for the acceptance record (ConfigboxLegalAcceptance::record()) ?>
		<input type="hidden" name="order_button" value="<?php echo hsc($this->submitLabel);?>" data-cb-order-button>
		<button type="submit" class="cb-btn cb-btn-primary cb-btn-lg commerce2-place-order button-commerce2-place-order"
			data-label-place="<?php echo hsc($this->placeOrderLabel);?>"
			data-label-pay="<?php echo hsc($this->payLabelPattern);?>"
			data-busy-place="<?php echo hsc($this->placingLabel);?>"
			data-busy-pay="<?php echo hsc($this->payingLabel);?>">
			<span class="cb-btn-label-idle"><?php echo hsc($this->submitLabel);?></span>
			<span class="cb-btn-label-busy" data-label="<?php echo hsc($this->submitBusyLabel);?>"></span>
		</button>
		<?php // What the customer pays, beside the button; hidden where the button names the amount itself ("Pay € …") ?>
		<span class="commerce2-place-order-total"<?php echo ($this->submitLabel !== $this->placeOrderLabel) ? ' hidden' : '';?>><?php echo hsc($this->getYouPayText());?></span>
		</div>
	</div>
</section>

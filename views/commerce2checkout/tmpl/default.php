<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * The Commerce checkout: one page with four numbered sections, all open - shipping address (with the contact
 * e-mail), billing address, payment, review - and one button at the end: "Place order", or "Pay EUR 119.00" for a
 * method that pays online (the order exists once the payment went through, ConfigboxCommerce2Provisional). The
 * order summary is beside them; on a phone it folds into "Show order summary" with the total. The button checks the
 * form first: a missing or wrong field says so under itself and the first one takes the focus. There is no delivery
 * section: these orders carry no shipping costs. The form posts as it is without JavaScript; the server checks
 * everything again.
 *
 * Each section is a part of its own, overridable alone: 'shipping', 'billing', 'payment', 'review'; within them
 * 'sectionhead', 'savedaddresses' and 'newaddress'. 'errorsummary' is the box above them that lists what "Place order"
 * found missing or wrong, each a link to its field - not part of this page any more: what is wrong is said at its field,
 * and the first such field is brought into view with the focus in it (configbox/fielderrors). A store that wants the
 * list back renders the part at the start of .commerce2-checkout-main. 'notice' says why the customer is back (a
 * cancelled or failed payment). What each part reads from $this is named in it and in views/commerce2checkout/view.html.php.
 *
 * A visitor who is not signed in gets "Your details" above the sections ($this->guestDetailsHtml, the view
 * commerce2guestdetails); placing the order makes their account (ConfigboxGuestAccount). Its sign-in's forms come after
 * the form ($this->guestSignInFormsHtml): a form cannot stand in a form.
 *
 * A quote's checkout (quote_id, "Accept and check out") is the same page with the quote's lines and prices
 * ($this->quote; the summary is fixed) and a line under the heading naming the quote and how long it can still be
 * ordered (part 'quotenote').
 *
 * Under the summary the links to the store's terms, privacy and withdrawal policy (part 'legallinks'); their texts open
 * in dialogs (part 'legaldialogs', one 'legaldialog' each, after the form).
 */
$positionCount = $this->hasItems ? count($this->cart->positions) : 0;
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php if (!$this->hasItems) { ?>

		<div class="cb-card commerce2-checkout-empty">
			<h1 class="commerce2-checkout-title"><?php echo hsc($this->getPageTitle());?></h1>
			<p><?php echo KText::_('COMMERCE2_CHECKOUT_CART_EMPTY');?></p>
			<a class="cb-btn cb-btn-primary continue-shopping" href="<?php echo hsc($this->urlContinueShopping);?>"><?php echo KText::_('Continue Shopping');?></a>
		</div>

	<?php } else { ?>

		<a class="cb-link commerce2-back-link" href="<?php echo $this->urlBackToCart;?>"><?php echo ConfigboxStorefrontIconHelper::get('chevron-left');?><?php echo hsc($this->backLabel);?></a>

		<div class="commerce2-checkout-head">
			<h1 class="commerce2-checkout-title"><?php echo hsc($this->getPageTitle());?></h1>
			<span class="cb-badge cb-badge-quiet commerce2-secure-badge"><?php echo ConfigboxStorefrontIconHelper::get('shield');?><?php echo KText::_('COMMERCE2_CHECKOUT_SECURE_BADGE');?></span>
		</div>

		<?php
		$this->renderView('quotenote');
		$this->renderView('notice');
		?>

		<button type="button" class="commerce2-summary-toggle" aria-expanded="false" aria-controls="commerce2-summary-rail">
			<span class="commerce2-summary-toggle-label"><?php echo KText::_('COMMERCE2_CHECKOUT_SUMMARY_TOGGLE');?></span>
			<strong class="commerce2-summary-toggle-total"><?php echo $this->formatPrice($this->figures->gross);?></strong>
		</button>

		<form method="post" action="<?php echo $this->urlPlaceOrder;?>" class="commerce2-checkout-grid" novalidate="novalidate"
			data-summary-url="<?php echo hsc($this->urlSummary);?>"
			data-subdivisions="<?php echo hsc(json_encode($this->subdivisions));?>"
			<?php echo $this->counties ? 'data-counties="'.hsc(json_encode($this->counties)).'"' : '';?>

			data-kept="<?php echo hsc(json_encode((object) $this->keptEntries));?>"

			data-text-payment="<?php echo hsc(KText::_('COMMERCE2_CHECKOUT_PAYMENT_REQUIRED'));?>">
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>

			<div class="commerce2-checkout-main">
				<?php
				echo $this->guestDetailsHtml;
				$this->renderView('shipping');
				$this->renderView('billing');
				// Section 3 "Delivery", where the store offers delivery methods in the checkout (nothing otherwise)
				$this->renderView('deliverymethods');
				$this->renderView('payment');
				$this->renderView('review');
				?>
			</div>

			<aside class="cb-card cb-summary-card commerce2-summary-rail" id="commerce2-summary-rail" aria-labelledby="commerce2-summary-title">
				<div class="commerce2-summary-head">
					<h2 class="cb-title commerce2-summary-title" id="commerce2-summary-title"><?php echo KText::_('COMMERCE2_CHECKOUT_SUMMARY');?></h2>
					<span class="cb-hint commerce2-summary-count"><?php echo (int) $positionCount;?> <?php echo ((int) $positionCount === 1) ? KText::_('COMMERCE2_CHECKOUT_ITEM') : KText::_('COMMERCE2_CHECKOUT_ITEMS');?></span>
				</div>

				<?php $this->renderView('summary'); ?>

				<p class="cb-hint commerce2-summary-trust"><?php echo KText::_('COMMERCE2_CHECKOUT_TRUST_SECURE');?></p>

				<?php $this->renderView('legallinks'); ?>
			</aside>

		</form>

		<?php // The sign-in of "Your details" has forms of its own: they cannot stand in the form above ?>
		<?php echo $this->guestSignInFormsHtml; ?>

		<?php // The texts the legal links open in a dialog ?>
		<?php $this->renderView('legaldialogs'); ?>

	<?php } ?>

</div>

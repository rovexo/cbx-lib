<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCart */
?>
<div <?php echo $this->getViewAttributes();?> <?php if ($this->resumeCheckoutUrl) { ?>data-resume-checkout-url="<?php echo hsc($this->resumeCheckoutUrl);?>"<?php } ?>>

	<?php if ($this->resumeCheckoutUrl) { ?>

		<?php /* The post-payment resume (payments docs §15): the order is placed, its payment died —
		         cart.js loads the checkout back into this page in the state the customer left it. */ ?>
		<div class="wrapper-checkout-view" aria-live="polite">
			<div class="cb-skeleton" aria-hidden="true"><span></span><span></span></div>
		</div>

		<?php $this->renderView('dialogs'); ?>

	<?php } else { ?>

		<h1 class="page-title cb-cart-title"><?php echo hsc($this->pageHeading);?></h1>

		<div class="cb-card cb-cart-empty empty-cart-notice">
			<p><?php echo KText::_('You have no products in your cart.');?></p>

			<?php if ($this->showContinueButton) { ?>
				<a rel="nofollow" class="cb-btn cb-btn-primary continue-shopping" href="<?php echo $this->urlContinueShopping;?>"><?php echo KText::_('Continue Shopping');?></a>
			<?php } ?>
		</div>

	<?php } ?>

</div>

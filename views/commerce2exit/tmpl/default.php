<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Exit
 *
 * The cart-exit screen: a card to check out and a card to request a quote (addresses, reference, note), each only
 * where this customer may do it; for a sales partner's people and staff also a card to create either for a
 * customer; and the cart beside them. Where neither applies there is no card, only the reason and the way back.
 * Each card has one main button. On a phone the cart folds into one line with its total. The figures follow the
 * address selects (configbox/commerce2exit); the forms post as they are without JavaScript, the server checks
 * everything again.
 */
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php if (!$this->hasItems) { ?>

		<div class="cb-card commerce2-checkout-empty commerce2-exit-empty">
			<h1 class="commerce2-checkout-title"><?php echo hsc($this->getPageTitle());?></h1>
			<p class="commerce2-empty-cart"><?php echo KText::_('COMMERCE2_STORE_CART_EMPTY');?></p>
			<a class="cb-btn cb-btn-primary continue-shopping" href="<?php echo hsc($this->urlContinueShopping);?>"><?php echo KText::_('Continue Shopping');?></a>
		</div>

	<?php } elseif ($this->blockedMessage !== '') { ?>

		<div class="commerce2-checkout-empty commerce2-exit-blocked">
			<h1 class="commerce2-checkout-title"><?php echo hsc($this->getPageTitle());?></h1>
			<p><?php echo hsc($this->blockedMessage);?></p>
			<a class="cb-btn cb-btn-primary" href="<?php echo $this->urlBackToCart;?>"><?php echo KText::_('COMMERCE2_STORE_BACK_TO_CART');?></a>
		</div>

	<?php } else { ?>

		<a class="cb-link commerce2-back-link" href="<?php echo $this->urlBackToCart;?>"><?php echo ConfigboxStorefrontIconHelper::get('chevron-left');?><?php echo KText::_('COMMERCE2_STORE_BACK_TO_CART');?></a>

		<div class="commerce2-checkout-head">
			<h1 class="commerce2-checkout-title"><?php echo hsc($this->getPageTitle());?></h1>
		</div>

		<button type="button" class="commerce2-summary-toggle" aria-expanded="false" aria-controls="commerce2-exit-cart">
			<span class="commerce2-summary-toggle-label"><?php echo KText::_('COMMERCE2_EXIT_YOUR_CART', 'Your cart');?></span>
			<?php if ($this->totalText !== '') { ?>
				<strong class="commerce2-summary-toggle-total"><?php echo $this->totalText;?></strong>
			<?php } else { ?>
				<span class="cb-hint"><?php echo hsc($this->countText);?></span>
			<?php } ?>
		</button>

		<div class="commerce2-checkout-grid<?php echo ($this->mayQuote || $this->isAgent) ? '' : ' commerce2-exit-grid-order-only';?>">

			<div class="commerce2-checkout-main commerce2-exit-paths">

				<?php if ($this->asksWhoFor) { ?>
					<?php // "Who is this for?" - a customer or yourself, only the chosen part shown ?>
					<?php $this->renderView('whofor'); ?>
				<?php } elseif ($this->exitChoices === array('customer')) { ?>
					<?php $this->renderView('agent'); ?>
				<?php } else { ?>
					<?php $this->renderView('self'); ?>
				<?php } ?>

			</div>

			<?php $this->renderView('cart'); ?>

		</div>

	<?php } ?>

</div>

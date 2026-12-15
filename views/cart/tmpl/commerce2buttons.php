<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCart
 *
 * Additive Commerce 2 cart-exit entry. Rendered ONLY when the parallel Commerce 2 subsystem is switched on
 * (ConfigboxCommerce2Settings::isEnabled(), reflected in $this->showCommerce2Exit). Classic cart behaviour is
 * untouched when the mode is off — this template is not included at all in that case.
 */
?>
<div class="cart-buttons cart-buttons-commerce2">
	<a rel="nofollow" class="btn btn-primary button-commerce2-exit" href="<?php echo $this->urlCommerce2Exit;?>"><?php echo $this->showPricesOnRequest ? KText::_('COMMERCE2_STORE_EXIT_SELF_QUOTE') : KText::_('COMMERCE2_STORE_EXIT_CTA');?></a>
</div>

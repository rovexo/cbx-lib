<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCart
 *
 * The cart's figures after a quantity change (cart::reloadCartSummary with part=lines): the lines and the
 * summary. cart.js takes from it the parts marked data-cart-swap and the summary's figures, and the cart's ways
 * out where they are others now (the line whose prices are hidden is gone: the cart can be ordered); the rest of
 * the page stays as it is.
 */
if (empty($this->cart) || empty($this->cart->positions)) {
	return;
}
$this->renderView('positions');
?>
<div class="wrapper-cart-summary">
	<?php $this->renderView('summary'); ?>
</div>
<?php
if (!$this->inPunchout) {
	$this->renderView('cartbuttons');
	if ($this->primaryExit) {
		$this->renderView('phonebar');
	}
}

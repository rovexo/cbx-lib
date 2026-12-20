<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCart
 *
 * The large ways out of the cart with Commerce on: "Checkout" into the checkout and "Request a quote" to the quote
 * request - those of $this->waysOut with the kind "button". Rendered by cartbuttons.php. The first is the primary button
 * where no classic button stands before it.
 *
 * data-cb-sign-in-first: the store wants a sign-in before this one; configbox/cart opens it in a dialog and goes on
 * afterwards. Without the script the page itself sends the visitor to the sign-in and back.
 */
$isPrimary = !$this->showClassicCartButtons || (!$this->canCheckout && !$this->canRequestQuote);
?>
<div class="cart-buttons cart-buttons-commerce2">
	<?php foreach ($this->waysOut as $way) {
		if ($way['kind'] !== 'button') {
			continue;
		} ?>
		<a rel="nofollow" class="cb-btn <?php echo $isPrimary ? 'cb-btn-primary' : 'cb-btn-outline';?> cb-btn-lg <?php echo hsc($way['cssClass']);?>" href="<?php echo hsc($way['href']);?>"<?php foreach ($way['attributes'] as $name => $value) { echo ' '.hsc($name).'="'.hsc($value).'"'; } ?>><?php echo hsc($way['label']);?><?php echo ($way['icon'] !== '') ? ConfigboxStorefrontIconHelper::get($way['icon']) : '';?></a>
		<?php $isPrimary = false; ?>
	<?php } ?>
</div>

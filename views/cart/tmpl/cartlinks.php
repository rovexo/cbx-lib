<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCart
 *
 * The quiet ways out of the cart, below the buttons: "Save cart for later" and, for a visitor, "Already have an account?
 * Sign in" - those of $this->waysOut with the kind "link". Both open a dialog over the cart (configbox/saveorder by
 * data-cb-save-cart, configbox/cart by data-cb-cart-sign-in) and lead to a page without JavaScript.
 */
$links = array_filter($this->waysOut, function($way) { return $way['kind'] === 'link'; });
if (!$links) {
	return;
}
?>
<ul class="cb-cart-links">
	<?php foreach ($links as $way) { ?>
		<li>
			<?php if (!empty($way['lead'])) { ?><span class="cb-cart-links-lead"><?php echo hsc($way['lead']);?></span><?php } ?>
			<a rel="nofollow" class="cb-link <?php echo hsc($way['cssClass']);?>" href="<?php echo hsc($way['href']);?>"<?php foreach ($way['attributes'] as $name => $value) { echo ' '.hsc($name).'="'.hsc($value).'"'; } ?>><?php echo hsc($way['label']);?></a>
		</li>
	<?php } ?>
</ul>

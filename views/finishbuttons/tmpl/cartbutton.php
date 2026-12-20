<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Add to cart" (default.php)
 *
 * @var ConfigboxViewFinishbuttons $this
 */
?>
<a rel="nofollow" role="button" href="#" class="<?php echo hsc($this->cartClasses);?>" data-testid="finish-add-to-cart">
	<?php if ($this->showIcons) { ?><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg><?php } ?>
	<span class="cb-btn-label-idle"><?php echo KText::_('Add to cart');?></span>
	<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('ADD_TO_CART_BUSY', 'Adding to cart…'));?>"></span>
</a>

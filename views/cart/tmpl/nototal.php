<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCart
 *
 * In place of the figures where a product in the cart hides its price: there is no total, and whether it comes with a
 * quote ($this->noTotalSentence, ConfigboxBuyingOptions::getNoTotalSentence()). Part of the summary, so it is there
 * again after a quantity change reloaded that.
 */
?>
<p class="cb-notice cb-cart-no-total"><?php echo hsc($this->noTotalSentence);?></p>

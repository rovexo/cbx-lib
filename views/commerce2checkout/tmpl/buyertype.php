<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * "I'm buying as" at the start of section 1 (ConfigboxBuyerType): the block ConfigboxViewCommerce2Buyertype
 * ($this->getBuyerTypeHtml(); override templates/commerce2buyertype/<part>.php to change it everywhere, or this part to
 * change it in the checkout only). A quote's checkout has no choice - the quote was made for one or the other
 * ($this->buyerTypeQuoteLine: "Quote for a company").
 */
if ($this->buyerTypeQuoteLine !== '') { ?>
	<p class="cb-buyer-type-quote-line" data-cb-buyer-type-quote="<?php echo hsc($this->buyer ? $this->buyer->type : '');?>"><?php echo hsc($this->buyerTypeQuoteLine);?></p>
	<?php
	return;
}
echo $this->getBuyerTypeHtml();

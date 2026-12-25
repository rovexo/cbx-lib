<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Partner
 *
 * "I'm buying as" in the dialog "Add to a quote", for a new quote of the buyer's own (ConfigboxBuyerType): the same
 * block as the checkout's and the quote request's (ConfigboxViewCommerce2Buyertype, $this->dialogBuyerTypeHtml). The
 * answer is frozen into the new quote. Override templates/commerce2buyertype/<part>.php to change the block
 * everywhere, or this part for the dialog only. Not shown where somebody of a sales partner quotes for a customer.
 */
echo $this->dialogBuyerTypeHtml;

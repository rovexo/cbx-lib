<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Exit
 *
 * "I'm buying as" in the quote request (ConfigboxBuyerType): the same block as the checkout's
 * (ConfigboxViewCommerce2Buyertype, $this->getBuyerTypeHtml()). The answer is frozen into the quote and carried into the
 * order when the quote is accepted - no switch then. Override templates/commerce2buyertype/<part>.php to change the
 * block everywhere, or this part for the quote request only.
 */
echo $this->getBuyerTypeHtml();

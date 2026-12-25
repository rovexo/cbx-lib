<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "You buy as" on the customer area's Overview (ConfigboxBuyerType): the choice the checkout and the quote request start
 * with, and "Change" to make another one here (the block ConfigboxViewCommerce2Buyertype, $this->buyerTypeHtml). Saved
 * without a page load (configbox/xhrforms). A company account's member, a sales partner's person or a PunchOut buyer
 * always buys as the company: the card says so and has nothing to change.
 *
 * @var $this ConfigboxViewCommerce2customer
 */
if ($this->buyerTypeHtml === '') {
	return;
}
?>
<form method="post" action="<?php echo hsc($this->urlSaveBuyerType);?>" class="cb-card c2p-card c2p-form commerce2-buyer-type-card"<?php echo ConfigboxXhrFormHelper::getFormAttributes('buyertype');?>>
	<div class="c2p-card-head">
		<h2><?php echo KText::_('BUYER_TYPE_CARD_TITLE', 'You buy as');?></h2>
	</div>
	<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
	<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
	<?php echo $this->buyerTypeHtml;?>
</form>

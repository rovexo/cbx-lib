<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Requested as" (ConfigboxBuyerType): a private person or a company, frozen when the quote was made, with where it came from and that it is carried into the order.
 * The panel itself is ConfigboxViewAdminbuyertype (override templates/adminbuyertype/default.php to change it everywhere,
 * or this part to change it here only).
 *
 * Uses $this->buyerTypeHtml, in a box of its own like the page's other sections (cb-doc-box).
 *
 * @var $this ConfigboxViewQuote
 */
if ($this->buyerTypeHtml === '') {
	return;
}
?>
<section class="cb-doc-box mb-3 cb-quote-buyer-type">
	<h3 class="cb-doc-heading"><?php echo hsc(KText::_('BUYER_TYPE_ADMIN_SECTION', 'Buyer'));?></h3>
	<?php echo $this->buyerTypeHtml;?>
</section>

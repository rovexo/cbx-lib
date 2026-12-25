<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Order
 *
 * "What happens next" in the withdrawal section, while confirming and after it: the store's text from Store information
 * ("What happens after a withdrawal") or the standard wording ($this->withdrawalAfterHtml, ConfigboxWithdrawal::getAfterHtml()).
 * Overridable alone: templates/commerce2order/withdrawalafter.php.
 */
if ($this->withdrawalAfterHtml === '') {
	return;
}
?>
<div class="commerce2-withdrawal-after">
	<strong class="commerce2-withdrawal-after-title"><?php echo hsc(KText::_('WITHDRAWAL_WHAT_HAPPENS_NEXT', 'What happens next'));?></strong>
	<div class="cb-legal-text commerce2-withdrawal-after-text"><?php echo $this->withdrawalAfterHtml;?></div>
</div>

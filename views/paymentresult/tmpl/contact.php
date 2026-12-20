<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewPaymentresult */

if (empty($this->shopData->shopemailsales)) {
	return;
}
?>
<p class="payment-result-contact">
	<?php echo KText::_('If you have any further questions please send an email to');?> <a href="mailto:<?php echo hsc($this->shopData->shopemailsales);?>"><?php echo hsc($this->shopData->shopemailsales);?></a><?php if (!empty($this->shopData->shopphonesales)) { ?> <?php echo hsc(KText::sprintf('or call us at %s', $this->shopData->shopphonesales));?><?php } ?>.
</p>

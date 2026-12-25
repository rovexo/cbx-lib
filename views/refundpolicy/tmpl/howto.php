<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "How to withdraw" under the withdrawal policy: online in the customer area for a signed-in customer
 * ($this->urlWithdrawOnline, '' for anybody else), the printable model form ($this->urlWithdrawalForm) and the store's
 * e-mail address ($this->storeEmail).
 *
 * @var $this ConfigboxViewRefundpolicy
 */
?>
<section class="cb-notice cb-legal-howto" aria-labelledby="cb-legal-howto-title">
	<strong class="cb-legal-howto-title" id="cb-legal-howto-title"><?php echo hsc(KText::_('LEGAL_HOW_TO_WITHDRAW', 'How to withdraw'));?></strong>
	<div class="cb-legal-howto-actions">
		<?php if ($this->urlWithdrawOnline !== '') { ?>
			<a class="cb-btn cb-btn-primary cb-legal-withdraw-online" href="<?php echo hsc($this->urlWithdrawOnline);?>"><?php echo hsc(KText::_('LEGAL_WITHDRAW_ONLINE', 'Withdraw online in your customer area'));?></a>
		<?php } ?>
		<a class="cb-link cb-legal-form-link" href="<?php echo hsc($this->urlWithdrawalForm);?>"><?php echo hsc(KText::_('LEGAL_MODEL_FORM_TO_PRINT', 'Model withdrawal form (to print)'));?></a>
	</div>
	<?php if ($this->storeEmail !== '') { ?>
		<p class="cb-legal-howto-mail"><?php echo hsc(sprintf(KText::_('LEGAL_WITHDRAW_BY_MAIL', 'Or tell us by e-mail to %s or by post – a clear statement is enough.'), $this->storeEmail));?></p>
	<?php } ?>
</section>

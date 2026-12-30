<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommercePayments
 *
 * The payments of the classic checkout (#__cbx_classic_payments) are not in this list: where there are any, a notice with
 * their number and the way to them (adminpayments). Nothing without any.
 */
if ($this->classicPaymentCount === 0) {
	return;
}
?>
<div class="alert alert-secondary d-flex flex-wrap align-items-center gap-2 py-2 cb-classic-payments-notice" data-classic-payments="<?php echo (int) $this->classicPaymentCount;?>">
	<span class="flex-grow-1">
		<?php echo hsc(sprintf(KText::_('COMMERCE2_PAYMENTS_CLASSIC_NOTICE', 'Payments of the classic checkout: %s. They are listed on a page of their own.'), (int) $this->classicPaymentCount));?>
	</span>
	<a class="btn btn-sm btn-outline-secondary ajax-target-link cb-classic-payments-open" href="<?php echo hsc($this->urlClassicPayments);?>"><?php echo KText::_('AGENT_ORDERS_OPEN', 'Show them');?></a>
</div>

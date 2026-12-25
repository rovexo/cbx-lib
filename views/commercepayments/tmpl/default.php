<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommercePayments
 *
 * Above the list, where the classic checkout's ledger holds payments, the part 'classicpayments'; then the standard
 * listing, its columns from the model's properties.
 */
?>
<?php $this->renderView('classicpayments'); ?>
<?php require(KPATH_LISTING_TMPL); ?>

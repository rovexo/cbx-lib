<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The dialog's form panel: what saving does, the sign-in for somebody with an account, and the customer form of Save
 * Order (fields and required ones as the customer fields' Save Order columns say). Problems stand under their field;
 * what is about no field stands in .cb-request-failure.
 *
 * Data: $this->customerFormHtml (rendered without the form's own sign-in line), $this->isSignedIn.
 *
 * @var $this ConfigboxViewSaveorder
 */
?>
<?php $this->renderView('intro'); ?>

<?php if ($this->isSignedIn == false) { ?>
	<?php $this->renderView('dialog_sign_in_prompt'); ?>
<?php } ?>

<div class="cb-save-cart-form">
	<?php echo $this->customerFormHtml; ?>
</div>

<div class="cb-notice cb-notice-danger cb-request-failure" role="alert" hidden="hidden" data-text-failed="<?php echo hsc(KText::_('A system error occurred. Please try again later.'));?>"></div>

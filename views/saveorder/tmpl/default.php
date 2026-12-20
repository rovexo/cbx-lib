<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewSaveorder */
?>
<div <?php echo $this->getViewAttributes();?> <?php echo $this->viewAttributes;?>>

	<h1 class="page-title page-title-save-order cb-request-title"><?php echo KText::_('Save Cart');?></h1>

	<?php $this->renderView('intro'); ?>

	<section class="cb-card wrapper-customer-form">
		<?php echo $this->customerFormHtml; ?>
	</section>

	<div class="cb-notice cb-notice-danger cb-request-failure" role="alert" hidden="hidden" data-text-failed="<?php echo hsc(KText::_('A system error occurred. Please try again later.'));?>"></div>

	<div class="cb-request-buttons buttons">
		<a class="cb-btn cb-btn-outline button-back" href="<?php echo $this->urlCart;?>"><?php echo KText::_('Back');?></a>
		<button type="button" class="cb-btn cb-btn-primary button-save-order trigger-save-order"><?php echo KText::_('Save');?></button>
	</div>


	<?php // Empty unless a store overrides the part tracking_code.php (the view renders it into $trackingCode). ?>
	<?php echo $this->trackingCode;?>

</div>

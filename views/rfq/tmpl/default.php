<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewRfq */
?>
<div <?php echo $this->getViewAttributes();?> <?php echo $this->viewAttributes;?>>

	<h1 class="page-title page-title-rfq cb-request-title"><?php echo KText::_('Get a quotation');?></h1>

	<section class="cb-card wrapper-customer-form" aria-labelledby="cb-rfq-address-title">
		<h2 class="cb-title step-title" id="cb-rfq-address-title"><?php echo KText::_('Your address');?></h2>
		<?php echo $this->customerFormHtml; ?>
	</section>

	<section class="cb-card wrapper-comment-field">
		<label class="cb-label" for="comment"><?php echo KText::_('Comment');?> <span class="cb-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
		<textarea id="comment" class="cb-field" name="comment" rows="5"></textarea>
	</section>

	<div class="cb-notice cb-notice-danger cb-request-failure" role="alert" hidden="hidden" data-text-failed="<?php echo hsc(KText::_('A system error occurred. Please try again later.'));?>"></div>

	<div class="cb-request-buttons wrapper-buttons">
		<a class="cb-btn cb-btn-outline button-back" href="<?php echo $this->urlCart;?>"><?php echo KText::_('Back to cart');?></a>
		<button type="button" class="cb-btn cb-btn-primary button-get-quote trigger-request-quotation"><?php echo KText::_('Get Quote');?></button>
	</div>


	<?php // Empty unless a store overrides the part tracking_code.php (the view renders it into $trackingCode). ?>
	<?php echo $this->trackingCode;?>

</div>

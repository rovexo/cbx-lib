<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewRfqthankyou */
?>
<div <?php echo $this->getViewAttributes();?>>

	<section class="cb-card cb-request-thanks">

		<h1 class="page-title page-title-rfq cb-request-title"><?php echo KText::_('Thank you');?></h1>

		<?php if ($this->showQuotationDownload) { ?>
			<p class="quotation-download"><?php echo KText::_('Thank you, your quotation is ready to download.');?></p>
		<?php } ?>

		<?php if ($this->showQuotationEmail) { ?>
			<p class="quotation-email"><?php echo KText::_('Thank you for your quotation request. We sent you an email with your quotation attached.');?></p>
		<?php } ?>

		<?php if ($this->showRequestConfirmation) { ?>
			<p class="request-confirmation"><?php echo KText::_('Thank you for your quotation request. We will process your request and get back to you.');?></p>
		<?php } ?>

		<?php if ($this->showQuotationDownload || $this->showContinueButton || $this->showAccountLink) { ?>
			<div class="cb-request-buttons">
				<?php if ($this->showQuotationDownload) { ?>
					<a class="cb-btn cb-btn-primary button-quotation-download" download href="<?php echo $this->urlQuotationDownload;?>"><?php echo KText::_('Download');?></a>
				<?php } ?>
				<?php if ($this->showContinueButton) { ?>
					<a class="cb-btn cb-btn-outline button-continue-shopping" href="<?php echo $this->urlContinueShopping;?>"><?php echo KText::_('Continue Shopping');?></a>
				<?php } ?>
				<?php if ($this->showAccountLink) { ?>
					<a class="cb-btn cb-btn-outline button-account" href="<?php echo $this->urlAccount;?>"><?php echo KText::_('Go to account page');?></a>
				<?php } ?>
			</div>
		<?php } ?>

	</section>

	<div class="tracking-code">
		<?php echo $this->trackingCode;?>
	</div>

</div>

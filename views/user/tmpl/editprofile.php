<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewUser */
?>
<div <?php echo $this->getViewAttributes();?> <?php echo $this->viewAttributes;?>>
<div class="cb-account-page">

	<h1 class="page-title cb-account-title"><?php echo KText::_('Your delivery and billing information')?></h1>

	<div class="cb-card cb-profile-card">

		<?php echo $this->customerFormHtml;?>

		<div class="cb-profile-buttons">
			<button type="button" class="cb-btn cb-btn-primary button-save trigger-store-customer-form">
				<span class="cb-btn-label-idle"><?php echo KText::_('Save');?></span>
				<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('XHRFORM_SAVING', 'Saving…'));?>"></span>
			</button>
			<a rel="nofollow" class="cb-btn cb-btn-outline" href="<?php echo hsc($this->urlCustomerAccount);?>"><?php echo KText::_('Close');?></a>
		</div>

	</div>

</div>
</div>

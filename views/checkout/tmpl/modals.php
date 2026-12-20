<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCheckout */
?>
<div class="modal fade" tabindex="-1" id="modal-terms" aria-labelledby="modal-terms-title" aria-hidden="true">
	<div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
		<div class="modal-content">
			<div class="modal-header">
				<h2 class="modal-title" id="modal-terms-title"><?php echo KText::_('Terms and Conditions');?></h2>
				<button type="button" class="cb-icon-btn" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('Close'));?>"><?php echo ConfigboxStorefrontIconHelper::get('close');?></button>
			</div>
			<div class="modal-body cb-checkout-legal">
				<?php echo $this->termsHtml;?>
			</div>
		</div>
	</div>
</div>

<div class="modal fade" tabindex="-1" id="modal-refund-policy" aria-labelledby="modal-refund-policy-title" aria-hidden="true">
	<div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
		<div class="modal-content">
			<div class="modal-header">
				<h2 class="modal-title" id="modal-refund-policy-title"><?php echo KText::_('Refund Policy');?></h2>
				<button type="button" class="cb-icon-btn" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('Close'));?>"><?php echo ConfigboxStorefrontIconHelper::get('close');?></button>
			</div>
			<div class="modal-body cb-checkout-legal">
				<?php echo $this->refundPolicyHtml;?>
			</div>
		</div>
	</div>
</div>

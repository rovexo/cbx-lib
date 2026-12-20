<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewPaymentresult
 *
 * The payment finishes on this page: configbox/paymentResult requires the module data-client-module, hands it
 * .cbx-onsite-payment with the other data-* values (data-billing-details: $this->billingDetails, the order's billing
 * address for the provider's fields), and writes what it reports into .cbx-onsite-message-error.
 */
?>
<div class="cbx-onsite-messages" aria-live="polite">
	<div class="cb-payment-message cbx-onsite-message-error" tabindex="-1" hidden="hidden"><?php echo ConfigboxStorefrontIconHelper::get('alert');?><p></p></div>
</div>

<div class="cbx-onsite-payment"
     data-client-module="<?php echo hsc($this->clientModuleId);?>"
     data-client-config="<?php echo hsc(json_encode($this->clientConfig));?>"
     data-texts="<?php echo hsc(json_encode($this->onsiteTexts));?>"
     data-billing-details="<?php echo hsc(json_encode($this->billingDetails ? $this->billingDetails : new stdClass()));?>"
     data-return-url="<?php echo hsc($this->onsiteReturnUrl);?>"><p class="cb-hint"><?php echo KText::_('COMMERCE2_PAYMENT_BRIDGE_LOADING');?></p></div>

<?php if ($this->providerDrawsFields) { ?>
	<p class="cb-hint cb-payment-trust"><?php echo ConfigboxStorefrontIconHelper::get('lock');?><span><?php echo KText::_('COMMERCE2_PAYMENT_CARD_DIRECT', 'Your card details go straight to the payment provider.');?></span></p>
<?php } ?>

<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Payment
 *
 * Paying with PayPal in the shop. configbox/payments/paypalfields puts PayPal's buttons into [data-paypal="wallet"] and
 * PayPal's card fields into [data-paypal="number|expiry|cvv"] - frames of PayPal's, so card data never passes through this
 * page. The card form shows only where the store's PayPal account takes cards.
 */
$fields = array(
	'number' => array('', KText::_('COMMERCE2_PAYMENT_CARD_NUMBER'), KText::_('COMMERCE2_PAYMENT_CARD_NUMBER_INVALID')),
	'expiry' => array(' cb-card-field-half', KText::_('COMMERCE2_PAYMENT_CARD_EXPIRY'), KText::_('COMMERCE2_PAYMENT_CARD_EXPIRY_INVALID', 'Enter month and year, for example 08/29.')),
	'cvv'    => array(' cb-card-field-half', KText::_('COMMERCE2_PAYMENT_CARD_CVC'), KText::_('COMMERCE2_PAYMENT_CARD_CVC_INVALID', 'Enter the 3 or 4 digits of the security code.')),
);
?>
<section class="cb-card cb-payment-card commerce2-payment-form-card commerce2-paypal-card">

	<h2 class="cb-title"><?php echo KText::_('COMMERCE2_PAYMENT_PAYPAL_CHOOSE', 'Choose how to pay');?></h2>

	<?php $this->renderView('message');?>

	<div class="commerce2-paypal-wallet is-loading" data-paypal="wallet" aria-busy="true"></div>

	<form class="commerce2-card-form cb-payment-form commerce2-paypal-card-form" method="post" novalidate="novalidate" hidden="hidden">

		<h3 class="commerce2-paypal-or"><?php echo KText::_('COMMERCE2_PAYMENT_PAYPAL_OR_CARD', 'Or pay by card');?></h3>

		<div class="cb-card-fields">
			<?php foreach ($fields as $name => $field) { ?>
				<div class="cb-card-field<?php echo $field[0];?>" data-paypal-field="<?php echo hsc($name);?>">
					<span class="commerce2-paypal-label"><?php echo hsc($field[1]);?></span>
					<div class="commerce2-paypal-frame" data-paypal="<?php echo hsc($name);?>"></div>
					<p class="cb-error-text" role="alert" data-message="<?php echo hsc($field[2]);?>"></p>
				</div>
			<?php } ?>
		</div>

		<?php $this->renderView('paybutton');?>

		<p class="cb-hint cb-payment-trust"><?php echo ConfigboxStorefrontIconHelper::get('lock');?><span><?php echo KText::_('COMMERCE2_PAYMENT_CARD_DIRECT', 'Your card details go straight to the payment provider.');?></span></p>

	</form>

</section>

<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * Section 1, the shipping address: for a customer who is signed in first who it is, with "Sign out" (part 'signedin'), then "I'm buying as" (part 'buyertype'), then where the order's e-mails go ($this->contactEmail, shown where
 * $this->contactEmailKnown, else asked for in the field contact_email; getOrderMailsSentence()), the saved addresses (part
 * 'savedaddresses', $this->addresses, $this->selectedShippingId) and a new one (part 'newaddress').
 */
$this->sectionKey = 'shipping';
$this->sectionNumber = 1;
$this->sectionTitle = KText::_('COMMERCE2_CHECKOUT_STEP_SHIPPING');
?>
<section class="cb-card cb-section commerce2-section" data-section="shipping" aria-labelledby="commerce2-section-title-shipping">
	<?php $this->renderView('sectionhead'); ?>
	<div class="commerce2-section-body">

		<?php if (!$this->isGuest) { $this->renderView('signedin'); } ?>

		<?php // "I'm buying as" comes first: it decides the company fields, the prices with or without VAT and the texts ?>
		<?php $this->renderView('buyertype'); ?>

		<?php if ($this->isGuest) { ?>
			<?php // The e-mail address is among the visitor's details ?>
		<?php } elseif ($this->contactEmailKnown) { ?>
			<div class="commerce2-field commerce2-order-mails" data-order-mails-to="<?php echo hsc($this->contactEmail);?>">
				<p class="cb-label commerce2-order-mails-label"><?php echo KText::_('COMMERCE2_CHECKOUT_ORDER_MAILS', 'Order e-mails');?></p>
				<p class="commerce2-order-mails-to"><?php echo $this->getOrderMailsSentence();?></p>
			</div>
		<?php } else { ?>
			<div class="commerce2-field">
				<label class="cb-label" for="contact_email"><?php echo KText::_('COMMERCE2_CHECKOUT_CONTACT_EMAIL');?></label>
				<input class="cb-field" type="email" id="contact_email" name="contact_email" autocomplete="shipping email" inputmode="email" autocapitalize="off" spellcheck="false" value="<?php echo hsc($this->contactEmail);?>" data-required="1" data-validate="email" aria-required="true" aria-describedby="contact_email_hint contact_email_error"
					data-message-missing="<?php echo hsc(KText::_('COMMERCE2_FIELD_EMAIL_MISSING', 'Enter your e-mail address.'));?>"
					data-message-invalid="<?php echo hsc(KText::_('COMMERCE2_FIELD_EMAIL_INVALID', 'Enter a valid e-mail address, like name@example.com.'));?>" />
				<p class="cb-hint" id="contact_email_hint"><?php echo KText::_('COMMERCE2_CHECKOUT_CONTACT_EMAIL_HINT', 'The order e-mails go to this address, and your account keeps it.');?></p>
				<p class="cb-error-text commerce2-field-error" id="contact_email_error"></p>
			</div>
		<?php } ?>

		<?php
		$this->addressGroup = 'shipping';
		$this->renderView('savedaddresses');
		$this->newAddressPrefix = 'ship';
		$this->renderView('newaddress');
		?>
	</div>
</section>

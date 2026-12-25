<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What the visitor is told before they type (EU AI Act Art. 50: they are talking to an AI; GDPR Art. 13: who
 * processes what they write, and where the privacy policy is) - between the title bar and the messages.
 *
 * With the setting "Ask visitors to agree before the first message" it carries the "I agree" button and a one-line
 * reminder (.chatadvisor-notice-short) that replaces the full text (.chatadvisor-notice-full) once agreed:
 * chatadvisor.js keeps the input and the send button off until it is clicked, remembers the click in the
 * browser (localStorage `cbChatAdvisorConsent`) and sends consent=1 with every message - the endpoint refuses
 * a message without it (ConfigboxControllerChatadvisor::consentIsMissing()).
 *
 * Can be overridden alone: `data/customization/templates/chatadvisor/notice.php`. Keep the class
 * `chatadvisor-notice-agree` on the button if the store asks for consent; the texts are KText keys
 * (AI_NOTICE_*) a store can also change in overrides.ini.
 *
 * Getters: getProviderName(), getPrivacyPolicyUrl(), asksForConsent(), isOnCheckout() (the checkout and the quote
 * request, where the assistant fills in contact and address details).
 *
 * @var ConfigboxViewChatadvisor $this
 */
$providerName = $this->getProviderName();
$privacyUrl = $this->getPrivacyPolicyUrl();
?>
<div class="chatadvisor-notice" data-chatadvisor-notice>
	<p class="chatadvisor-notice-text chatadvisor-notice-full">
		<?php if ($providerName !== '') { ?>
			<?php echo hsc(sprintf(KText::_('AI_NOTICE_TEXT_PROVIDER', 'You are chatting with an AI assistant, not a person. What you write is processed by %s.'), $providerName));?>
		<?php } else { ?>
			<?php echo hsc(KText::_('AI_NOTICE_TEXT', 'You are chatting with an AI assistant, not a person. What you write is processed by an AI service.'));?>
		<?php } ?>
		<?php if ($this->isOnCheckout()) { ?>
			<?php echo hsc(KText::_('AI_NOTICE_CHECKOUT_DATA', 'You can give it your contact and address details to fill in this page. Please do not enter passwords or payment details.'));?>
		<?php } else { ?>
			<?php echo hsc(KText::_('AI_NOTICE_NO_PERSONAL_DATA', 'Please do not enter personal data such as your address or payment details.'));?>
		<?php } ?>
		<?php if ($privacyUrl !== '') { ?>
			<a class="chatadvisor-notice-link" href="<?php echo hsc($privacyUrl);?>" target="_blank" rel="noopener"><?php echo hsc(KText::_('AI_NOTICE_PRIVACY_LINK', 'Privacy policy'));?></a>
		<?php } ?>
	</p>
	<?php if ($this->asksForConsent()) { ?>
		<button type="button" class="chatadvisor-notice-agree cb-btn cb-btn-primary cb-btn-sm"><?php echo hsc(KText::_('AI_NOTICE_AGREE', 'I agree'));?></button>
		<?php // Once agreed (panel .is-consent-given) the notice shrinks to this one line ?>
		<p class="chatadvisor-notice-text chatadvisor-notice-short">
			<?php echo hsc(KText::_('AI_NOTICE_SHORT_ASSISTANT', 'AI assistant'));?>
			<?php if ($providerName !== '') { ?>
				· <?php echo hsc(sprintf(KText::_('AI_NOTICE_SHORT_PROVIDER', 'processed by %s'), $providerName));?>
			<?php } ?>
			<?php if ($privacyUrl !== '') { ?>
				· <a class="chatadvisor-notice-link" href="<?php echo hsc($privacyUrl);?>" target="_blank" rel="noopener"><?php echo hsc(KText::_('AI_NOTICE_PRIVACY_LINK', 'Privacy policy'));?></a>
			<?php } ?>
		</p>
	<?php } ?>
</div>

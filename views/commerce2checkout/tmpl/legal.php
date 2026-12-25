<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * The box to accept the store's texts before the order button, where the store asks for it
 * ($this->legalAcceptanceRequired), never ticked in advance. Its wording carries the links ($this->legalLinks: terms,
 * withdrawal policy, privacy policy - each opens its text in a dialog, part 'legaldialogs', or the page in a new tab):
 * "I accept the terms and conditions and have read the withdrawal policy. Our privacy policy explains how we use your
 * data." A business buyer ($this->isConsumer false) reads the wording without the withdrawal policy - both are printed,
 * data-cb-consumer-only / data-cb-business-only, and the page's script (configbox/commerce2checkout) shows the one that
 * fits when the billing address changes. The link words are marked inside each sentence ({terms}…{/terms}), so a
 * language words them in its own grammar (ConfigboxLegalAcceptance::linkMarkedText()). The server checks the box again (ConfigboxLegalAcceptance); the field's name is
 * ConfigboxLegalAcceptance::REQUEST_FIELD, data-required makes the page's check ask for it.
 */
if (!$this->legalAcceptanceRequired) {
	return;
}

// The links in the wording: each opens its text in a dialog, or the page in a new tab; plain words where the store wrote none
$links = array();
foreach (array('terms', 'withdrawal', 'privacy') as $key) {
	if (!empty($this->legalLinks[$key])) {
		$item = $this->legalLinks[$key];
		$links[$key] = '<a class="cb-link cb-link-inline commerce2-legal-link commerce2-legal-link-'.hsc($key).'" href="'.hsc($item['url']).'" target="_blank" rel="noopener"'
			.(($item['html'] !== '') ? ' data-cb-legal-dialog="'.hsc($key).'"' : '').'>';
	}
}
// The privacy sentence stands always - a link where the store has a privacy policy, plain words otherwise
$privacy = ConfigboxLegalAcceptance::linkMarkedText(KText::_('LEGAL_ACCEPT_PRIVACY_TEXT', 'Our {privacy}privacy policy{/privacy} explains how we use your data.'), $links);
?>
<div class="commerce2-legal" data-legal-required="1">
	<div class="commerce2-field commerce2-legal-accept">
		<label class="cb-check" for="commerce2-legal-accept">
			<input type="checkbox" id="commerce2-legal-accept" class="commerce2-legal-accept-input" name="<?php echo ConfigboxLegalAcceptance::REQUEST_FIELD;?>" value="1"
				data-required="1" data-message-missing="<?php echo hsc(ConfigboxLegalAcceptance::getRefusal());?>" aria-describedby="commerce2-legal-accept_error" />
			<span class="commerce2-legal-accept-text">
				<span data-cb-consumer-only="1"<?php echo $this->isConsumer ? '' : ' hidden';?>><?php echo ConfigboxLegalAcceptance::linkMarkedText(KText::_('LEGAL_ACCEPT_CONSUMER_TEXT', 'I accept the {terms}terms and conditions{/terms} and have read the {withdrawal}withdrawal policy{/withdrawal}.'), $links);?></span>
				<span data-cb-business-only="1"<?php echo $this->isConsumer ? ' hidden' : '';?>><?php echo ConfigboxLegalAcceptance::linkMarkedText(KText::_('LEGAL_ACCEPT_BUSINESS_TEXT', 'I accept the {terms}terms and conditions{/terms}.'), $links);?></span>
				<?php echo $privacy;?>
				<span class="commerce2-legal-required" aria-hidden="true">*</span>
			</span>
		</label>
		<p class="cb-error-text" id="commerce2-legal-accept_error"></p>
	</div>
</div>

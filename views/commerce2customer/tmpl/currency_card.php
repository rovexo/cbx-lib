<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Currency" - the preferred currency of the signed-in person's company (its administrators change it) or
 * of their own account, in the customer area (Company for a member of a company account, Addresses for
 * a personal account - ConfigboxViewCommerce2customer::$currencyTab) and the partner area (Company). Shared by both
 * views; they set $this->urlSaveCurrency and $this->currencyState (ConfigboxDocumentCurrency::getPreferenceState()).
 * Shown only where the store has more than one currency.
 *
 * @var $this ConfigboxViewCommerce2customer|ConfigboxViewCommerce2partner
 */
if (!ConfigboxDocumentCurrency::storeHasChoice() || empty($this->currencyState)) {
	return;
}
$state = $this->currencyState;
$forCompany = ($state['target'] === 'company');
?>
<?php // The overview's currency tile leads here (#commerce2-currency-form): configbox/storefrontarea brings a wanted form below the sticky header. ?>
<form method="post" action="<?php echo hsc($this->urlSaveCurrency);?>" class="cb-card c2p-card c2p-form commerce2-currency-form is-wanted" id="commerce2-currency-form"<?php echo ConfigboxXhrFormHelper::getFormAttributes('currency');?>>
	<h2><?php echo $forCompany ? KText::_('CURRENCY_CARD_TITLE_COMPANY', 'Your company\'s currency') : KText::_('CURRENCY_CARD_TITLE', 'Your currency');?></h2>
	<p class="c2p-muted c2p-form-intro commerce2-currency-intro"><?php echo $forCompany
		? hsc(sprintf(KText::_('CURRENCY_CARD_INTRO_COMPANY', 'Everybody who signs in for %s sees prices in this currency - in the catalog, the configurator, the cart and on new quotes. Quotes and orders you already have keep their currency.'), $state['companyName']))
		: KText::_('CURRENCY_CARD_INTRO', 'Once you are signed in, you see prices in this currency - in the catalog, the configurator, the cart and on new quotes. Quotes and orders you already have keep their currency.');?></p>

	<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
	<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
	<div class="c2p-grid">
		<div class="c2p-field c2p-col-12 c2p-field-currency">
			<label for="commerce2-preferred-currency"><?php echo KText::_('CURRENCY_PREFERRED_LABEL', 'Preferred currency');?></label>
			<?php if ($state['canEdit']) { ?>
				<span class="cb-select"><?php echo ConfigboxDocumentCurrency::renderPreferenceSelect('preferred_currency_id', 'commerce2-preferred-currency', $state['currentId'], 'cb-field').ConfigboxStorefrontIconHelper::get('chevron-down');?></span>
			<?php } else { ?>
				<span class="cb-select"><?php echo str_replace('<select ', '<select disabled="disabled" aria-describedby="commerce2-preferred-currency-hint" ', ConfigboxDocumentCurrency::renderPreferenceSelect('preferred_currency_id', 'commerce2-preferred-currency', $state['currentId'], 'cb-field')).ConfigboxStorefrontIconHelper::get('chevron-down');?></span>
				<div class="c2p-muted commerce2-currency-hint" id="commerce2-preferred-currency-hint"><?php echo KText::_('CURRENCY_PREFERRED_ADMIN_ONLY', 'Only an administrator of your company account can change its currency.');?></div>
			<?php } ?>
		</div>
	</div>
	<?php if ($state['canEdit']) { ?>
		<div class="c2p-form-actions">
			<button type="submit" class="cb-btn cb-btn-primary commerce2-currency-save">
				<?php echo KText::_('Save');?>
			</button>
		</div>
	<?php } ?>
</form>

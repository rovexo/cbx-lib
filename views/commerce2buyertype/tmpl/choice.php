<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Buyertype
 *
 * The two options, required: "A private person" (for yourself, prices include VAT) and "A company" (with its name and VAT
 * ID). Both radios post buyer_type. Nothing chosen when "Place order" is pressed: the first option is marked
 * (aria-invalid) and the message line under the options says so; the page's error summary links to it.
 */
$options = array(
	ConfigboxBuyerType::TYPE_PRIVATE => array(KText::_('BUYER_TYPE_OPTION_PRIVATE', 'A private person'), KText::_('BUYER_TYPE_OPTION_PRIVATE_HINT', 'For yourself. Prices include VAT.')),
	ConfigboxBuyerType::TYPE_COMPANY => array(KText::_('BUYER_TYPE_OPTION_COMPANY', 'A company'), KText::_('BUYER_TYPE_OPTION_COMPANY_HINT', 'For your business, with its name and VAT ID.')),
);
$errorId = $this->getId('private').'_error';
?>
<fieldset class="cb-buyer-type-choice" role="radiogroup" aria-required="true">
	<legend class="cb-label cb-buyer-type-legend"><?php echo KText::_('BUYER_TYPE_LEGEND', 'I\'m buying as');?> <span aria-hidden="true">*</span></legend>
	<div class="cb-buyer-type-options">
		<?php foreach ($options as $value => $texts) { ?>
			<label class="cb-option cb-buyer-type-option" for="<?php echo hsc($this->getId($value));?>">
				<input type="radio" id="<?php echo hsc($this->getId($value));?>" name="buyer_type" value="<?php echo hsc($value);?>" aria-describedby="<?php echo hsc($errorId);?>"<?php echo ($this->chosen === $value) ? ' checked="checked"' : '';?> />
				<span class="cb-option-text">
					<span class="cb-option-title"><?php echo hsc($texts[0]);?></span>
					<span class="cb-option-hint"><?php echo hsc($texts[1]);?></span>
				</span>
			</label>
		<?php } ?>
	</div>
	<p class="cb-error-text commerce2-field-error cb-buyer-type-error" id="<?php echo hsc($errorId);?>"></p>
</fieldset>

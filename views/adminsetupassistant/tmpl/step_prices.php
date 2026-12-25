<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Languages, currencies and prices ($this->stepData, ConfigboxSetupStepPrices::prepare()): the languages, the main
 * currency (searchable), the other currencies with their rate, with or without VAT, and the standard VAT rate.
 *
 * Posted: languages[], base_currency, currency_code[], currency_rate[], price_display (b2b | b2c), vat_rate.
 * WordPress keeps the languages, Magento the currencies and prices: those parts are left out there
 * (ConfigboxSetupStepPrices::asksLanguages(), asksPrices()).
 * Hooks: .cb-sa-currency-rows, .cb-sa-currency-add, .cb-sa-currency-remove, template.cb-sa-currency-row-template.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$data = $this->stepData;
$disabled = $this->mayAct ? '' : ' disabled';
$currencyRow = function ($code, $rate, $choices) use ($data, $disabled) {
	ob_start();
	?>
	<tr class="cb-sa-currency-row">
		<td>
			<select class="form-select make-me-chosen" name="currency_code[]" aria-label="<?php echo hsc(KText::_('SETUP_STEP_PRICES_CURRENCY', 'Currency'));?>"<?php echo $disabled;?>>
				<option value=""></option>
				<?php foreach ($choices as $choiceCode => $label) { ?>
					<option value="<?php echo hsc($choiceCode);?>"<?php echo ($choiceCode === $code) ? ' selected' : '';?>><?php echo hsc($label);?></option>
				<?php } ?>
			</select>
		</td>
		<td>
			<div class="input-group">
				<span class="input-group-text">1 <?php echo hsc($data['baseCode']);?> =</span>
				<input class="form-control" type="text" inputmode="decimal" name="currency_rate[]" value="<?php echo hsc($rate);?>" aria-label="<?php echo hsc(KText::_('SETUP_STEP_PRICES_RATE', 'Rate'));?>"<?php echo $disabled;?>>
			</div>
		</td>
		<td class="cb-sa-currency-actions">
			<button type="button" class="btn btn-outline-secondary btn-sm cb-sa-currency-remove"<?php echo $disabled;?>><?php echo KText::_('SETUP_REMOVE', 'Remove');?></button>
		</td>
	</tr>
	<?php
	return ob_get_clean();
};
?>
<div class="cb-sa-prices">

	<?php if ($data['asksLanguages']) { ?>
	<fieldset class="cb-sa-field" data-property="languages" data-label="<?php echo hsc(KText::_('SETUP_STEP_PRICES_LANGUAGES', 'Languages'));?>">
		<legend class="property-label"><?php echo KText::_('SETUP_STEP_PRICES_LANGUAGES', 'Languages');?></legend>
		<div class="cb-sa-checks">
			<?php foreach ($data['languages'] as $tag => $language) { ?>
				<div class="form-check">
					<input class="form-check-input" type="checkbox" name="languages[]" value="<?php echo hsc($tag);?>" id="cb-sa-language-<?php echo hsc($tag);?>"<?php echo $language['checked'] ? ' checked' : '';?><?php echo $disabled;?>>
					<label class="form-check-label" for="cb-sa-language-<?php echo hsc($tag);?>"><?php echo hsc($language['label']);?></label>
				</div>
			<?php } ?>
		</div>
		<p class="form-text"><?php echo KText::_('SETUP_STEP_PRICES_LANGUAGES_HELP', 'Each text you write gets one field per language.');?></p>
		<div class="cb-sa-field-error text-danger" id="cb-sa-error-languages" role="alert"></div>
	</fieldset>
	<?php } ?>

	<?php if ($data['asksPrices']) { ?>
	<div class="cb-sa-field" data-property="base_currency" data-label="<?php echo hsc(KText::_('SETUP_STEP_PRICES_MAIN_CURRENCY', 'Main currency'));?>">
		<label class="form-label property-label" for="cb-sa-base-currency"><?php echo KText::_('SETUP_STEP_PRICES_MAIN_CURRENCY', 'Main currency');?></label>
		<select class="form-select make-me-chosen cb-sa-base-currency" name="base_currency" id="cb-sa-base-currency"<?php echo $disabled;?>>
			<?php foreach ($data['currencyChoices'] as $code => $label) { ?>
				<option value="<?php echo hsc($code);?>"<?php echo ($code === $data['baseCode']) ? ' selected' : '';?>><?php echo hsc($label);?></option>
			<?php } ?>
		</select>
		<p class="form-text"><?php echo KText::_('SETUP_STEP_PRICES_MAIN_HELP', 'You enter every price in it.');?></p>
		<div class="cb-sa-field-error text-danger" id="cb-sa-error-base_currency" role="alert"></div>
	</div>

	<div class="cb-sa-field" data-property="currency_code" data-label="<?php echo hsc(KText::_('SETUP_STEP_PRICES_MORE_CURRENCIES', 'More currencies for customers'));?>">
		<p class="property-label"><?php echo KText::_('SETUP_STEP_PRICES_MORE_CURRENCIES', 'More currencies for customers');?></p>
		<table class="table cb-sa-currencies<?php echo $data['others'] ? '' : ' is-empty';?>">
			<thead>
				<tr>
					<th scope="col"><?php echo KText::_('SETUP_STEP_PRICES_CURRENCY', 'Currency');?></th>
					<th scope="col"><?php echo hsc(str_replace('{code}', $data['baseCode'], KText::_('SETUP_STEP_PRICES_RATE_PER', 'Rate per 1 {code}')));?></th>
					<th scope="col"><span class="visually-hidden"><?php echo KText::_('SETUP_REMOVE', 'Remove');?></span></th>
				</tr>
			</thead>
			<tbody class="cb-sa-currency-rows">
				<?php foreach ($data['others'] as $other) { echo $currencyRow($other['code'], $other['rate'], $data['currencyChoices']); } ?>
			</tbody>
		</table>
		<template class="cb-sa-currency-row-template"><?php echo $currencyRow('', '', $data['currencyChoices']);?></template>
		<?php if ($this->mayAct) { ?>
			<button type="button" class="btn btn-outline-primary btn-sm cb-sa-currency-add"><span class="fa fa-plus" aria-hidden="true"></span> <?php echo KText::_('SETUP_STEP_PRICES_ADD_CURRENCY', 'Add a currency');?></button>
		<?php } ?>
		<div class="cb-sa-field-error text-danger" id="cb-sa-error-currency_code" role="alert"></div>
	</div>

	<fieldset class="cb-sa-field cb-radio-stacked" data-property="price_display" data-label="<?php echo hsc(KText::_('SETUP_STEP_PRICES_SHOWN', 'How prices are shown'));?>">
		<legend class="property-label"><?php echo KText::_('SETUP_STEP_PRICES_SHOWN', 'How prices are shown');?></legend>
		<div class="form-check">
			<input class="form-check-input" type="radio" name="price_display" value="b2c" id="cb-sa-price-b2c"<?php echo $data['b2b'] ? '' : ' checked';?><?php echo $disabled;?>>
			<label class="form-check-label" for="cb-sa-price-b2c"><strong><?php echo KText::_('SETUP_STEP_PRICES_WITH_VAT', 'With VAT');?></strong> – <?php echo KText::_('SETUP_STEP_PRICES_WITH_VAT_TEXT', 'for consumers, the price they pay');?></label>
		</div>
		<div class="form-check">
			<input class="form-check-input" type="radio" name="price_display" value="b2b" id="cb-sa-price-b2b"<?php echo $data['b2b'] ? ' checked' : '';?><?php echo $disabled;?>>
			<label class="form-check-label" for="cb-sa-price-b2b"><strong><?php echo KText::_('SETUP_STEP_PRICES_WITHOUT_VAT', 'Without VAT');?></strong> – <?php echo KText::_('SETUP_STEP_PRICES_WITHOUT_VAT_TEXT', 'for businesses, VAT is added at checkout');?></label>
		</div>
		<div class="cb-sa-field-error text-danger" id="cb-sa-error-price_display" role="alert"></div>
	</fieldset>

	<div class="cb-sa-field" data-property="vat_rate" data-label="<?php echo hsc(KText::_('SETUP_STEP_PRICES_VAT_RATE', 'Standard VAT rate'));?>">
		<label class="form-label property-label" for="cb-sa-vat-rate"><?php echo KText::_('SETUP_STEP_PRICES_VAT_RATE', 'Standard VAT rate');?></label>
		<div class="input-group cb-sa-short">
			<input class="form-control" type="text" inputmode="decimal" name="vat_rate" id="cb-sa-vat-rate" value="<?php echo hsc($data['vatRate']);?>" aria-describedby="cb-sa-error-vat_rate cb-sa-vat-help"<?php echo $disabled;?>>
			<span class="input-group-text">%</span>
		</div>
		<p class="form-text" id="cb-sa-vat-help"><?php echo $data['rateFromCountry'] ? KText::_('SETUP_STEP_PRICES_VAT_FROM_COUNTRY', 'Your country’s standard rate, put into every tax class. Goods taxed differently get their rate in the tax classes.') : KText::_('SETUP_STEP_PRICES_VAT_HELP', 'Put into every tax class. Goods taxed differently get their rate in the tax classes.');?></p>
		<div class="cb-sa-field-error text-danger" id="cb-sa-error-vat_rate" role="alert"></div>
	</div>
	<?php } ?>

</div>

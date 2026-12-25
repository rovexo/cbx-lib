<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewWithdrawalform
 *
 * The statutory model withdrawal form (Directive 2011/83/EU, Annex I(B)), addressed to the store ($this->traderLines),
 * with a line to write on after each field ($this->fields: the goods or service, ordered on, received on, name,
 * address, signature, date).
 */
?>
<div class="cb-withdrawal-form">
	<p class="cb-withdrawal-form-intro"><?php echo hsc(KText::_('WITHDRAWAL_FORM_INTRO', '(complete and return this form only if you wish to withdraw from the contract)'));?></p>
	<p class="cb-withdrawal-form-to">
		<strong><?php echo hsc(KText::_('WITHDRAWAL_FORM_TO', 'To:'));?></strong><br>
		<?php echo implode('<br>', array_map('hsc', $this->traderLines));?>
	</p>
	<p class="cb-withdrawal-form-declaration"><?php echo hsc($this->declaration);?></p>
	<?php foreach ($this->fields as $label) { ?>
		<p class="cb-withdrawal-form-field"><?php echo hsc(rtrim($label, ': ').':');?></p>
		<div class="cb-withdrawal-form-blank" aria-hidden="true"></div>
	<?php } ?>
	<p class="cb-hint cb-withdrawal-form-footnote"><?php echo hsc($this->footnote);?></p>
</div>

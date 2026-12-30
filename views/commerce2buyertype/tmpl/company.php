<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Buyertype
 *
 * For "a company": the company name (required; it goes onto the billing address) and the VAT ID (optional - without
 * one VAT is charged). Hidden for "a private person" (the fields are not checked then). Under them what the EU's VIES
 * service said about the VAT ID (part 'vatnotice'); the checkout asks again when the field is left, while the customer
 * goes on.
 */
$buyer = $this->buyer;
$nameId = $this->getId('company_name');
$vatId = $this->getId('vat_id');
?>
<div class="cb-buyer-type-company" data-cb-buyer-company<?php echo $this->showsCompany ? '' : ' hidden';?>>
	<div class="commerce2-field-row">
		<div class="commerce2-field">
			<label class="cb-label" for="<?php echo hsc($nameId);?>"><?php echo KText::_('BUYER_TYPE_COMPANY_NAME', 'Company name');?> <span aria-hidden="true">*</span></label>
			<input class="cb-field" type="text" id="<?php echo hsc($nameId);?>" name="buyer_company_name" autocomplete="<?php echo hsc(trim($this->autofillSection.' organization'));?>"<?php echo $this->floatingLabels ? ' placeholder=" "' : '';?> maxlength="255" value="<?php echo hsc($buyer->companyName);?>"
				data-required="1" aria-required="true" aria-describedby="<?php echo hsc($nameId);?>_error"
				data-message-missing="<?php echo hsc(KText::_('BUYER_TYPE_COMPANY_NAME_MISSING', 'Enter the name of the company.'));?>" />
			<p class="cb-error-text commerce2-field-error" id="<?php echo hsc($nameId);?>_error"></p>
		</div>
		<div class="commerce2-field">
			<label class="cb-label" for="<?php echo hsc($vatId);?>"><?php echo KText::_('BUYER_TYPE_VAT_ID', 'VAT ID');?> <span class="cb-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
			<input class="cb-field" type="text" id="<?php echo hsc($vatId);?>" name="buyer_vat_id" autocomplete="off" maxlength="64" value="<?php echo hsc($buyer->vatId);?>"
				placeholder="<?php echo hsc(KText::_('BUYER_TYPE_VAT_ID_PLACEHOLDER', 'e.g. DE123456789'));?>" data-cb-buyer-vat />
		</div>
	</div>
	<div class="cb-buyer-type-vat-notice" data-cb-buyer-vat-notice aria-live="polite"
		data-text-checking="<?php echo hsc(KText::_('BUYER_TYPE_VAT_CHECKING', 'Checking the VAT ID with the EU register…'));?>">
		<?php $this->renderView('vatnotice'); ?>
	</div>
</div>

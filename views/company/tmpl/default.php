<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCompany */

if (!$this->partner) { ?>

	<div class="alert alert-info cb-sales-partner-new-hint">
		<?php echo KText::_('COMMERCE2_COMPANY_NEW_HINT', 'You are adding a company. Choose whether it is a direct customer or a sales partner, fill in its data and save - then say who signs in for it. What you agree with the company (its customer group first of all) counts for everybody who belongs to it.');?>
	</div>

<?php } else { ?>

	<?php // Everything done in the card is sent in the background and answers with the card as it is then - see assets/javascript/companyRecord.js. ?>
	<div class="cb-company-summary"
	     data-company-id="<?php echo (int) $this->partner->id;?>"
	     data-company-name="<?php echo hsc($this->partner->company_name);?>"
	     data-url-search-accounts="<?php echo hsc($this->urlSearchAccounts);?>"
	     data-url-add-person="<?php echo hsc($this->urlAddPerson);?>"
	     data-url-send-welcome="<?php echo hsc($this->urlSendWelcome);?>"
	     data-url-reset-sign-in="<?php echo hsc($this->urlResetSignIn);?>"
	     data-form-token="<?php echo hsc(ConfigboxFormTokenHelper::getToken());?>"
	     data-url-save-member-mandate="<?php echo hsc($this->urlSaveMemberMandate);?>"
	     data-url-lift-suspension="<?php echo hsc($this->urlLiftSuspension);?>"
	     data-url-set-partner-role="<?php echo hsc($this->urlSetPartnerRole);?>"
	     data-url-summary="<?php echo hsc($this->urlSummary);?>"
	     data-texts="<?php echo hsc(json_encode($this->summaryTexts, JSON_UNESCAPED_UNICODE));?>">
		<?php require(__DIR__.'/summary.php');?>
	</div>

<?php }

require(KPATH_DETAILS_TMPL);

<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What a request for an account opens to - a sales partner's (partnerrequest.php) and a company's of its own
 * (companyrequest.php): what they told the store, and which company they are approved for. The company is the
 * store's that sounds like theirs, a new one - the whole company form opens in a dialog
 * (view companyrequestform) - or another of the store's.
 *
 * Without the script the name typed here is enough for a new company.
 *
 * @var $this ConfigboxViewCompanies
 */
$card = $this->card;
$pickerId = 'cb-request-company-'.$card->key;
?>
<form method="post" action="<?php echo hsc($card->action);?>" class="cb-request-form" data-request-form<?php echo ConfigboxFormIssuesHelper::getFormAttributes();?> data-msg-failed="<?php echo hsc(KText::_('XHRFORM_FAILED', 'That did not work. Please try again.'));?>">
	<?php $this->renderView('requestformhead');?>

	<div class="cb-request-columns">
		<?php $this->renderView('requestfacts');?>

		<?php if ($card->locked === '') { ?>
			<fieldset class="cb-request-choice">
				<legend class="cb-request-question"><?php echo hsc($card->question);?></legend>

				<?php foreach ($card->choices as $choice => $entry) { ?>
					<label class="cb-request-option">
						<input type="radio" name="company_choice" value="<?php echo hsc($choice);?>" data-request-choice<?php echo ($card->choice === $choice) ? ' checked="checked"' : '';?> />
						<span>
							<span class="cb-request-option-title"><?php echo hsc($entry['title']);?></span>
							<?php if ($entry['hint'] !== '') { ?><span class="cb-request-option-hint"><?php echo hsc($entry['hint']);?></span><?php } ?>
						</span>
					</label>
				<?php } ?>

				<?php if (isset($card->choices['other'])) { ?>
					<div class="cb-request-picker" data-shown-for="other">
						<label class="cb-request-label" for="<?php echo hsc($pickerId);?>"><?php echo KText::_('ACCOUNT_REQUEST_COMPANY_LABEL', 'Company');?></label>
						<select class="form-select make-me-chosen cb-request-company-select<?php echo $this->getCardInvalidClass($card->key, 'existing_partner_id');?>" id="<?php echo hsc($pickerId);?>" name="existing_partner_id" data-always-search="1" data-placeholder="<?php echo hsc(KText::_('ACCOUNT_REQUEST_COMPANY_SEARCH', 'Type a name to search'));?>" data-msg-required="<?php echo hsc(KText::_('COMMERCE2_CUSTOMER_DECIDE_CHOOSE', 'Choose the company the applicant belongs to.'));?>"<?php echo $this->getCardAriaInvalid($card->key, 'existing_partner_id');?>>
							<option value="" data-placeholder="1"><?php echo KText::_('ACCOUNT_REQUEST_COMPANY_SEARCH', 'Type a name to search');?></option>
							<?php foreach ($card->companies as $companyId => $companyName) { ?>
								<option value="<?php echo (int) $companyId;?>"<?php echo ((int) $companyId === (int) $this->getCardValue($card->key, 'existing_partner_id', 0)) ? ' selected="selected"' : '';?>><?php echo hsc($companyName);?></option>
							<?php } ?>
						</select>
						<?php echo $this->getCardIssueNote($card->key, 'existing_partner_id');?>
					</div>
				<?php } ?>
			</fieldset>
		<?php } ?>
	</div>

	<?php $this->renderView('requestdecision');?>
</form>

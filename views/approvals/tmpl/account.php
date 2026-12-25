<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What a request for an account opens to: what they told the store, and which company it is for - the store's that
 * sounds like theirs, a new one (its whole form opens in a dialog, view companyrequestform) or another.
 *
 * @var $this ConfigboxViewApprovals
 */
$item = $this->item;
$pickerId = 'cb-approval-company-'.$item->key;
?>
<div class="cb-request-columns">
	<?php $this->renderView('facts');?>

	<fieldset class="cb-request-choice cb-approval-company">
		<legend class="cb-request-question"><?php echo hsc($item->question);?></legend>
		<?php if (isset($item->choices['match'])) { ?><input type="hidden" name="match_partner_id" value="<?php echo (int) $item->matchId;?>" /><?php } ?>

		<?php foreach ($item->choices as $choice => $entry) { ?>
			<label class="cb-option">
				<input type="radio" name="company_choice" value="<?php echo hsc($choice);?>" data-request-choice<?php echo ($item->choice === $choice) ? ' checked="checked"' : '';?> />
				<span class="cb-option-text">
					<span class="cb-option-title"><?php echo hsc($entry['title']);?></span>
					<?php if ($entry['hint'] !== '') { ?><span class="cb-option-hint"><?php echo hsc($entry['hint']);?></span><?php } ?>
				</span>
			</label>
		<?php } ?>

		<?php if (isset($item->choices['other'])) { ?>
			<div class="cb-request-picker" data-shown-for="other">
				<label class="cb-label" for="<?php echo hsc($pickerId);?>"><?php echo KText::_('ACCOUNT_REQUEST_COMPANY_LABEL', 'Company');?></label>
				<select id="<?php echo hsc($pickerId);?>" name="existing_partner_id" class="cb-field cb-approval-company-select" data-always-search="1" data-placeholder="<?php echo hsc(KText::_('ACCOUNT_REQUEST_COMPANY_SEARCH', 'Type a name to search'));?>" data-msg-required="<?php echo hsc(KText::_('COMMERCE2_CUSTOMER_DECIDE_CHOOSE', 'Choose the company the applicant belongs to.'));?>">
					<option value="" data-placeholder="1"><?php echo KText::_('ACCOUNT_REQUEST_COMPANY_SEARCH', 'Type a name to search');?></option>
					<?php foreach ($item->companies as $companyId => $companyName) { ?>
						<option value="<?php echo (int) $companyId;?>"><?php echo hsc($companyName);?></option>
					<?php } ?>
				</select>
			</div>
		<?php } ?>
	</fieldset>
</div>

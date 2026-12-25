<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * For the software vendor, before it is sent: the text and the quotes as they will leave, to correct. Saved by
 * vendorReviseAjax; sending saves first (the buttons stand in the part `actions`).
 */
$rec = $this->detail;
$quotes = array();
foreach ($rec->evidence as $evidence) {
	if ((string) $evidence->quote !== '') {
		$quotes[] = $evidence;
	}
}
?>
<form class="cbr-block cbr-form cbr-vendor" id="cbr-vendor-form" data-cbr-form="vendorReviseAjax" data-cbr-vendor data-form-issues novalidate>
	<div>
		<h2 class="cbr-block-title"><?php echo KText::_('RECOMMENDATION_VENDOR_FORM', 'What the software vendor will get');?></h2>
		<p class="cbr-muted"><?php echo KText::_('RECOMMENDATION_VENDOR_FORM_HINT', 'Take out names and anything private before you send it. Your changes are kept here too.');?></p>
	</div>
	<p class="cbr-note cbr-note--danger" role="alert" data-form-issues-summary hidden></p>
	<div>
		<label class="form-label" for="cbr-vendor-title"><?php echo KText::_('RECOMMENDATION_FIELD_TITLE', 'Title');?></label>
		<input type="text" class="form-control" id="cbr-vendor-title" name="title" maxlength="255" value="<?php echo hsc($rec->title);?>" required data-msg-required="<?php echo hsc(KText::_('RECOMMENDATION_CREATE_TITLE_MISSING', 'Give it a title.'));?>" />
	</div>
	<div>
		<label class="form-label" for="cbr-vendor-body"><?php echo KText::_('RECOMMENDATION_FIELD_BODY', 'What it is about');?></label>
		<textarea class="form-control" id="cbr-vendor-body" name="body" rows="5"><?php echo hsc((string) $rec->body);?></textarea>
	</div>
	<?php if ((string) $rec->customer_question !== '') { ?>
		<div>
			<label class="form-label" for="cbr-vendor-question"><?php echo KText::_('RECOMMENDATION_FIELD_QUESTION', 'The question that sums it up');?></label>
			<input type="text" class="form-control" id="cbr-vendor-question" name="customer_question" maxlength="500" value="<?php echo hsc((string) $rec->customer_question);?>" />
		</div>
	<?php } ?>
	<fieldset class="cbr-form">
		<legend class="form-label"><?php echo KText::_('RECOMMENDATION_EVIDENCE_HEADING', 'What visitors said');?></legend>
		<?php foreach ($quotes as $evidence) {
			$evidenceId = (int) $evidence->id; ?>
			<div class="cbr-vendor-quote" data-cbr-vendor-quote="<?php echo $evidenceId;?>">
				<textarea class="form-control" name="quote[<?php echo $evidenceId;?>]" rows="2" aria-label="<?php echo hsc(sprintf(KText::_('RECOMMENDATION_VENDOR_QUOTE_LABEL', 'Quote from %s'), $evidence->conversation_ref));?>"><?php echo hsc($evidence->quote);?></textarea>
				<p class="form-text"><?php echo (isset($evidence->source) && $evidence->source === ConfigboxAgentJournalHelper::SOURCE_AGENT) ? KText::_('RECOMMENDATION_SAID_AGENT', 'A customer\'s AI agent') : KText::_('RECOMMENDATION_SAID_VISITOR', 'A visitor');?>, <?php echo hsc($this->formatDate($evidence->created_at));?></p>
				<button type="button" class="btn btn-link cbr-button" data-cbr-quote-remove aria-pressed="false" aria-label="<?php echo hsc(sprintf(KText::_('RECOMMENDATION_VENDOR_QUOTE_REMOVE_LABEL', 'Remove the quote from %s'), $evidence->conversation_ref));?>">
					<span class="cbr-quote-out"><?php echo KText::_('RECOMMENDATION_VENDOR_QUOTE_OUT', 'Leave it out');?></span>
					<span class="cbr-quote-in"><?php echo KText::_('RECOMMENDATION_VENDOR_QUOTE_IN', 'Put it back');?></span>
				</button>
			</div>
		<?php } ?>
		<?php if (!$quotes) { ?>
			<p class="cbr-muted"><?php echo KText::_('RECOMMENDATION_VENDOR_NONE', 'No quote goes with this one.');?></p>
		<?php } elseif (!ConfigboxChatVendorRelayHelper::sendsVerbatim()) { ?>
			<p class="cbr-muted"><?php echo KText::_('RECOMMENDATION_VENDOR_NO_QUOTES', 'Your settings send no visitor quotes to the vendor - only the text above and the numbers.');?></p>
		<?php } ?>
		<?php if ($this->isJournalUser && array_filter(array_column($rec->evidence, 'conversation_id'))) { ?>
			<p class="cbr-muted cbr-conversations">
				<?php foreach ($rec->evidence as $evidence) {
					if (!$evidence->conversation_id) {
						continue;
					} ?>
					<a class="cbr-conversation" href="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminchatconversations&id='.(int) $evidence->conversation_id, false));?>"><?php echo hsc(sprintf(KText::_('RECOMMENDATION_READ_CONVERSATION_REF', 'Read conversation %s'), $evidence->conversation_ref));?></a>
				<?php } ?>
			</p>
		<?php } ?>
	</fieldset>
</form>

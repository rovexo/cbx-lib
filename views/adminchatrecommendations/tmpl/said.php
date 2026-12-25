<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * What visitors said, word for word, each with its conversation (for who may read the journal).
 */
$quotes = array();
$without = array();
foreach ($this->detail->evidence as $evidence) {
	if ((string) $evidence->quote !== '') {
		$quotes[] = $evidence;
	}
	else {
		$without[] = $evidence;
	}
}
$preview = (count($quotes) <= $this->quotePreview + 1) ? count($quotes) : $this->quotePreview;
$getLink = function($evidence, $text) {
	return ($this->isJournalUser && $evidence->conversation_id)
		? '<a class="cbr-conversation" href="'.hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminchatconversations&id='.(int) $evidence->conversation_id, false)).'">'.hsc($text).'</a>'
		: '';
};
$renderQuote = function($evidence) use ($getLink) {
	$isAgent = (isset($evidence->source) && $evidence->source === ConfigboxAgentJournalHelper::SOURCE_AGENT);
	$link = $getLink($evidence, KText::_('RECOMMENDATION_READ_CONVERSATION', 'Read the conversation'));
	?>
	<figure class="cbr-quote" data-cbr-quote="<?php echo (int) $evidence->id;?>">
		<blockquote><?php echo nl2br(hsc(sprintf(KText::_('CHAT_JOURNAL_QUOTED', '“%s”'), $evidence->quote)));?></blockquote>
		<figcaption>
			<?php echo $isAgent ? KText::_('RECOMMENDATION_SAID_AGENT', 'A customer\'s AI agent') : KText::_('RECOMMENDATION_SAID_VISITOR', 'A visitor');?>, <?php echo hsc($this->formatDate($evidence->created_at));?>
			<?php echo ($link !== '') ? ' · '.$link : '';?>
			<?php echo !empty($evidence->redacted_at) ? ' · '.KText::_('RECOMMENDATION_QUOTE_EDITED', 'edited for privacy') : '';?>
		</figcaption>
	</figure>
	<?php
};
?>
<section class="cbr-block" data-cbr-said>
	<h2 class="cbr-block-title"><?php echo KText::_('RECOMMENDATION_EVIDENCE_HEADING', 'What visitors said');?></h2>
	<?php foreach (array_slice($quotes, 0, $preview) as $evidence) {
		$renderQuote($evidence);
	} ?>
	<?php if (count($quotes) > $preview) { ?>
		<div class="cbr-block" id="cbr-more-quotes" hidden>
			<?php foreach (array_slice($quotes, $preview) as $evidence) {
				$renderQuote($evidence);
			} ?>
		</div>
		<button type="button" class="btn btn-link cbr-button cbr-more" data-cbr-reveal="cbr-more-quotes" aria-expanded="false" aria-controls="cbr-more-quotes"><?php echo hsc(sprintf(KText::_('RECOMMENDATION_SHOW_MORE', 'Show %s more'), count($quotes) - $preview));?> <span class="fa fa-chevron-down" aria-hidden="true"></span></button>
	<?php } ?>
	<?php if ($without) { ?>
		<p class="cbr-muted cbr-conversations">
			<?php echo $quotes ? KText::_('RECOMMENDATION_ALSO_FROM', 'It also comes from these conversations:') : KText::_('RECOMMENDATION_NO_QUOTE', 'No quote goes with this one. It comes from these conversations:');?>
			<?php foreach ($without as $evidence) { ?>
				<span class="cadv-reference"><?php echo $getLink($evidence, $evidence->conversation_ref) ?: hsc($evidence->conversation_ref);?></span>
			<?php } ?>
		</p>
	<?php } ?>
</section>

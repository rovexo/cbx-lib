<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The note only the store's people see.
 *
 * Uses $this->quote, detail (internalNote, internalNoteAt, internalNoteBy), urlInternalNote.
 *
 * @var $this ConfigboxViewQuote
 */
$quote = $this->quote;
$noteId = 'cb-quote-internal-note-form-'.(int) $quote['quoteId'];
?>
<form method="post" action="<?php echo $this->urlInternalNote;?>" id="<?php echo $noteId;?>" class="cb-doc-section cb-quote-internal-note-form">
	<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
	<input type="hidden" name="id" value="<?php echo (int) $quote['quoteId'];?>" />
	<h3 class="cb-doc-heading"><label for="cb-quote-internal-note"><?php echo KText::_('QUOTE_INTERNAL_NOTE', 'Internal note');?></label></h3>
	<div class="text-body-secondary mb-1"><?php echo KText::_('QUOTE_INTERNAL_NOTE_HINT', 'Only your store\'s people see this note - never the customer or the sales partner.');?></div>
	<textarea class="form-control mb-2" id="cb-quote-internal-note" name="internal_note" rows="3"><?php echo hsc($this->detail['internalNote']);?></textarea>
	<div class="d-flex flex-wrap align-items-center gap-2">
		<button type="submit" class="btn btn-outline-secondary cb-quote-internal-note-save">
			<span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span>
			<?php echo KText::_('QUOTE_INTERNAL_NOTE_SAVE', 'Save note');?>
		</button>
		<?php if (!empty($this->detail['internalNoteAt'])) { ?>
			<span class="text-body-secondary cb-quote-internal-note-meta"><?php echo hsc(sprintf(KText::_('QUOTE_INTERNAL_NOTE_CHANGED', 'Last changed %s by %s'), KenedoTimeHelper::getFormatted((string) $this->detail['internalNoteAt']), ($this->detail['internalNoteBy'] !== '') ? $this->detail['internalNoteBy'] : '—'));?></span>
		<?php } ?>
	</div>
</form>

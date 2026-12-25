<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * The question an action for ticked recommendations asks first (getSelectionActions()), with their titles. The
 * script fills in the number and the titles.
 */
?>
<?php foreach ($this->selectionActions as $key => $action) {
	if (empty($action['dialog'])) {
		continue;
	}
	$dialog = $action['dialog'];
	$dialogId = 'cbr-selected-'.$key; ?>
	<div class="modal fade cbr-modal" id="<?php echo hsc($dialogId);?>" tabindex="-1" aria-labelledby="<?php echo hsc($dialogId);?>-title" aria-hidden="true" data-cbr-selected-dialog>
		<div class="modal-dialog modal-dialog-scrollable">
			<form class="modal-content" data-cbr-form="<?php echo hsc($dialog['task']);?>" data-cbr-selected-form data-form-issues data-msg-required="<?php echo hsc($dialog['required']);?>" novalidate>
				<div class="modal-header">
					<h2 class="modal-title" id="<?php echo hsc($dialogId);?>-title" data-cbr-selected-title data-text-one="<?php echo hsc($dialog['titleOne']);?>" data-text-many="<?php echo hsc($dialog['titleMany']);?>"></h2>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('RECOMMENDATIONS_CLOSE', 'Close'));?>"></button>
				</div>
				<div class="modal-body cbr-form">
					<p class="cbr-note cbr-note--danger" role="alert" data-form-issues-summary hidden></p>
					<?php if ($dialog['text'] !== '') { ?><p class="cbr-selected-text"><?php echo hsc($dialog['text']);?></p><?php } ?>
					<ul class="cbr-selected-list" data-cbr-selected-list tabindex="0" aria-label="<?php echo hsc(KText::_('RECOMMENDATIONS_SELECTION_LABEL', 'Selected'));?>"></ul>
					<?php if ($dialog['label'] !== '') { ?>
						<div>
							<label class="form-label" for="<?php echo hsc($dialogId);?>-note"><?php echo hsc($dialog['label']);?></label>
							<textarea class="form-control" id="<?php echo hsc($dialogId);?>-note" name="note" rows="3" placeholder="<?php echo hsc($dialog['placeholder']);?>"<?php echo ($dialog['required'] !== '') ? ' required' : '';?>></textarea>
							<?php if ($dialog['hint'] !== '') { ?><p class="form-text"><?php echo hsc($dialog['hint']);?></p><?php } ?>
						</div>
					<?php } ?>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-outline-secondary cbr-button" data-bs-dismiss="modal"><?php echo KText::_('Cancel');?></button>
					<?php echo $this->getBusyButton($dialog['button'], array('type' => 'submit', 'class' => 'btn cbr-button '.($dialog['danger'] ? 'btn-danger' : 'btn-primary'), 'data-cbr-dialog-submit' => $key), '', $dialog['busy']);?>
				</div>
			</form>
		</div>
	</div>
<?php } ?>

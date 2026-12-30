<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A refund's credit note - the PDF the store made in its own accounting software. Empty: a drop zone with Choose file.
 * While uploading: the progress (configbox/adminOrders, data-cb-credit-note-upload). Uploaded: the file with who
 * uploaded it when, Replace and Remove. The upload form works without script too (Choose file, Upload).
 *
 * One state at a time, in data-credit-note-state on the wrapper: empty, uploaded (server), uploading, saving, done,
 * error (script). The progress shows no percentage until the browser reports one, and 100 % once the file is through. admin.css shows the parts of that state only - the progress never sits beside the file or the drop zone.
 * Uses $this->refundEntry and $this->refundCard.
 *
 * @var $this ConfigboxViewSalesOrder
 */
$refund = $this->refundEntry;
$card = $this->refundCard;
$id = (int) $refund->id;
$hasFile = !empty($refund->credit_note_file);
?>
<div class="cb-order-credit-note" data-credit-note-state="<?php echo $hasFile ? 'uploaded' : 'empty';?>">
	<h4 class="h6 mb-2"><?php echo KText::_('ORDER_CREDIT_NOTE_TITLE', 'Credit note');?></h4>
	<?php if ($hasFile) { ?>
		<p class="mb-1 cb-order-credit-note-file-line">
			<a class="cb-order-credit-note-download" href="<?php echo hsc($card['urlCreditNote'].'&refund_id='.$id);?>"><span class="fa fa-download me-1" aria-hidden="true"></span><?php echo hsc($refund->credit_note_name);?></a>
		</p>
		<p class="small text-body-secondary mb-2 cb-order-credit-note-meta"><?php echo hsc(sprintf(KText::_('ORDER_CREDIT_NOTE_UPLOADED_BY', 'uploaded %1$s by %2$s · visible to the customer'),
			KenedoTimeHelper::getFormatted((string) $refund->credit_note_uploaded_at, 'date'), (int) $refund->credit_note_uploaded_by ? ConfigboxBackOfficeAccounts::getFullName((int) $refund->credit_note_uploaded_by) : KText::_('ORDER_CREDIT_NOTE_UPLOADED_BY_SYSTEM', 'the system')));?></p>
	<?php } ?>
	<form method="post" action="<?php echo hsc($card['urlUpload']);?>" enctype="multipart/form-data" class="cb-order-credit-note-upload-form" data-cb-credit-note-upload data-cb-busy-form>
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
		<input type="hidden" name="refund_id" value="<?php echo $id;?>">
		<?php if ($hasFile) { ?>
			<div class="cb-order-credit-note-choosers">
				<label class="btn btn-sm btn-outline-secondary mb-0 cb-order-credit-note-replace">
					<?php echo KText::_('ORDER_CREDIT_NOTE_REPLACE', 'Replace');?>
					<input type="file" class="visually-hidden cb-order-credit-note-file" name="credit_note" accept="application/pdf,.pdf" required>
				</label>
				<button type="submit" class="btn btn-sm btn-outline-danger cb-order-credit-note-remove" form="cb-credit-note-remove-<?php echo $id;?>"><?php echo KText::_('ORDER_CREDIT_NOTE_REMOVE', 'Remove');?></button>
				<noscript><button type="submit" class="btn btn-sm btn-primary"><?php echo KText::_('ORDER_CREDIT_NOTE_UPLOAD', 'Upload');?></button></noscript>
			</div>
		<?php } else { ?>
			<div class="cb-dropzone cb-order-credit-note-drop" data-cb-dropzone>
				<span class="fa fa-upload me-1" aria-hidden="true"></span>
				<span><?php echo KText::_('ORDER_CREDIT_NOTE_DROP', 'Drop a PDF here or');?></span>
				<label class="btn btn-sm btn-link mb-0 p-0 cb-order-credit-note-choose">
					<?php echo KText::_('ORDER_CREDIT_NOTE_CHOOSE', 'Choose file');?>
					<input type="file" class="visually-hidden cb-order-credit-note-file" name="credit_note" accept="application/pdf,.pdf" required>
				</label>
			</div>
			<p class="small text-body-secondary mt-1 mb-0"><?php echo KText::_('ORDER_CREDIT_NOTE_HINT', 'PDF up to 10 MB. Shown to the customer under Documents.');?></p>
			<noscript><button type="submit" class="btn btn-sm btn-primary mt-2"><?php echo KText::_('ORDER_CREDIT_NOTE_UPLOAD', 'Upload');?></button></noscript>
		<?php } ?>
		<div class="small text-body-secondary mt-2 cb-order-credit-note-progress">
			<div class="cb-order-credit-note-progress-line">
				<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
				<span class="cb-order-credit-note-progress-text" role="status" data-label-start="<?php echo hsc(KText::_('ORDER_CREDIT_NOTE_UPLOADING_START', 'Uploading…'));?>" data-label="<?php echo hsc(KText::_('ORDER_CREDIT_NOTE_UPLOADING', 'Uploading… %s %%'));?>" data-label-saving="<?php echo hsc(KText::_('ORDER_CREDIT_NOTE_SAVING', 'Uploaded, saving the credit note…'));?>" data-label-done="<?php echo hsc(KText::_('ORDER_CREDIT_NOTE_UPLOADED', 'Uploaded'));?>"></span>
			</div>
			<progress class="cb-order-credit-note-bar" max="100"></progress>
		</div>
		<p class="small text-danger mt-2 mb-0 cb-order-credit-note-error" role="alert"></p>
	</form>
	<?php if ($hasFile) { ?>
		<form method="post" action="<?php echo hsc($card['urlRemoveCreditNote']);?>" id="cb-credit-note-remove-<?php echo $id;?>" class="d-none cb-order-credit-note-remove-form">
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<input type="hidden" name="refund_id" value="<?php echo $id;?>">
		</form>
	<?php } ?>
</div>

<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A description in a dialog, for long texts with pictures or tables; description_button.php opens
 * it. Reads $this->describedItem, which ConfigboxViewQuestion::describe() prepares.
 *
 * @var $this ConfigboxViewQuestion
 */
$item = $this->describedItem;
?>
<?php if ($item['method'] == 'dialog') { ?>
	<div id="<?php echo hsc($item['id']);?>" class="modal fade cb-description-dialog" tabindex="-1" aria-labelledby="<?php echo hsc($item['id']);?>-title" aria-hidden="true">
		<div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
			<div class="modal-content">
				<div class="modal-header">
					<h2 class="modal-title" id="<?php echo hsc($item['id']);?>-title"><?php echo hsc($item['title']);?></h2>
					<button type="button" class="cb-icon-btn" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('Close'));?>"><?php echo ConfigboxStorefrontIconHelper::get('close');?></button>
				</div>
				<div class="modal-body">
					<?php if (!empty($item['note'])) { ?><p class="cb-hint cb-answer-unavailable-note"><?php echo hsc($item['note']);?></p><?php } ?>
					<?php echo $item['html'];?>
				</div>
			</div>
		</div>
	</div>
<?php } ?>

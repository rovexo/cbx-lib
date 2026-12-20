<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The (i) button that opens a question's or an answer's description - in a popover beside it, or
 * in a dialog (description_dialog.php renders that one). Reads $this->describedItem, which
 * ConfigboxViewQuestion::describe() prepares.
 *
 * @var $this ConfigboxViewQuestion
 */
$item = $this->describedItem;
$label = sprintf(KText::_('DESCRIPTION_BUTTON_LABEL', 'About %s'), $item['title']);
?>
<?php if ($item['method'] == 'popover') { ?>
	<button type="button" class="cb-icon-btn cb-popover <?php echo hsc($item['class']);?>" aria-label="<?php echo hsc($label);?>" aria-expanded="false" data-bs-toggle="popover" data-bs-trigger="manual" data-bs-placement="top" data-bs-html="true" data-bs-content="<?php echo hsc($item['html']);?>"><?php echo ConfigboxStorefrontIconHelper::get('info');?></button>
<?php } else { ?>
	<button type="button" class="cb-icon-btn <?php echo hsc($item['class']);?>" aria-label="<?php echo hsc($label);?>" aria-haspopup="dialog" data-bs-toggle="modal" data-bs-target="#<?php echo hsc($item['id']);?>"><?php echo ConfigboxStorefrontIconHelper::get('info');?></button>
<?php } ?>

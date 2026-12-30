<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What can be done with the ticked orders. There as soon as one is ticked (configbox/adminDispatch).
 *
 * @var $this ConfigboxViewAdmindispatch
 */
$hasLabels = $this->features->hasLabels();
?>
<div class="cb-dispatch-selection" data-cb-dispatch-selection hidden>
	<strong data-cb-dispatch-count data-one="<?php echo hsc(KText::_('CBX_DISPATCH_ONE_SELECTED', '1 order selected'));?>" data-many="<?php echo hsc(KText::_('CBX_DISPATCH_SELECTED', '%s orders selected'));?>" aria-live="polite"></strong>
	<span class="cb-dispatch-actions">
		<button type="submit" class="btn btn-outline-secondary" name="do" value="picklist" formtarget="_blank"><?php echo hsc(KText::_('CBX_DISPATCH_PRINT_PICK_LIST', 'Print pick list'));?></button>
		<button type="submit" class="btn btn-outline-secondary" name="do" value="slips" formtarget="_blank"><?php echo hsc(KText::_('CBX_DISPATCH_PRINT_SLIPS', 'Print packing slips'));?></button>
		<button type="submit" class="btn <?php echo $hasLabels ? 'btn-outline-secondary' : 'btn-primary';?>" name="do" value="ship" data-cb-dispatch-busy>
			<span class="cb-idle"><?php echo hsc(KText::_('CBX_DISPATCH_MARK_SHIPPED', 'Mark as shipped'));?></span>
			<span class="cb-busy-label"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo hsc(KText::_('CBX_DISPATCH_WORKING', 'One moment…'));?></span>
		</button>
		<?php if ($hasLabels) { ?>
			<button type="submit" class="btn btn-primary" name="do" value="labels" data-cb-dispatch-busy>
				<span class="cb-idle"><?php echo hsc(KText::_('CBX_DISPATCH_GET_LABELS', 'Get labels'));?></span>
				<span class="cb-busy-label"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo hsc(KText::_('CBX_LABELS_ASKING', 'Asking the carriers…'));?></span>
			</button>
		<?php } ?>
	</span>
	<label class="cb-dispatch-notify"><input type="checkbox" class="form-check-input" name="notify" value="1"<?php echo $this->features->tellsCustomers() ? ' checked' : '';?>> <span><?php echo hsc(KText::_('CBX_DISPATCH_NOTIFY_SHIPPED', 'When marked as shipped, tell the customers by e-mail'));?></span></label>
</div>

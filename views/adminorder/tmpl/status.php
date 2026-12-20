<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The status of a classic order and the button that changes it.
 *
 * Uses $this->orderRecord, statusSelect, component, controllerName. The script configbox/adminOrders sends the form
 * (cb-order-status-form) and writes the answer into cb-order-messages.
 *
 * @var $this ConfigboxViewAdminorder
 */
$order = $this->orderRecord;
?>
<section class="card cb-doc-card cb-order-status">
	<div class="card-body">
		<h2 class="cb-doc-heading"><label for="status"><?php echo KText::_('Status');?></label></h2>
		<form class="cb-order-status-form" method="post" action="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminorders&output_mode=view_only', false));?>">
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<input type="hidden" name="order_id" value="<?php echo (int) $order->id;?>" />
			<input type="hidden" id="option" name="option" value="<?php echo hsc($this->component);?>" />
			<input type="hidden" id="controller" name="controller" value="<?php echo hsc($this->controllerName);?>" />
			<input type="hidden" name="task" value="update_status" />
			<div class="cb-order-status-field"><?php echo $this->statusSelect;?></div>
			<button type="submit" class="btn btn-primary">
				<span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span>
				<?php echo KText::_('Update');?>
			</button>
		</form>
		<div class="cb-order-messages" role="status"></div>
	</div>
</section>

<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The manufacturing slip of a classic order.
 *
 * Uses $this->orderRecord.
 *
 * @var $this ConfigboxViewAdminorder
 */
$order = $this->orderRecord;
?>
<section class="card cb-doc-card cb-order-slip">
	<div class="card-body">
		<h2 class="cb-doc-heading"><?php echo KText::_('Manufacturing Slip');?></h2>
		<a class="btn btn-outline-secondary" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminorderslip&order_id='.$order->id);?>"><?php echo KText::_('Download');?></a>
	</div>
</section>

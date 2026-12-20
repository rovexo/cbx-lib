<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The quick row above the classic orders: what kind of record the list shows. A kind more needs no override: the
 * row follows ConfigboxModelOrders::getOrderKinds().
 *
 * Uses $this->kindLinks (kind, label, url, active).
 *
 * @var $this ConfigboxViewAdminorders
 */
?>
<div class="btn-group btn-group-sm cb-order-kinds" role="group" aria-label="<?php echo hsc(KText::_('ORDERS_KIND', 'Kind of record'));?>">
	<?php foreach ($this->kindLinks as $link) { ?>
		<a class="btn btn-outline-secondary<?php echo $link['active'] ? ' active' : '';?> ajax-target-link cb-order-kind" data-kind="<?php echo hsc($link['kind']);?>" href="<?php echo hsc($link['url']);?>"<?php echo $link['active'] ? ' aria-current="true"' : '';?>><?php echo hsc($link['label']);?></a>
	<?php } ?>
</div>

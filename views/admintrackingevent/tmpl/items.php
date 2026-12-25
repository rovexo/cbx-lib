<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The products of the event, with the IDs the tags get.
 *
 * @var $this ConfigboxViewAdmintrackingevent
 */
if (!$this->items) {
	return;
}
?>
<div class="table-responsive">
	<table class="table cb-tracking-items">
		<thead><tr>
			<th scope="col"><?php echo hsc(KText::_('TRACKING_ITEM_ID_LABEL', 'Tracking ID'));?></th>
			<th scope="col"><?php echo hsc(KText::_('TRACKING_ITEM_NAME_LABEL', 'Tracking name'));?></th>
			<th scope="col"><?php echo hsc(KText::_('TRACKING_ITEMS_CATEGORY', 'Category'));?></th>
			<th scope="col" class="text-end"><?php echo hsc(KText::_('Quantity'));?></th>
			<th scope="col" class="text-end"><?php echo hsc(KText::_('TRACKING_ITEMS_PRICE', 'Net price'));?></th>
		</tr></thead>
		<tbody>
			<?php foreach ($this->items as $item) { ?>
				<tr>
					<td><code><?php echo hsc($item['id']);?></code></td>
					<td><?php echo hsc($item['name']);?><?php $this->links = $item; $this->renderView('links');?></td>
					<td><?php echo hsc($item['category']);?></td>
					<td class="text-end"><?php echo hsc($item['quantity']);?></td>
					<td class="text-end"><?php echo hsc($item['price']);?></td>
				</tr>
			<?php } ?>
		</tbody>
	</table>
</div>

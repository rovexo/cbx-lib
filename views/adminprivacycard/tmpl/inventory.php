<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What the store keeps about the person, by area (ConfigboxPrivacy::getAreas(), a store's own areas included).
 *
 * @var ConfigboxViewAdminprivacycard $this
 */
?>
<table class="table table-sm align-middle mb-2 cb-privacy-inventory">
	<caption class="visually-hidden"><?php echo KText::_('PRIVACY_INVENTORY_CAPTION', 'What the store keeps about this person');?></caption>
	<thead>
		<tr>
			<th scope="col"><?php echo KText::_('PRIVACY_INVENTORY_AREA', 'Kept data');?></th>
			<th scope="col" class="text-end"><?php echo KText::_('PRIVACY_INVENTORY_COUNT', 'Entries');?></th>
		</tr>
	</thead>
	<tbody>
		<?php foreach ($this->inventory as $key => $area) { ?>
			<tr class="cb-privacy-area<?php echo $area['count'] ? '' : ' text-body-secondary';?>" data-area="<?php echo hsc($key);?>">
				<td><?php echo hsc($area['label']);?></td>
				<td class="text-end cb-privacy-area-count"><?php echo (int) $area['count'];?></td>
			</tr>
		<?php } ?>
	</tbody>
</table>

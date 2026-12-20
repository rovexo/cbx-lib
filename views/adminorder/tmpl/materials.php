<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The Materials section of an order: the list frozen at order time, per position, correctable by
 * a production planner; the purchasing list and the cut list over the whole order; CSV downloads.
 *
 * Commerce › Orders shows it too (ConfigboxViewSalesOrder::getMaterialsHtml()), READ-ONLY: the corrections,
 * downloads, the production sheet and the ERP hand-over work on classic orders' tables, so a Commerce order
 * shows its frozen lines, roll-ups and purchasing list without them. A store's own version,
 * templates/adminorder/materials.php in the customization folder, serves both.
 *
 * @var $this ConfigboxViewAdminorder
 */

$m = $this->materials;
$fmt = 'ConfigboxBomHelper::formatNumberForReader';
$readOnly = $this->materialsReadOnly;
$orderId = $this->materialsOrderId;
$csv = function ($view) use ($orderId) {
	return KLink::getRoute('index.php?option=com_configbox&controller=adminorders&task=materialsCsv&order_id='.$orderId.'&view='.$view, false);
};
$task = function ($task) {
	return KLink::getRoute('index.php?option=com_configbox&controller=adminorders&task='.$task, false);
};
?>
<section class="card mb-3 cb-doc-card cb-order-materials">
<div class="card-body">
	<h2 class="cb-doc-heading"><?php echo KText::_('Materials');?></h2>

	<?php if (!$m['hasLines']) { ?>

		<p class="cb-bom-empty"><?php echo KText::_('No materials were frozen with this order - the products had no ready materials list when it was placed.');?></p>

	<?php } else { ?>

		<div class="cb-bom-summary">
			<span class="cb-bom-summary-item"><?php echo KText::sprintf('List revision %s', hsc($m['revisionRange']));?></span>
			<?php if ($m['problems']) { ?>
				<span class="badge text-bg-danger"><?php echo KText::sprintf('%s need attention', (int) $m['problems']);?></span>
			<?php } ?>
			<?php if (!$readOnly) { ?>
			<span class="cb-bom-summary-actions">
				<a class="btn btn-sm btn-outline-secondary" href="<?php echo $csv('purchasing');?>"><?php echo KText::_('Purchasing list CSV');?></a>
				<a class="btn btn-sm btn-outline-secondary" href="<?php echo $csv('lines');?>"><?php echo KText::_('All lines CSV');?></a>
				<?php if ($m['cutList']) { ?>
					<a class="btn btn-sm btn-outline-secondary" href="<?php echo $csv('cut');?>"><?php echo KText::_('Cut list CSV');?></a>
				<?php } ?>
				<a class="btn btn-sm btn-outline-primary" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminorders&task=materialsPdf&order_id='.$orderId, false);?>"><?php echo KText::_('Production sheet PDF');?></a>
			</span>
			<?php } ?>
		</div>

		<?php $t = $m['totals']; if ($t['weight'] !== null || ($this->materialsShowCosts && $t['cost'] !== null)) { ?>
			<dl class="cb-bom-rollups">
				<?php if ($t['weight'] !== null) { ?>
					<dt><?php echo KText::_('Materials weight');?></dt>
					<dd>
						<?php echo $fmt($t['weight']);?> kg
						<?php if ($t['configuratorWeight'] !== null) { ?><span class="cb-bom-why"><?php echo KText::sprintf('the configurator says %s kg', $fmt($t['configuratorWeight']));?></span><?php } ?>
					</dd>
				<?php } ?>
				<?php if ($this->materialsShowCosts && $t['cost'] !== null) { ?>
					<dt><?php echo KText::_('Materials cost');?></dt>
					<dd><?php echo cbprice($t['cost']);?></dd>
					<dt><?php echo KText::_('Margin over net price');?></dt>
					<dd>
						<?php echo cbprice($t['margin']);?>
						<?php if ($t['marginPercent'] !== null) { ?><span class="cb-bom-why"><?php echo KText::sprintf('%s%% of %s', $fmt($t['marginPercent']), cbprice($t['priceNet']));?></span><?php } ?>
					</dd>
				<?php } ?>
			</dl>
		<?php } ?>

		<?php foreach ($m['positions'] as $position) { ?>

			<h4 class="cb-bom-position-heading">
				<?php echo hsc($position['productTitle']);?> <span class="cb-bom-part-title">&times; <?php echo (int) $position['quantity'];?></span>
				<?php if ($position['configurationCode'] !== '') { ?><span class="cb-bom-configuration-code"><?php echo hsc($position['configurationCode']);?></span><?php } ?>
				<?php $pt = $position['totals']; ?>
				<?php if ($pt['weight'] !== null) { ?><span class="cb-bom-position-total"><?php echo $fmt($pt['weight']);?> kg</span><?php } ?>
				<?php if ($this->materialsShowCosts && $pt['cost'] !== null) { ?><span class="cb-bom-position-total"><?php echo KText::sprintf('cost %s', cbprice($pt['cost']));?><?php if ($pt['marginPercent'] !== null) { ?>, <?php echo KText::sprintf('margin %s%%', $fmt($pt['marginPercent']));?><?php } ?></span><?php } ?>
			</h4>

			<?php if (!$position['lines']) { ?>
				<p class="cb-bom-empty"><?php echo KText::_('No materials for this position.');?></p>
			<?php } else { ?>
				<table class="table cb-bom-table cb-bom-order-lines">
					<thead>
						<tr>
							<th><?php echo KText::_('Group');?></th>
							<th><?php echo KText::_('Part');?></th>
							<th class="cb-bom-num"><?php echo KText::_('Quantity');?></th>
							<th><?php echo KText::_('Cut');?></th>
							<th><?php echo KText::_('Why');?></th>
							<?php if (!$readOnly) { ?><th></th><?php } ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($position['lines'] as $line) { ?>
							<tr class="<?php echo $line->is_removed ? 'cb-bom-line-removed' : (($line->problem !== '') ? 'cb-bom-line-problem' : '');?>">
								<td><?php echo hsc($line->group_title);?></td>
								<td>
									<span class="cb-bom-part-number"><?php echo hsc($line->part_number);?></span>
									<span class="cb-bom-part-title"><?php echo hsc($line->part_title);?></span>
									<?php if ($line->is_finished_item) { ?><span class="badge text-bg-info"><?php echo KText::_('Finished item');?></span><?php } ?>
									<?php if ($line->is_manual) { ?><span class="badge text-bg-secondary"><?php echo KText::_('Corrected');?></span><?php } ?>
									<?php $attributes = ConfigboxBomHelper::decodeAttributes($line->attributes); unset($attributes['configuration_code']); ?>
									<?php if ($attributes) { ?>
										<dl class="cb-bom-attributes">
											<?php foreach ($attributes as $name => $value) { ?>
												<dt><?php echo hsc($name);?></dt><dd><?php echo hsc($value);?></dd>
											<?php } ?>
										</dl>
									<?php } ?>
								</td>
								<td class="cb-bom-num">
									<?php if (!$readOnly && !$line->is_removed && $line->part_number !== '') { ?>
										<form method="post" action="<?php echo $task('correctMaterialsLine');?>" class="cb-bom-inline-form">
											<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
											<input type="hidden" name="order_id" value="<?php echo $orderId;?>" />
											<input type="hidden" name="line_id" value="<?php echo (int) $line->id;?>" />
											<input type="number" step="0.0001" min="0" name="quantity" class="form-control form-control-sm cb-bom-qty-input" value="<?php echo $fmt($line->quantity);?>" />
											<span class="cb-bom-unit"><?php echo hsc($line->unit);?></span>
											<button type="submit" class="btn btn-sm btn-outline-secondary" title="<?php echo hsc(KText::_('Save the corrected quantity'));?>"><?php echo KText::_('Save');?></button>
										</form>
										<?php if ($line->original_quantity !== null) { ?>
											<div class="cb-bom-why"><?php echo KText::sprintf('was %s', $fmt($line->original_quantity));?></div>
										<?php } ?>
									<?php } else { ?>
										<?php echo $fmt($line->quantity);?> <?php echo hsc($line->unit);?>
										<?php if ($readOnly && $line->original_quantity !== null) { ?>
											<div class="cb-bom-why"><?php echo KText::sprintf('was %s', $fmt($line->original_quantity));?></div>
										<?php } ?>
									<?php } ?>
								</td>
								<td>
									<?php if ($line->cut_length !== null) { ?>
										<?php echo $fmt($line->cut_pieces);?> &times; <?php echo $fmt($line->cut_length);?><?php if ($line->cut_width !== null) { ?> &times; <?php echo $fmt($line->cut_width);?><?php } ?> <?php echo hsc($line->cut_unit);?>
									<?php } ?>
								</td>
								<td class="cb-bom-why">
									<?php if ($line->problem !== '') { ?><div class="cb-bom-problem"><?php echo hsc($line->problem);?></div><?php } ?>
									<?php echo hsc((string) $line->reason);?>
								</td>
								<?php if (!$readOnly) { ?>
								<td class="cb-bom-reference-actions">
									<form method="post" action="<?php echo $task('correctMaterialsLine');?>">
										<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
										<input type="hidden" name="order_id" value="<?php echo $orderId;?>" />
										<input type="hidden" name="line_id" value="<?php echo (int) $line->id;?>" />
										<input type="hidden" name="removed" value="<?php echo $line->is_removed ? '0' : '1';?>" />
										<button type="submit" class="btn btn-sm btn-outline-secondary"><?php echo $line->is_removed ? KText::_('Restore') : KText::_('Remove');?></button>
									</form>
								</td>
								<?php } ?>
							</tr>
						<?php } ?>
					</tbody>
				</table>
			<?php } ?>

			<?php if (!$readOnly) { ?>
			<form method="post" action="<?php echo $task('addMaterialsLine');?>" class="cb-bom-add-line">
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
				<input type="hidden" name="order_id" value="<?php echo $orderId;?>" />
				<input type="hidden" name="position_id" value="<?php echo (int) $position['positionId'];?>" />
				<div class="input-group input-group-sm">
					<select name="part_id" class="form-select"<?php if ($this->materialsPartsSearchUrl) { ?> data-picker-search-url="<?php echo hsc($this->materialsPartsSearchUrl);?>" data-picker-min-chars="0"<?php } ?>>
						<option value="0"><?php echo KText::_('Add a part to this position');?></option>
						<?php foreach ($this->materialsParts as $partId => $label) { ?>
							<option value="<?php echo (int) $partId;?>"><?php echo hsc($label);?></option>
						<?php } ?>
					</select>
					<input type="number" step="0.0001" min="0" name="quantity" class="form-control cb-bom-qty-input" value="1" />
					<button type="submit" class="btn btn-outline-secondary"><?php echo KText::_('Add');?></button>
				</div>
			</form>
			<?php } ?>

		<?php } ?>

		<?php if ($m['flattened']) { ?>
			<h4 class="cb-bom-position-heading"><?php echo KText::_('Purchasing list for the whole order');?></h4>
			<table class="table cb-bom-table cb-bom-flattened">
				<thead>
					<tr>
						<th><?php echo KText::_('Part');?></th>
						<th class="cb-bom-num"><?php echo KText::_('Quantity');?></th>
						<th><?php echo KText::_('ID in the source');?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($m['flattened'] as $sum) { ?>
						<tr>
							<td><span class="cb-bom-part-number"><?php echo hsc($sum['partNumber']);?></span> <span class="cb-bom-part-title"><?php echo hsc($sum['partTitle']);?></span></td>
							<td class="cb-bom-num"><strong><?php echo $fmt($sum['quantity']);?></strong> <?php echo hsc($sum['unit']);?></td>
							<td><?php echo hsc((string) $sum['externalId']);?></td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		<?php } ?>

		<?php if (!$readOnly && ($this->materialsPushSources || $this->materialsPushes)) { ?>
			<h4 class="cb-bom-position-heading"><?php echo KText::_('Hand-over to the ERP');?></h4>
			<div class="cb-bom-pushes">
				<?php if ($this->materialsPushSources) { ?>
					<div class="cb-bom-push-actions">
						<?php foreach ($this->materialsPushSources as $source) { ?>
							<form method="post" action="<?php echo $task('pushMaterials');?>" class="cb-bom-inline-form cb-bom-push-form">
								<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
								<input type="hidden" name="order_id" value="<?php echo $orderId;?>" />
								<input type="hidden" name="source_id" value="<?php echo (int) $source['id'];?>" />
								<button type="submit" class="btn btn-sm btn-outline-primary" data-busy-label="<?php echo hsc(KText::sprintf('Handing over to %s …', $source['title']));?>"><?php echo hsc(KText::sprintf('Hand over to %s', $source['title']));?></button>
							</form>
						<?php } ?>
					</div>
				<?php } else { ?>
					<p class="cb-bom-note"><?php echo KText::_('No part source can take orders right now - a REST source needs a push URL for that.');?></p>
				<?php } ?>
				<?php if ($this->materialsPushes) { ?>
					<table class="table table-sm cb-bom-table cb-bom-push-log">
						<thead>
							<tr>
								<th><?php echo KText::_('When');?></th>
								<th><?php echo KText::_('To');?></th>
								<th><?php echo KText::_('Result');?></th>
								<th><?php echo KText::_('Document in the ERP');?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ($this->materialsPushes as $push) { ?>
								<tr class="cb-bom-push-<?php echo hsc($push->status);?>">
									<td><?php echo hsc(KenedoTimeHelper::getFormatted($push->pushed_at, 'datetime'));?> <small class="text-body-secondary"><?php echo hsc($push->trigger_kind === ConfigboxBomPushHelper::TRIGGER_STATUS ? KText::_('by order status') : ($push->trigger_kind === ConfigboxBomPushHelper::TRIGGER_API ? KText::_('over the API') : KText::_('by hand')));?></small></td>
									<td><?php echo hsc((string) $push->source_title);?></td>
									<td><span class="badge <?php echo $push->status === ConfigboxBomPushHelper::STATUS_OK ? 'text-bg-success' : 'text-bg-danger';?>"><?php echo hsc($push->status === ConfigboxBomPushHelper::STATUS_OK ? KText::_('Taken') : KText::_('Failed'));?></span> <span class="cb-bom-push-message"><?php echo hsc((string) $push->message);?></span></td>
									<td><?php echo hsc((string) $push->erp_document_id);?></td>
								</tr>
							<?php } ?>
						</tbody>
					</table>
				<?php } ?>
			</div>
		<?php } ?>

	<?php } ?>

</div>
</section>

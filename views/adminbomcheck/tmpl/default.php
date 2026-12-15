<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdminbomcheck */

$route = KLink::getRoute('index.php?option=com_configbox&controller=adminbomcheck');
$statusLabels = array('active' => KText::_('Ready'), 'draft' => KText::_('In progress'));
?>

<div <?php echo $this->getViewAttributes();?>>

	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo KText::_('Materials check');?></h1>
		<div class="cb-task-buttons">
			<form method="post" action="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminbomcheck&task=runAll');?>">
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
				<button type="submit" class="btn btn-outline-secondary"><?php echo KText::_('Run every reference again');?></button>
			</form>
		</div>
	</div>

	<div class="cb-after-title cb-bom-intro">
		<?php echo KText::_('What each materials list forgets, where a part is used, and swapping a part everywhere in one step.');?>
		<?php echo ConfigboxBomHelper::getGettingStartedHint();?>
	</div>

	<?php if (!$this->overview) { ?>
		<p class="cb-bom-empty"><?php echo KText::_('No product has a materials list yet. Open a product and add rows under Materials list.');?></p>
	<?php } else { ?>
		<table class="table cb-bom-table cb-bom-overview">
			<thead>
				<tr>
					<th><?php echo KText::_('Product');?></th>
					<th><?php echo KText::_('List');?></th>
					<th class="cb-bom-num"><?php echo KText::_('Rows');?></th>
					<th><?php echo KText::_('Findings');?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($this->overview as $entry) { ?>
					<tr class="<?php echo ($entry['productId'] === $this->productId) ? 'cb-bom-reference-current' : '';?>">
						<td><a href="<?php echo $route.'&product_id='.$entry['productId'];?>"><?php echo hsc($entry['title']);?></a></td>
						<td><span class="badge <?php echo ($entry['status'] === 'active') ? 'text-bg-success' : 'text-bg-secondary';?>"><?php echo hsc($statusLabels[$entry['status']] ?? $entry['status']);?></span></td>
						<td class="cb-bom-num"><?php echo $entry['rows'];?></td>
						<td>
							<?php if ($entry['danger']) { ?><span class="badge text-bg-danger"><?php echo $entry['danger'];?></span> <?php } ?>
							<?php if ($entry['warning']) { ?><span class="badge text-bg-warning"><?php echo $entry['warning'];?></span> <?php } ?>
							<?php if ($entry['info']) { ?><span class="badge text-bg-secondary"><?php echo $entry['info'];?></span> <?php } ?>
							<?php if (!$entry['danger'] && !$entry['warning'] && !$entry['info']) { ?><span class="badge text-bg-success"><?php echo KText::_('Nothing to report');?></span><?php } ?>
						</td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	<?php } ?>

	<?php if ($this->productId) { ?>
		<section class="cb-bom-findings">
			<h2 class="cb-bom-heading"><?php echo KText::sprintf('Findings for %s', hsc($this->productTitle));?></h2>
			<?php if (!$this->findings) { ?>
				<p class="cb-bom-empty"><?php echo KText::_('Nothing to report.');?></p>
			<?php } else { ?>
				<ul class="cb-bom-finding-list">
					<?php foreach ($this->findings as $finding) { ?>
						<li class="cb-bom-finding cb-bom-finding-<?php echo hsc($finding['level']);?>">
							<span class="badge <?php echo array('danger' => 'text-bg-danger', 'warning' => 'text-bg-warning', 'info' => 'text-bg-secondary')[$finding['level']];?>">&nbsp;</span>
							<?php echo hsc($finding['text']);?>
							<?php if ($finding['rowId']) { ?>
								<a class="cb-bom-finding-link" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminbomitems&task=edit&id='.(int) $finding['rowId']);?>"><?php echo KText::_('Open the row');?></a>
							<?php } ?>
							<?php if ($finding['referenceId']) { ?>
								<a class="cb-bom-finding-link" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminbompreview&reference_id='.(int) $finding['referenceId']);?>"><?php echo KText::_('Open in the preview');?></a>
							<?php } ?>
						</li>
					<?php } ?>
				</ul>
			<?php } ?>
			<p>
				<a class="btn btn-sm btn-outline-secondary" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminbompreview&product_id='.$this->productId);?>"><?php echo KText::_('Open the materials preview');?></a>
				<a class="btn btn-sm btn-outline-secondary" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminproducts&task=edit&id='.$this->productId);?>"><?php echo KText::_('Open the product');?></a>
			</p>
			<div class="cb-bom-spreadsheet">
				<h3 class="cb-bom-subheading"><?php echo KText::_('Spreadsheet round trip');?></h3>
				<p class="form-text"><?php echo KText::_('Export the rows - and every grid cell, the undecided ones included - edit the file in a spreadsheet, and import it. The import shows what would change and applies exactly that. It never removes a row.');?></p>
				<p>
					<a class="btn btn-sm btn-outline-secondary" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminbomcheck&task=exportRows&product_id='.$this->productId);?>"><?php echo KText::_('Export rows as CSV');?></a>
				</p>
				<?php if ($this->importPreview !== null) { ?>
					<?php if ($this->importPreview['problems']) { ?>
						<div class="alert alert-danger">
							<strong><?php echo KText::_('The file cannot be applied as it is.');?></strong>
							<ul class="mb-0">
								<?php foreach ($this->importPreview['problems'] as $problem) { ?><li><?php echo hsc($problem);?></li><?php } ?>
							</ul>
						</div>
					<?php } elseif (!$this->importPreview['changes']) { ?>
						<div class="alert alert-info"><?php echo KText::_('The file changes nothing.');?></div>
					<?php } else { ?>
						<table class="table table-sm cb-bom-table cb-bom-diff">
							<thead><tr><th><?php echo KText::_('Row');?></th><th><?php echo KText::_('What');?></th><th><?php echo KText::_('From');?></th><th><?php echo KText::_('To');?></th></tr></thead>
							<tbody>
								<?php foreach ($this->importPreview['changes'] as $change) { ?>
									<tr>
										<td><?php echo hsc($change['label']);?></td>
										<td><?php echo hsc($change['field']);?></td>
										<td><?php echo hsc($change['from']);?></td>
										<td><strong><?php echo hsc($change['to']);?></strong></td>
									</tr>
								<?php } ?>
							</tbody>
						</table>
						<form method="post" action="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminbomcheck&task=importRows');?>">
							<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
							<input type="hidden" name="product_id" value="<?php echo (int) $this->productId;?>" />
							<input type="hidden" name="apply" value="1" />
							<input type="hidden" name="csv_content" value="<?php echo hsc($this->importCsv);?>" />
							<button type="submit" class="btn btn-sm btn-primary"><?php echo KText::sprintf('Apply these %s changes', count($this->importPreview['changes']));?></button>
						</form>
					<?php } ?>
				<?php } ?>
				<form method="post" enctype="multipart/form-data" action="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminbomcheck&task=importRows');?>" class="cb-bom-import">
					<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
					<input type="hidden" name="product_id" value="<?php echo (int) $this->productId;?>" />
					<input type="file" name="csv_file" accept=".csv,text/csv" class="form-control form-control-sm" />
					<button type="submit" class="btn btn-sm btn-outline-secondary"><?php echo KText::_('Show what the file would change');?></button>
				</form>
			</div>
			<form method="post" action="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminbomcheck&task=seedFromSkus');?>" class="cb-bom-seed">
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
				<input type="hidden" name="product_id" value="<?php echo (int) $this->productId;?>" />
				<button type="submit" class="btn btn-sm btn-outline-secondary"><?php echo KText::_('Seed rows from the answers\' SKUs');?></button>
				<span class="form-text"><?php echo KText::_('For every answer with a SKU - a provisional part with that number if the catalogue has none, and a row of one when the answer is chosen. Safe to run again - what is there stays.');?></span>
			</form>
		</section>
	<?php } ?>

	<section class="cb-bom-tools">

		<div class="cb-bom-tool">
			<h2 class="cb-bom-heading"><?php echo KText::_('Where is a part used');?></h2>
			<form class="cb-filters" method="get" action="<?php echo $route;?>">
				<input type="hidden" name="option" value="com_configbox" />
				<input type="hidden" name="controller" value="adminbomcheck" />
				<div class="cb-filter input-group">
					<select class="cb-list-filter form-select" name="part_id">
						<option value="0"><?php echo KText::_('Pick a part');?></option>
						<?php foreach ($this->parts as $partId => $label) { ?>
							<option value="<?php echo (int) $partId;?>"<?php echo ($partId === $this->partId) ? ' selected' : '';?>><?php echo hsc($label);?></option>
						<?php } ?>
					</select>
				</div>
				<div class="cb-filter input-group">
					<button type="submit" class="btn btn-outline-secondary"><?php echo KText::_('Show');?></button>
				</div>
			</form>
			<?php if ($this->partId) { ?>
				<?php if (!$this->uses) { ?>
					<p class="cb-bom-empty"><?php echo KText::_('Nothing uses this part. It can be removed.');?></p>
				<?php } else { ?>
					<ul class="cb-bom-uses">
						<?php foreach ($this->uses as $use) { ?><li><?php echo hsc($use);?></li><?php } ?>
					</ul>
				<?php } ?>
			<?php } ?>
		</div>

		<div class="cb-bom-tool">
			<h2 class="cb-bom-heading"><?php echo KText::_('Replace a part everywhere');?></h2>
			<form class="cb-filters" method="post" action="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminbomcheck&task=replacePart');?>">
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
				<div class="cb-filter input-group">
					<span class="input-group-text"><?php echo KText::_('Replace');?></span>
					<select class="cb-list-filter form-select" name="from_part_id">
						<option value="0"><?php echo KText::_('Pick a part');?></option>
						<?php foreach ($this->parts as $partId => $label) { ?>
							<option value="<?php echo (int) $partId;?>"<?php echo ($partId === $this->partId) ? ' selected' : '';?>><?php echo hsc($label);?></option>
						<?php } ?>
					</select>
				</div>
				<div class="cb-filter input-group">
					<span class="input-group-text"><?php echo KText::_('with');?></span>
					<select class="cb-list-filter form-select" name="to_part_id">
						<option value="0"><?php echo KText::_('Pick a part');?></option>
						<?php foreach ($this->parts as $partId => $label) { ?>
							<option value="<?php echo (int) $partId;?>"><?php echo hsc($label);?></option>
						<?php } ?>
					</select>
				</div>
				<div class="cb-filter input-group">
					<button type="submit" class="btn btn-outline-primary"><?php echo KText::_('Replace on every row, cell and kit');?></button>
				</div>
			</form>
			<div class="form-text"><?php echo KText::_('The old part stays in the catalogue. Every affected product gets a line in its history and its references run again.');?></div>
		</div>

	</section>

</div>

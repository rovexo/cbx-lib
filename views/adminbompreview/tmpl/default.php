<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdminbompreview */

$route = KLink::getRoute('index.php?option=com_configbox&controller=adminbompreview');
$fmt = 'ConfigboxBomHelper::formatNumberForReader';
?>

<div <?php echo $this->getViewAttributes();?>>

	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo KText::_('Materials preview');?></h1>
	</div>

	<div class="cb-after-title cb-bom-intro">
		<?php echo KText::_('Pick a product and choose answers, or name a cart position, to see the materials the product\'s list gives - with why every line is there, and why the other rows are not.');?>
		<?php echo ConfigboxBomHelper::getGettingStartedHint();?>
	</div>

	<?php if ($this->inputError) { ?>
		<div class="alert alert-warning"><?php echo hsc($this->inputError);?></div>
	<?php } ?>

	<form class="cb-filters cb-bom-picker" method="get" action="<?php echo $route;?>">

		<input type="hidden" name="option" value="com_configbox" />
		<input type="hidden" name="controller" value="adminbompreview" />

		<div class="cb-filter input-group">
			<select class="cb-list-filter form-select" name="product_id">
				<option value="0"><?php echo KText::_('Pick a product');?></option>
				<?php foreach ($this->products as $productId => $title) { ?>
					<option value="<?php echo (int) $productId;?>"<?php echo ($this->productId === (int) $productId && !$this->positionId) ? ' selected' : '';?>><?php echo hsc($title);?></option>
				<?php } ?>
			</select>
		</div>

		<div class="cb-filter input-group">
			<span class="input-group-text"><?php echo KText::_('or cart position ID');?></span>
			<input type="number" min="0" class="cb-list-filter form-control cb-bom-position" name="position_id" value="<?php echo $this->positionId ?: '';?>" />
		</div>

		<div class="cb-filter input-group">
			<button type="submit" class="btn btn-outline-secondary"><?php echo KText::_('Load');?></button>
		</div>

	</form>

	<?php if ($this->productId && !$this->positionId) { ?>

		<form class="cb-bom-answers" method="get" action="<?php echo $route;?>">

			<input type="hidden" name="option" value="com_configbox" />
			<input type="hidden" name="controller" value="adminbompreview" />
			<input type="hidden" name="product_id" value="<?php echo $this->productId;?>" />
			<input type="hidden" name="resolve" value="1" />

			<?php if (!$this->questions) { ?>
				<p class="cb-bom-empty"><?php echo KText::_('This product has no questions yet.');?></p>
			<?php } ?>

			<?php $lastPage = null; foreach ($this->questions as $question) { ?>

				<?php if ($question['pageTitle'] !== $lastPage) { $lastPage = $question['pageTitle']; ?>
					<h3 class="cb-bom-page"><?php echo hsc($question['pageTitle']);?></h3>
				<?php } ?>

				<div class="cb-bom-question">
					<label for="cb-bom-s-<?php echo $question['id'];?>" class="form-label"><?php echo hsc($question['title']);?></label>
					<?php $current = isset($this->selections[$question['id']]) ? (string) $this->selections[$question['id']] : ''; ?>
					<?php if ($question['hasAnswers']) { ?>
						<select id="cb-bom-s-<?php echo $question['id'];?>" class="form-select" name="s[<?php echo $question['id'];?>]">
							<option value=""><?php echo KText::_('No selection');?></option>
							<?php foreach ($question['answers'] as $answerId => $answerTitle) { ?>
								<option value="<?php echo (int) $answerId;?>"<?php echo ($current === (string) $answerId) ? ' selected' : '';?>><?php echo hsc($answerTitle);?></option>
							<?php } ?>
						</select>
					<?php } else { ?>
						<input id="cb-bom-s-<?php echo $question['id'];?>" type="text" class="form-control" name="s[<?php echo $question['id'];?>]" value="<?php echo hsc($current);?>" placeholder="<?php echo hsc(KText::_('The customer\'s entry'));?>" />
					<?php } ?>
				</div>

			<?php } ?>

			<div class="cb-bom-question cb-bom-quantity">
				<label for="cb-bom-quantity" class="form-label"><?php echo KText::_('Configured units');?></label>
				<input id="cb-bom-quantity" type="number" min="1" step="1" class="form-control" name="position_quantity" value="<?php echo $this->positionQuantity;?>" />
			</div>

			<div class="cb-bom-actions">
				<button type="submit" class="btn btn-primary"><?php echo KText::_('Show the materials');?></button>
			</div>

		</form>

	<?php } ?>

	<?php if ($this->resolution) { $r = $this->resolution; ?>

		<section class="cb-bom-result">

			<div class="cb-bom-summary">
				<span class="badge <?php echo ($r['status'] === 'active') ? 'text-bg-success' : 'text-bg-secondary';?>">
					<?php echo ($r['status'] === 'active') ? KText::_('List is ready') : KText::_('List in progress');?>
				</span>
				<span class="cb-bom-summary-item"><?php echo KText::sprintf('Revision %s', (int) $r['revision']);?></span>
				<span class="cb-bom-summary-item"><?php echo KText::sprintf('%s lines', (int) $r['totals']['lines']);?></span>
				<?php if ($r['positionQuantity'] > 1) { ?>
					<span class="cb-bom-summary-item"><?php echo KText::sprintf('%s configured units', (int) $r['positionQuantity']);?></span>
				<?php } ?>
				<?php if ($r['totals']['weight'] !== null) { ?>
					<span class="cb-bom-summary-item"><?php echo KText::sprintf('Weight %s %s', $fmt($r['totals']['weight']), CbSettings::getInstance()->get('weightunits'));?></span>
				<?php } ?>
				<?php if ($this->showCosts && $r['totals']['cost'] !== null) { ?>
					<span class="cb-bom-summary-item"><?php echo KText::sprintf('Cost %s', cbprice($r['totals']['cost']));?></span>
				<?php } ?>
				<?php if ($r['totals']['problems']) { ?>
					<span class="badge text-bg-danger"><?php echo KText::sprintf('%s need attention', (int) $r['totals']['problems']);?></span>
				<?php } ?>
			</div>

			<?php if ($r['problems']) { ?>
				<div class="alert alert-danger cb-bom-problems">
					<ul>
						<?php foreach ($r['problems'] as $problem) { ?>
							<li><?php echo hsc($problem);?></li>
						<?php } ?>
					</ul>
				</div>
			<?php } ?>

			<?php if ($r['finishedItem']) { ?>
				<div class="alert alert-info">
					<?php echo KText::sprintf('This configuration is the stocked item %s %s - the lines below are for information.', hsc($r['finishedItem']['partNumber']), hsc($r['finishedItem']['partTitle']));?>
				</div>
			<?php } ?>

			<h2 class="cb-bom-heading"><?php echo KText::_('Materials');?>
				<?php if ($r['configurationCode'] !== '') { ?><span class="cb-bom-configuration-code"><?php echo hsc($r['configurationCode']);?></span><?php } ?>
			</h2>

			<?php if (!$r['lines']) { ?>
				<p class="cb-bom-empty"><?php echo KText::_('No row applies to this configuration.');?></p>
			<?php } else { ?>
				<div class="cb-bom-scroll">
				<table class="table cb-bom-table cb-bom-lines">
					<thead>
						<tr>
							<th><?php echo KText::_('Group');?></th>
							<th><?php echo KText::_('Part');?></th>
							<th class="cb-bom-num"><?php echo KText::_('Per unit');?></th>
							<th class="cb-bom-num"><?php echo KText::_('Quantity');?></th>
							<th><?php echo KText::_('Cut');?></th>
							<th><?php echo KText::_('Why');?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($r['lines'] as $line) { ?>
							<tr class="<?php echo ($line['problem'] !== '') ? 'cb-bom-line-problem' : '';?>">
								<td><?php echo hsc($line['groupTitle']);?></td>
								<td>
									<span class="cb-bom-part-number"><?php echo hsc($line['partNumber']);?></span>
									<span class="cb-bom-part-title"><?php echo hsc($line['partTitle']);?></span>
									<?php if ($line['partStatus'] === ConfigboxModelParts::STATUS_PROVISIONAL) { ?><span class="badge text-bg-warning"><?php echo KText::_('Provisional');?></span><?php } ?>
									<?php if ($line['partStatus'] === ConfigboxModelParts::STATUS_OBSOLETE) { ?><span class="badge text-bg-danger"><?php echo KText::_('Obsolete');?></span><?php } ?>
									<?php $attributes = $line['attributes']; unset($attributes['configuration_code']); ?>
									<?php if ($attributes) { ?>
										<dl class="cb-bom-attributes">
											<?php foreach ($attributes as $name => $value) { ?>
												<dt><?php echo hsc($name);?></dt><dd><?php echo hsc($value);?></dd>
											<?php } ?>
										</dl>
									<?php } ?>
								</td>
								<td class="cb-bom-num"><?php echo $fmt($line['quantityPerUnit']);?> <?php echo hsc($line['unit']);?></td>
								<td class="cb-bom-num"><strong><?php echo $fmt($line['quantity']);?></strong> <?php echo hsc($line['unit']);?></td>
								<td>
									<?php if ($line['cut']) { ?>
										<?php echo $fmt($line['cut']['pieces']);?> &times; <?php echo ($line['cut']['length'] === null) ? '?' : $fmt($line['cut']['length']);?><?php if ($line['cut']['width'] !== null) { ?> &times; <?php echo $fmt($line['cut']['width']);?><?php } ?> <?php echo hsc($line['cut']['unit']);?>
									<?php } ?>
								</td>
								<td class="cb-bom-why">
									<?php if ($line['problem'] !== '') { ?><div class="cb-bom-problem"><?php echo hsc($line['problem']);?></div><?php } ?>
									<?php echo hsc($line['reason']);?>
								</td>
							</tr>
						<?php } ?>
					</tbody>
				</table>
				</div>
			<?php } ?>

			<?php if ($r['flattened']) { ?>
				<h2 class="cb-bom-heading"><?php echo KText::_('Purchasing list');?></h2>
				<div class="cb-bom-scroll">
				<table class="table cb-bom-table cb-bom-flattened">
					<thead>
						<tr>
							<th><?php echo KText::_('Part');?></th>
							<th class="cb-bom-num"><?php echo KText::_('Quantity');?></th>
							<?php if ($this->showCosts) { ?><th class="cb-bom-num"><?php echo KText::_('Cost');?></th><?php } ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($r['flattened'] as $sum) { ?>
							<tr>
								<td><span class="cb-bom-part-number"><?php echo hsc($sum['partNumber']);?></span> <span class="cb-bom-part-title"><?php echo hsc($sum['partTitle']);?></span></td>
								<td class="cb-bom-num"><strong><?php echo $fmt($sum['quantity']);?></strong> <?php echo hsc($sum['unit']);?></td>
								<?php if ($this->showCosts) { ?><td class="cb-bom-num"><?php echo ($sum['unitCost'] === null) ? '' : cbprice($sum['unitCost'] * $sum['quantity']);?></td><?php } ?>
							</tr>
						<?php } ?>
					</tbody>
				</table>
				</div>
			<?php } ?>

			<?php if ($r['skipped']) { ?>
				<h2 class="cb-bom-heading"><?php echo KText::_('Rows that do not apply');?></h2>
				<div class="cb-bom-scroll">
				<table class="table cb-bom-table cb-bom-skipped">
					<thead>
						<tr>
							<th><?php echo KText::_('Group');?></th>
							<th><?php echo KText::_('Part');?></th>
							<th><?php echo KText::_('Why not');?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($r['skipped'] as $skipped) { ?>
							<tr>
								<td><?php echo hsc($skipped['groupTitle']);?></td>
								<?php if ($skipped['partNumber'] !== '') { ?>
									<td><span class="cb-bom-part-number"><?php echo hsc($skipped['partNumber']);?></span> <span class="cb-bom-part-title"><?php echo hsc($skipped['partTitle']);?></span></td>
								<?php } else { ?>
									<td><span class="cb-bom-part-title"><?php echo hsc(!empty($skipped['what']) ? $skipped['what'] : KText::_('No part'));?></span></td>
								<?php } ?>
								<td class="cb-bom-why"><?php echo hsc($skipped['why']);?></td>
							</tr>
						<?php } ?>
					</tbody>
				</table>
				</div>
			<?php } ?>

			<?php if (!$this->positionId) { ?>
				<form class="cb-bom-save-reference" method="post" action="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminbompreview&task=saveReference');?>">
					<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
					<input type="hidden" name="product_id" value="<?php echo $this->productId;?>" />
					<input type="hidden" name="position_quantity" value="<?php echo $this->positionQuantity;?>" />
					<?php foreach ($this->selections as $questionId => $selection) { ?>
						<input type="hidden" name="s[<?php echo (int) $questionId;?>]" value="<?php echo hsc($selection);?>" />
					<?php } ?>
					<div class="input-group">
						<input type="text" class="form-control" name="reference_title" placeholder="<?php echo hsc(KText::_('What this configuration stands for'));?>" />
						<button type="submit" class="btn btn-outline-primary"><?php echo KText::_('Save as reference');?></button>
					</div>
					<div class="form-text"><?php echo KText::_('Keeps these selections and this result as what the list is supposed to give. Every later change to the list runs it again.');?></div>
				</form>
			<?php } ?>

		</section>

	<?php } ?>

	<?php if ($this->productId && $this->references) { ?>

		<section class="cb-bom-references">

			<div class="cb-bom-references-head">
				<h2 class="cb-bom-heading"><?php echo KText::_('Reference configurations');?></h2>
				<form method="post" action="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminbompreview&task=runReferences');?>">
					<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
					<input type="hidden" name="product_id" value="<?php echo $this->productId;?>" />
					<?php foreach ($this->selections as $questionId => $selection) { ?>
						<input type="hidden" name="s[<?php echo (int) $questionId;?>]" value="<?php echo hsc($selection);?>" />
					<?php } ?>
					<button type="submit" class="btn btn-sm btn-outline-secondary"><?php echo KText::_('Run all again');?></button>
				</form>
			</div>

			<div class="cb-bom-scroll">
			<table class="table cb-bom-table cb-bom-reference-table">
				<thead>
					<tr>
						<th><?php echo KText::_('Reference');?></th>
						<th><?php echo KText::_('Result');?></th>
						<th><?php echo KText::_('What changed');?></th>
						<th><?php echo KText::_('Last run');?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($this->references as $reference) { ?>
						<?php
						$badge = array('pass' => 'text-bg-success', 'differs' => 'text-bg-danger', 'error' => 'text-bg-danger', 'stale' => 'text-bg-warning', '' => 'text-bg-secondary');
						$labels = ConfigboxModelBomReferenceConfigs::getResultChoices();
						$d = $reference->diff;
						?>
						<tr class="<?php echo ((int) $reference->id === $this->referenceId) ? 'cb-bom-reference-current' : '';?>">
							<td>
								<a href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminbompreview&reference_id='.(int) $reference->id);?>"><?php echo hsc($reference->title);?></a>
							</td>
							<td><span class="badge <?php echo $badge[$reference->last_result] ?? 'text-bg-secondary';?>"><?php echo hsc($labels[$reference->last_result] ?? $reference->last_result);?></span></td>
							<td class="cb-bom-why">
								<?php foreach ((array) ($d['added'] ?? array()) as $part) { ?><div><?php echo KText::sprintf('%s %s %s is new', $fmt($part['quantity']), hsc($part['unit']), hsc($part['partNumber']));?></div><?php } ?>
								<?php foreach ((array) ($d['removed'] ?? array()) as $part) { ?><div><?php echo KText::sprintf('%s %s %s is gone', $fmt($part['quantity']), hsc($part['unit']), hsc($part['partNumber']));?></div><?php } ?>
								<?php foreach ((array) ($d['changed'] ?? array()) as $part) { ?><div><?php echo KText::sprintf('%s went from %s to %s %s', hsc($part['partNumber']), $fmt($part['from']), $fmt($part['to']), hsc($part['unit']));?></div><?php } ?>
								<?php foreach ((array) ($d['problems'] ?? array()) as $problem) { ?><div class="cb-bom-problem"><?php echo hsc($problem);?></div><?php } ?>
							</td>
							<td><?php echo $reference->last_run_at ? hsc(KenedoTimeHelper::getFormatted($reference->last_run_at, 'datetime')) : '';?></td>
							<td class="cb-bom-reference-actions">
								<?php if ($reference->last_result === ConfigboxModelBomReferenceConfigs::RESULT_DIFFERS) { ?>
									<form method="post" action="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminbompreview&task=acceptReference');?>">
										<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
										<input type="hidden" name="product_id" value="<?php echo $this->productId;?>" />
										<input type="hidden" name="reference_id" value="<?php echo (int) $reference->id;?>" />
										<?php foreach ($this->selections as $questionId => $selection) { ?>
											<input type="hidden" name="s[<?php echo (int) $questionId;?>]" value="<?php echo hsc($selection);?>" />
										<?php } ?>
										<button type="submit" class="btn btn-sm btn-outline-secondary"><?php echo KText::_('Accept the new result');?></button>
									</form>
								<?php } ?>
							</td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
			</div>

		</section>

	<?php } ?>

</div>

<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The production sheet. Print-first: black on white, one table per position, the purchasing list
 * last, a page break before it. Costs never appear unless the view says so - this goes to the shop
 * floor.
 *
 * @var $this ConfigboxViewAdminordermaterialspdf
 */
$m = $this->materials;
$fmt = 'ConfigboxBomHelper::formatNumberForReader';
$orderId = (int) $this->orderRecord->id;
?>
<!DOCTYPE html>
<html lang="<?php echo KText::getLanguageCode();?>">
<head>
	<meta charset="UTF-8">
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
	<?php echo $this->pdfDocument->getViewOutput('styles');?>
	<link type="text/css" rel="stylesheet" href="<?php echo $this->hrefCssSystem;?>" />
	<link type="text/css" rel="stylesheet" href="<?php echo $this->hrefCssCustom;?>" />
	<title><?php echo KText::sprintf('Production sheet for order %s', $orderId);?></title>
</head>
<body class="body-pdf body-pdf-materials">

<?php
// The letterhead every store PDF has (the pdfdocument view). The footer and page numbers are drawn on
// every page by the slip's own 'header_footer' template once the document is laid out - see the view's
// $pageDecorationView.
echo $this->pdfDocument->getViewOutput('letterhead');
?>

<div id="com_configbox" class="cb-content"><div class="view-materials-pdf">

	<h1><?php echo KText::sprintf('Production sheet for order %s', $orderId);?></h1>

	<table class="sheet-facts">
		<tr>
			<th><?php echo KText::_('Order');?></th><td><?php echo $orderId;?></td>
			<th><?php echo KText::_('Date');?></th><td><?php echo hsc(KenedoTimeHelper::getFormatted($this->orderRecord->created_on));?></td>
			<th><?php echo KText::_('Customer');?></th><td><?php echo hsc(trim($this->orderRecord->orderAddress->billing_company_name.' '.$this->orderRecord->orderAddress->billing_firstname.' '.$this->orderRecord->orderAddress->billing_lastname));?></td>
			<th><?php echo KText::_('List revision');?></th><td><?php echo hsc($m['revisionRange']);?></td>
		</tr>
	</table>

	<?php if (!$m['hasLines']) { ?>
		<p><?php echo KText::_('No materials were frozen with this order - the products had no ready materials list when it was placed.');?></p>
	<?php } ?>

	<?php foreach ($m['positions'] as $index => $position) { ?>

		<h2>
			<?php echo KText::sprintf('Position %s', $index + 1);?>: <?php echo hsc($position['productTitle']);?>
			<span class="quantity">&times; <?php echo (int) $position['quantity'];?></span>
			<?php if ($position['configurationCode'] !== '') { ?><span class="configuration-code"><?php echo hsc($position['configurationCode']);?></span><?php } ?>
		</h2>

		<?php if (!$position['lines']) { ?>
			<p><?php echo KText::_('No materials for this position.');?></p>
			<?php continue; ?>
		<?php } ?>

		<table class="lines">
			<thead>
				<tr>
					<th class="num">#</th>
					<th><?php echo KText::_('Part number');?></th>
					<th><?php echo KText::_('Part');?></th>
					<th class="num"><?php echo KText::_('Quantity');?></th>
					<th><?php echo KText::_('Cut');?></th>
					<th><?php echo KText::_('Attributes');?></th>
					<th class="check"><?php echo KText::_('Done');?></th>
				</tr>
			</thead>
			<tbody>
				<?php $n = 0; foreach ($position['lines'] as $line) {
					if ($line->is_removed) { continue; }
					$n++;
					$attributes = ConfigboxBomHelper::decodeAttributes($line->attributes);
					unset($attributes['configuration_code']);
					?>
					<tr class="<?php echo ($line->problem !== '') ? 'problem' : '';?>">
						<td class="num"><?php echo $n;?></td>
						<td class="part-number"><?php echo hsc($line->part_number);?></td>
						<td>
							<?php echo hsc($line->part_title);?>
							<?php if ($line->group_title !== '') { ?><span class="group"><?php echo hsc($line->group_title);?></span><?php } ?>
							<?php if ($line->problem !== '') { ?><div class="problem-text"><?php echo hsc($line->problem);?></div><?php } ?>
						</td>
						<td class="num"><strong><?php echo $fmt($line->quantity);?></strong> <?php echo hsc($line->unit);?></td>
						<td>
							<?php if ($line->cut_length !== null) { ?>
								<?php echo $fmt($line->cut_pieces);?> &times; <?php echo $fmt($line->cut_length);?><?php if ($line->cut_width !== null) { ?> &times; <?php echo $fmt($line->cut_width);?><?php } ?> <?php echo hsc($line->cut_unit);?>
							<?php } ?>
						</td>
						<td class="attributes">
							<?php foreach ($attributes as $name => $value) { ?>
								<div><span class="attribute-name"><?php echo hsc($name);?>:</span> <?php echo hsc($value);?></div>
							<?php } ?>
						</td>
						<td class="check"><div class="checkbox"></div></td>
					</tr>
				<?php } ?>
			</tbody>
		</table>

	<?php } ?>

	<?php if ($m['flattened']) { ?>
		<div class="page-break"></div>
		<h2><?php echo KText::_('Purchasing list');?> <span class="quantity"><?php echo KText::sprintf('order %s, every position summed', $orderId);?></span></h2>
		<table class="lines purchasing">
			<thead>
				<tr>
					<th><?php echo KText::_('Part number');?></th>
					<th><?php echo KText::_('Part');?></th>
					<th class="num"><?php echo KText::_('Quantity');?></th>
					<th><?php echo KText::_('ID in the source');?></th>
					<th class="check"><?php echo KText::_('Done');?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($m['flattened'] as $sum) { ?>
					<tr>
						<td class="part-number"><?php echo hsc($sum['partNumber']);?></td>
						<td><?php echo hsc($sum['partTitle']);?></td>
						<td class="num"><strong><?php echo $fmt($sum['quantity']);?></strong> <?php echo hsc($sum['unit']);?></td>
						<td><?php echo hsc((string) $sum['externalId']);?></td>
						<td class="check"><div class="checkbox"></div></td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
		<?php if ($m['totals']['weight'] !== null) { ?>
			<p class="totals"><?php echo KText::sprintf('Materials weight %s kg', $fmt($m['totals']['weight']));?></p>
		<?php } ?>
	<?php } ?>

</div></div>

</body>
</html>

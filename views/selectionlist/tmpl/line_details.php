<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewSelectionlist */

// Every selection of the line: the question and its answer, by the product's pages (their titles only when
// there is more than one), the answer's price where it may be shown, the configuration code at the end.
// On a narrow screen the question stands above its answer (storefront.css).
$columns = $this->showPrices ? 3 : 2;
?>
<table class="cb-summary-table cb-line-selections-table">
	<?php foreach ($this->groups as $group) { ?>
		<tbody class="cb-line-selections-group" data-page-id="<?php echo (int) $group['pageId'];?>">
			<?php if ($this->showsGroupTitles() && $group['title'] !== '') { ?>
				<tr class="cb-line-selections-page">
					<th scope="rowgroup" colspan="<?php echo (int) $columns;?>"><?php echo hsc($group['title']);?></th>
				</tr>
			<?php } ?>
			<?php foreach ($group['items'] as $item) { ?>
				<tr class="cb-line-selection"<?php echo $item['questionId'] ? ' data-question-id="'.(int) $item['questionId'].'"' : '';?>>
					<th scope="row" class="cb-line-selection-question"><?php echo hsc($item['question']);?></th>
					<td class="cb-line-selection-answer">
						<?php if (!empty($item['downloadUrl'])) { ?>
							<a class="cb-line-selection-file" href="<?php echo hsc($item['downloadUrl']);?>" download="<?php echo hsc($item['answer']);?>"><?php echo hsc($item['answer']);?></a>
						<?php } else { ?>
							<?php echo hsc($item['answer']);?>
						<?php } ?>
					</td>
					<?php if ($this->showPrices) { ?>
						<td class="cb-summary-price cb-line-selection-price"><?php echo $this->getPriceHtml($item['priceNet']);?></td>
					<?php } ?>
				</tr>
			<?php } ?>
		</tbody>
	<?php } ?>
	<?php if ($this->configurationCode !== '') { ?>
		<tfoot>
			<tr class="cb-line-selections-code">
				<th scope="row"><?php echo KText::_('COMMERCE2_PDF_CONFIGURATION_CODE', 'Configuration code');?></th>
				<td colspan="<?php echo (int) $columns - 1;?>"><?php echo hsc($this->configurationCode);?></td>
			</tr>
		</tfoot>
	<?php } ?>
</table>

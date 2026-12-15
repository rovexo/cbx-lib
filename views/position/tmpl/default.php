<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewPosition */
$showNet = ($this->position) ? ConfigboxPrices::groupShowsNet($this->record->groupData->b2b_mode) : true;
?>

<?php if ($this->position) { ?>

	<div <?php echo $this->getViewAttributes();?>>
		<div class="position-details position-product-id-<?php echo intval($this->position->id);?><?php echo ($this->inAdmin && $this->positionImageSrc) ? ' position-details--with-image' : '';?>">

			<div class="position-record">

				<div class="position-product-title"><?php echo hsc($this->position->productTitle);?></div>

				<?php if ($this->showSkus && $this->position->product_sku) { ?>
					<div class="position-product-sku"><?php echo KText::_('Product SKU');?>: <?php echo hsc($this->position->product_sku);?></div>
				<?php } ?>

				<?php if ($this->showConfigurationCode && !empty($this->position->configuration_code)) { ?>
					<div class="position-configuration-code"><?php echo KText::_('COMMERCE2_PDF_CONFIGURATION_CODE', 'Configuration code');?>: <?php echo hsc($this->position->configuration_code);?></div>
				<?php } ?>

				<?php if ($this->inAdmin && !empty($this->position->taxCode)) { ?>
					<div class="position-tax-code-regular"><?php echo KText::_('Tax Code Regular Price');?>: <?php echo hsc($this->position->taxCode);?></div>
				<?php } ?>

				<?php if ($this->inAdmin && !empty($this->position->taxCodeRecurring)) { ?>
					<div class="position-tax-code-recurring"><?php echo KText::_('Tax Code Recurring Price');?>: <?php echo hsc($this->position->taxCodeRecurring);?></div>
				<?php } ?>

				<?php if ($this->positionImageSrc) { ?>
					<div class="position-image">
						<img src="<?php echo $this->positionImageSrc;?>"
						     width="<?php echo hsc($this->positionImageWidth);?>"
						     height="<?php echo hsc($this->positionImageHeight);?>"
						     <?php if ($this->showIn == 'quotation') {
							     // The PDFs (quotation, slip): the size in pt, the same in print at any resolution
							     ?>style="width: <?php echo round($this->positionImageWidth * 0.75, 2);?>pt; height: <?php echo round($this->positionImageHeight * 0.75, 2);?>pt;"<?php
						     } ?>
						     alt="<?php echo hsc($this->position->productTitle);?>" />
					</div>
				<?php } ?>

				<?php if ($this->position->configuration) {
					// The selections shown, and the ones folded away (on screen) or left out (in a mail).
					// Documents (the quotation, the slip) print every one of them.
					$purpose = $this->displayPurpose ? $this->displayPurpose : $this->showIn;
					$selections = ConfigboxSelectionList::split(array_filter($this->position->configuration, function($selection) {
						return (bool) $selection->show_in_overviews;
					}), ($purpose === 'quotation') ? 0 : null);
					$selectionsInMail = ($purpose === 'emailNotification');
					$selectionsFolded = (count($selections['more']) > 0 && !$selectionsInMail);
					$selectionsTableId = $selectionsFolded ? ConfigboxSelectionList::newId() : '';
					$selectionsColumns = 2 + ($this->showSkus ? 1 : 0) + ($this->position->usesRecurring ? 1 : 0) + 1;
					?>
					<table class="position-selection-table table<?php echo $selectionsFolded ? ' '.ConfigboxSelectionList::collapsedClass() : '';?>"<?php echo $selectionsFolded ? ' id="'.hsc($selectionsTableId).'"' : '';?>>
						<thead>
						<tr>
							<th class="heading-selections" colspan="2"><?php echo KText::_('Your Selections');?></th>
							<?php if ($this->showSkus) { ?>
								<th class="heading-sku"><?php echo KText::_('SKU');?></th>
							<?php } ?>
							<?php if ($this->position->usesRecurring) { ?>
								<th class="heading-price-recurring price-field"><?php echo hsc($this->position->priceLabelRecurring);?></th>
							<?php } ?>
							<th class="heading-price price-field"><?php echo hsc($this->position->priceLabel);?></th>
						</tr>
						</thead>
						<tbody>
						<?php // output_value is HTML-safe already (escaped in view.html.php) - do not escape it again ?>
						<?php foreach ($selectionsInMail ? $selections['shown'] : array_merge($selections['shown'], $selections['more']) as $selectionIndex => $selection) { ?>
							<?php if ($selection->show_in_overviews) { ?>
								<tr class="position-selection position-selection-question-id-<?php echo (int)$selection->question_id;?><?php echo ($selectionIndex >= count($selections['shown'])) ? ' '.ConfigboxSelectionList::extraClass() : '';?>">
									<td class="position-question-title"><?php echo hsc($selection->questionTitle);?></td>
									<td class="position-question-output-value"><?php echo ($selection->answer_id) ? hsc($selection->optionTitle) : $selection->output_value;?></td>

									<?php if ($this->showSkus) { ?>
										<td class="position-question-sku"><?php echo ($selection->option_sku) ? hsc($selection->option_sku) : '';?></td>
									<?php } ?>
									<?php if ($this->position->usesRecurring) { ?>
										<td class="position-question-price-recurring price-field"><?php echo cbprice( $showNet ? $selection->priceRecurringNet : $selection->priceRecurringGross , true, true);?></td>
									<?php } ?>
									<td class="position-question-price price-field"><?php echo cbprice( $showNet ? $selection->priceNet : $selection->priceGross , true, true);?></td>
								</tr>
							<?php } ?>
						<?php } ?>
						<?php if ($selectionsFolded) { ?>
							<tr class="cb-selections-toggle-row">
								<td colspan="<?php echo (int) $selectionsColumns;?>"><?php echo ConfigboxSelectionList::renderToggle($selectionsTableId, $selections['total']);?></td>
							</tr>
						<?php } elseif ($selectionsInMail && count($selections['more']) > 0) { ?>
							<tr class="position-selections-more">
								<td colspan="<?php echo (int) $selectionsColumns;?>"><?php echo hsc(ConfigboxSelectionList::getMoreText(count($selections['more'])));?><?php if (!empty($this->fullListUrl)) { ?> - <a href="<?php echo hsc($this->fullListUrl);?>"><?php echo KText::_('SELECTIONS_MAIL_SEE_ALL', 'see them all on the order page');?></a><?php } ?></td>
							</tr>
						<?php } ?>
						</tbody>
						<tfoot>
						<?php if ($this->position->productBasePriceNet != 0 || $this->position->productBasePriceRecurringNet != 0) { ?>
							<tr class="position-base-price">
								<td colspan="<?php echo ($this->showSkus) ? '3':'2';?>"><?php echo KText::_('Base Price');?></td>
								<?php if ($this->position->usesRecurring) { ?>
									<td class="position-base-price-recurring price-field"><?php echo cbprice( $showNet ? $this->position->productBasePriceRecurringNet : $this->position->productBasePriceRecurringGross )?></td>
								<?php } ?>
								<td class="position-base-price price-field"><?php echo cbprice( $showNet ? $this->position->productBasePriceNet : $this->position->productBasePriceGross, true, true )?></td>
							</tr>
						<?php } ?>
						<tr class="position-total">
							<td colspan="<?php echo ($this->showSkus) ? '3':'2';?>"><?php echo KText::_('Total');?></td>
							<?php if ($this->position->usesRecurring) { ?>
								<td class="position-total-recurring price-field"><?php echo cbprice( $showNet ? $this->position->totalUnreducedRecurringNet : $this->position->totalUnreducedRecurringGross )?></td>
							<?php } ?>
							<td class="position-total price-field"><?php echo cbprice( $showNet ? $this->position->totalUnreducedNet : $this->position->totalUnreducedGross )?></td>
						</tr>
						</tfoot>
					</table>

				<?php } elseif($this->position->productDescription) { ?>
					<div class="position-description">
						<?php echo $this->position->productDescription;?>
					</div>
				<?php } ?>

				<?php
				if (!empty($this->contentBeneathPositionRecord)) {
					echo $this->contentBeneathPositionRecord;
				}
				?>

			</div>

		</div>
	</div>

<?php } ?>
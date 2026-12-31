<?php
defined('CB_VALID_ENTRY') or die();
/**
 * An answer's price, its reduced price (the old one struck through) and its recurring price, each
 * with its label, then its availability. Where the store shows answer prices as surcharges, the
 * surcharge texts in their place ($this->showSurcharges). configurator.js (updateAnswerPrices) rewrites the figures
 * by their classes and hides a price that becomes 0. Reads $this->currentAnswer.
 *
 * @var $this ConfigboxViewQuestion
 */
$answerPresentation = $this->currentAnswer;
$answerId = intval($answerPresentation->answer->id);
?>
<?php if ($this->showPricing && $this->showSurcharges) {
	// Answer prices as surcharges (ConfigboxAnswerSurchargeHelper): what it costs more or less than the answer
	// chosen now, read out as a sentence; configurator.js (updateAnswerPrices) rewrites every text of the
	// question after each selection. No struck-through old price: it would compare with another amount.
	$surcharge = $answerPresentation->surcharge; ?>
	<span class="cb-tile-aside answer-price-display answer-surcharge" id="answer-price-display-<?php echo $answerId;?>">
		<?php if ($this->surchargeLongest !== '') { ?>
			<span class="answer-surcharge-sizer" aria-hidden="true"><?php echo hsc($this->surchargeLongest);?></span>
		<?php } ?>
		<span class="answer-price-wrapper"<?php echo ($surcharge['priceSurchargeText'] === '') ? ' hidden' : '';?>>
			<span class="answer-price answer-surcharge-text answer-price-<?php echo $answerId;?>" aria-hidden="true"><?php echo hsc($surcharge['priceSurchargeText']);?></span>
			<span class="answer-surcharge-spoken answer-surcharge-spoken-<?php echo $answerId;?>"><?php echo hsc($surcharge['priceSurchargeSpoken']);?></span>
		</span>
		<span class="answer-price-recurring-wrapper"<?php echo ($surcharge['priceRecurringSurchargeText'] === '') ? ' hidden' : '';?>>
			<span class="answer-price-recurring answer-surcharge-text answer-price-recurring-<?php echo $answerId;?>" aria-hidden="true"><?php echo hsc($surcharge['priceRecurringSurchargeText']);?></span>
			<span class="answer-surcharge-spoken answer-surcharge-spoken-recurring-<?php echo $answerId;?>"><?php echo hsc($surcharge['priceRecurringSurchargeSpoken']);?></span>
		</span>
	</span>
<?php } elseif ($this->showPricing) { ?>
	<span class="cb-tile-aside answer-price-display" id="answer-price-display-<?php echo $answerId;?>">
		<?php if ($this->showRegularPrices) { ?>
			<span class="answer-price-wrapper"<?php echo ($answerPresentation->price == 0) ? ' hidden' : '';?>>
				<?php if ($answerPresentation->wasPrice != 0) { ?>
					<span class="answer-was-price answer-was-price-<?php echo $answerId;?>"><?php echo cbprice($answerPresentation->wasPrice);?></span>
				<?php } ?>
				<span class="answer-price answer-price-<?php echo $answerId;?>"><?php echo cbprice($answerPresentation->price);?></span>
				<?php if ($this->priceLabel !== '') { ?>
					<span class="answer-price-label answer-price-label-<?php echo $answerId;?>"><?php echo hsc($this->priceLabel);?></span>
				<?php } ?>
			</span>
		<?php } ?>
		<?php if ($this->showRecurringPrices) { ?>
			<span class="answer-price-recurring-wrapper"<?php echo ($answerPresentation->priceRecurring == 0) ? ' hidden' : '';?>>
				<?php if ($answerPresentation->wasPriceRecurring != 0) { ?>
					<span class="answer-was-price-recurring answer-was-price-recurring-<?php echo $answerId;?>"><?php echo cbprice($answerPresentation->wasPriceRecurring);?></span>
				<?php } ?>
				<span class="answer-price-recurring answer-price-recurring-<?php echo $answerId;?>"><?php echo cbprice($answerPresentation->priceRecurring);?></span>
				<span class="answer-price-recurring-label answer-price-recurring-label-<?php echo $answerId;?>"><?php echo hsc($this->priceLabelRecurring);?></span>
			</span>
		<?php } ?>
	</span>
<?php } ?>
<?php if ($answerPresentation->showAvailabilityInfo) { ?>
	<span class="cb-tile-aside xref-available"><?php echo hsc($answerPresentation->availabilityText);?></span>
<?php } ?>

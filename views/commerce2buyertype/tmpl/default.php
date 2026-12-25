<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Buyertype
 *
 * "I'm buying as": the block. A fixed buyer type (a company account, a sales partner, PunchOut, a store selling to one
 * side only) shows no choice - a company account's member reads "You buy for … (company account)" ($this->fixedLine, bold) with a quiet line under it in the customer area ($this->fixedNote),
 * a store selling to businesses only gets the company fields straight away. Somebody who chose before sees their choice
 * in one line with "Change" (part 'known'); "Change" opens the options in place. Then the two options (part 'choice')
 * and, for "a company", the company fields (part 'company').
 *
 * Hooks: [data-cb-buyer-type] on the block (data-context: checkout | quote_request | account, data-fixed="1" for a
 * fixed type), [data-cb-buyer-company] on the company fields, [data-cb-buyer-vat-notice] on the VAT ID's notice,
 * [data-cb-buyer-known] on the known line, [data-cb-buyer-change] on its button. configbox/buyertype fires
 * `cbBuyerTypeChanged` (detail {buyerType}) on the block.
 */
if (!$this->buyer) {
	return;
}
?>
<div class="cb-buyer-type" data-cb-buyer-type data-context="<?php echo hsc($this->context);?>"<?php echo $this->asksChoice ? '' : ' data-fixed="1"';?> data-chosen="<?php echo hsc($this->chosen);?>"
	data-text-missing="<?php echo hsc($this->messageMissing);?>">

	<?php if (!$this->asksChoice) { ?>
		<input type="hidden" name="buyer_type" value="<?php echo hsc($this->chosen);?>" />
		<?php if ($this->fixedLine !== '') { ?>
			<div class="cb-buyer-type-fixed">
				<p class="cb-buyer-type-fixed-title"><?php echo hsc($this->fixedLine);?></p>
				<?php if ($this->fixedNote !== '') { ?>
					<p class="cb-hint cb-buyer-type-fixed-note"><?php echo hsc($this->fixedNote);?></p>
				<?php } ?>
			</div>
		<?php } ?>
		<?php
		// A store that sells to businesses only: the company's name and VAT ID (the customer area saves them)
		if ($this->showsCompany) {
			$this->renderView('company');
			if ($this->urlSave !== '') {
				$this->renderView('actions');
			}
		}
		?>
	<?php } else { ?>
		<?php
		if ($this->knownTitle !== '') {
			$this->renderView('known');
		}
		?>
		<div class="cb-buyer-type-edit" id="<?php echo hsc($this->getId('edit'));?>"<?php echo ($this->knownTitle !== '' && !$this->startOpen) ? ' hidden' : '';?>>
			<?php
			$this->renderView('choice');
			$this->renderView('company');
			if ($this->urlSave !== '') {
				$this->renderView('actions');
			}
			?>
		</div>
	<?php } ?>

</div>

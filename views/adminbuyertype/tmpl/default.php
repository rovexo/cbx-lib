<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The buyer type panel - see ConfigboxViewAdminbuyertype. "Bought as" (an order) or "Requested as" (a quote), where it
 * came from, what it means; "Not recorded" with the guess and why for a document from before the feature. On an order
 * "Correct" opens the part 'correct' in place (aria-expanded, chevron).
 *
 * @var $this ConfigboxViewAdminbuyertype
 */
$buyer = $this->buyer;
if (!$buyer) {
	return;
}
$formId = 'cb-buyer-type-correct-'.(int) $this->docId;
?>
<div class="cb-buyer-type-panel" data-doc-type="<?php echo hsc($this->docType);?>" data-doc-id="<?php echo (int) $this->docId;?>" data-buyer-type="<?php echo hsc($buyer->type);?>" data-recorded="<?php echo $buyer->recorded ? '1' : '0';?>">

	<dl class="row mb-1 cb-buyer-type-panel-rows">
		<dt class="col-sm-4 fw-normal text-body-secondary"><?php echo hsc(($this->docType === 'quote') ? KText::_('BUYER_TYPE_ADMIN_REQUESTED_AS', 'Requested as') : KText::_('BUYER_TYPE_ADMIN_BOUGHT_AS', 'Bought as'));?></dt>
		<dd class="col-sm-8 cb-buyer-type-panel-value">
			<?php if ($buyer->recorded) { ?>
				<strong class="cb-buyer-type-panel-type"><?php echo hsc($this->typeLabel);?></strong>
				<?php if ($this->sourceLine !== '') { ?>
					<span class="text-body-secondary cb-buyer-type-panel-source">· <?php echo hsc($this->sourceLine);?></span>
				<?php } ?>
			<?php } else { ?>
				<span class="badge text-bg-secondary cb-buyer-type-not-recorded"><?php echo hsc(KText::_('BUYER_TYPE_ADMIN_NOT_RECORDED', 'Not recorded'));?></span>
				<span class="text-body-secondary"><?php echo hsc($buyer->guessLabel);?></span>
				<strong class="cb-buyer-type-panel-type"><?php echo hsc($this->typeLabel);?></strong>
			<?php } ?>
		</dd>
		<?php if (!$buyer->recorded && $buyer->reason !== '') { ?>
			<dt class="col-sm-4 fw-normal text-body-secondary"><?php echo hsc(KText::_('BUYER_TYPE_ADMIN_WHY', 'Why'));?></dt>
			<dd class="col-sm-8 cb-buyer-type-panel-why"><?php echo hsc($buyer->reason);?></dd>
		<?php } ?>
		<?php foreach ($this->rows as $label => $value) { ?>
			<dt class="col-sm-4 fw-normal text-body-secondary"><?php echo hsc($label);?></dt>
			<dd class="col-sm-8"><?php echo hsc($value);?></dd>
		<?php } ?>
	</dl>

	<?php if ($this->mayCorrect) { ?>
		<button type="button" class="btn btn-sm btn-outline-secondary cb-buyer-type-correct-toggle" data-cb-buyer-correct-toggle aria-expanded="false" aria-controls="<?php echo hsc($formId);?>">
			<?php echo hsc(KText::_('BUYER_TYPE_ADMIN_CORRECT', 'Correct the buyer type'));?>
			<span class="fa fa-chevron-down ms-1 cb-buyer-type-chevron" aria-hidden="true"></span>
		</button>
		<?php $this->renderView('correct'); ?>
	<?php } ?>

	<span class="cb-buyer-type-correct-result ms-2" role="status" aria-live="polite"></span>
</div>

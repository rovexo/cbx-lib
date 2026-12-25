<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Ordermail
 *
 * The order confirmation's legal part (only there, $this->showLegal): the notice for products made to the customer's
 * specification ($this->madeToSpecTitles - a consumer's order only), the line that the texts are attached
 * ($this->legalHeading, $this->legalAttachedNote) with, for a consumer, where to withdraw online ($this->withdrawalNote,
 * $this->withdrawalUrl), and the files' names. The seller and the links to the texts' pages are in the mail's frame
 * (views/emailtemplate, every mail's footer); $this->sellerFacts and $this->legalUrls stay for a store's own template.
 * The texts themselves go as PDFs - the exact versions accepted (ConfigboxLegalPdf): the terms, and for a consumer
 * ($this->isConsumer) the withdrawal policy and the model withdrawal form, named in $this->legalFileNames. They are
 * the customer's durable copy.
 */
if (!$this->showLegal) {
	return;
}
$headingStyle = 'margin:20px 0 6px 0;font-size:15px;line-height:1.4;font-weight:bold;';
?>
<div class="cbx-order-mail-legal" style="margin:16px 0 0 0;padding:12px 0 0 0;border-top:1px solid <?php echo $this->rule;?>;font-size:13px;line-height:1.5;">

	<?php if ($this->madeToSpecTitles) { ?>
		<div class="cbx-order-mail-made-to-spec" style="margin:8px 0 12px 0;padding:10px 14px;border-left:4px solid <?php echo $this->accent;?>;">
			<p style="margin:0 0 2px 0;font-weight:bold;"><?php echo hsc(KText::_('MADE_TO_SPEC_BADGE', 'Made to your specification'));?></p>
			<p style="margin:0;"><?php echo hsc((count($this->madeToSpecTitles) === 1)
				? sprintf(KText::_('ORDER_MAIL_MADE_TO_SPEC_ONE', '%s is made to your selections. The right of withdrawal doesn\'t apply to it.'), $this->madeToSpecTitles[0])
				: sprintf(KText::_('ORDER_MAIL_MADE_TO_SPEC_MANY', 'These products are made to your selections: %s. The right of withdrawal doesn\'t apply to them.'), implode(', ', $this->madeToSpecTitles)));?></p>
		</div>
	<?php } ?>

	<div class="cbx-order-mail-legal-attached">
		<h2 style="<?php echo $headingStyle;?>"><?php echo hsc($this->legalHeading);?></h2>
		<p style="margin:0 0 4px 0;">
			<?php echo hsc($this->legalAttachedNote);?>
			<?php if ($this->withdrawalNote !== '') { ?>
				<span class="cbx-order-mail-withdraw-online"><?php echo ConfigboxLegalAcceptance::linkMarkedText(sprintf($this->withdrawalNote, (int) ConfigboxWithdrawal::getPeriodDays()), array('link' => '<a href="'.hsc($this->withdrawalUrl).'" style="color:'.$this->accent.';">'));?></span>
			<?php } ?>
		</p>
		<?php if ($this->legalFileNames) { ?>
			<p class="cbx-order-mail-legal-files" style="margin:6px 0;">
				<?php foreach ($this->legalFileNames as $key => $fileName) { ?>
					<span class="cbx-order-mail-legal-file" data-cbx-legal-file="<?php echo hsc($key);?>" style="display:inline-block;margin:0 6px 6px 0;padding:4px 8px;border:1px solid <?php echo $this->rule;?>;border-radius:4px;font-size:12px;">&#128206; <?php echo hsc($fileName);?></span>
				<?php } ?>
			</p>
		<?php } ?>
	</div>

</div>


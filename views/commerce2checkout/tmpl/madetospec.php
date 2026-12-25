<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * The notice for products made to the customer's specification ($this->madeToSpecTitles, ConfigboxWithdrawal): the right
 * of withdrawal does not apply to them (Art. 16(c) Directive 2011/83/EU). Its title, the sentence naming the products
 * ($this->getMadeToSpecText()) and the link to the withdrawal policy ($this->legalLinks['withdrawal'], in its dialog).
 * The order records that it was shown. Nothing when the cart has none; hidden for a business buyer ($this->isConsumer,
 * data-cb-consumer-only - the page's script follows the billing address).
 */
if (!$this->madeToSpecTitles) {
	return;
}
$policy = isset($this->legalLinks['withdrawal']) ? $this->legalLinks['withdrawal'] : null;
?>
<div class="cb-notice commerce2-made-to-spec" role="note" data-cb-consumer-only="1"<?php echo $this->isConsumer ? '' : ' hidden';?>>
	<span class="commerce2-made-to-spec-icon" aria-hidden="true"><?php echo ConfigboxStorefrontIconHelper::get('info');?></span>
	<div class="commerce2-made-to-spec-body">
		<strong class="commerce2-made-to-spec-title"><?php echo hsc(KText::_('MADE_TO_SPEC_BADGE', 'Made to your specification'));?></strong>
		<p class="commerce2-made-to-spec-text">
			<?php echo hsc($this->getMadeToSpecText());?>
			<?php if ($policy) { ?>
				<a class="cb-link cb-link-inline commerce2-legal-link commerce2-legal-link-withdrawal" href="<?php echo hsc($policy['url']);?>" target="_blank" rel="noopener"<?php echo ($policy['html'] !== '') ? ' data-cb-legal-dialog="withdrawal"' : '';?>><?php echo hsc($policy['title']);?></a>
			<?php } ?>
		</p>
	</div>
</div>

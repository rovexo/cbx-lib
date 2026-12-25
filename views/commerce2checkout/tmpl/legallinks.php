<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * Under the order summary: "Legal" and the links to the store's terms, privacy policy, withdrawal policy and - where
 * the store wrote one - its imprint ($this->legalLinks). Each opens its text in a dialog (part 'legaldialogs', configbox/legalpages::initDialogLinks) or,
 * without one, its page in a new tab. The withdrawal policy is for consumers only (data-cb-consumer-only).
 */
if (!$this->legalLinks) {
	return;
}
?>
<nav class="commerce2-summary-legal" aria-labelledby="commerce2-summary-legal-title">
	<p class="cb-eyebrow commerce2-summary-legal-title" id="commerce2-summary-legal-title"><?php echo hsc(KText::_('LEGAL_LINKS_TITLE', 'Legal'));?></p>
	<ul class="commerce2-summary-legal-list">
		<?php foreach ($this->legalLinks as $key => $item) { ?>
			<li<?php echo $item['consumerOnly'] ? ' data-cb-consumer-only="1"'.($this->isConsumer ? '' : ' hidden') : '';?>>
				<a class="cb-link commerce2-legal-link commerce2-legal-link-<?php echo hsc($key);?>" href="<?php echo hsc($item['url']);?>" target="_blank" rel="noopener"<?php echo ($item['html'] !== '') ? ' data-cb-legal-dialog="'.hsc($key).'"' : '';?>><?php echo hsc($item['title']);?></a>
			</li>
		<?php } ?>
	</ul>
</nav>

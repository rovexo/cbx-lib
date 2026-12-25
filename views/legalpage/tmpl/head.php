<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The head of the store's legal pages (views terms, privacypolicy, refundpolicy, withdrawalform, deliveryinfo render it
 * with renderPartOf('legalpage', 'head'); override it in the customization folder as templates/legalpage/head.php):
 * "Legal", the heading ($this->heading), "Last updated …" ($this->updatedDate, '' while the text has no version) and
 * Print ([data-cb-print], configbox/legalpages). Opened with ?print=1 ($this->autoPrint, the checkout dialog's "Print or
 * save as PDF") the page prints itself.
 *
 * @var $this ConfigboxViewPrivacypolicy|ConfigboxViewRefundpolicy|ConfigboxViewTerms|ConfigboxViewDeliveryinfo|ConfigboxViewWithdrawalform
 */
?>
<header class="cb-legal-page-head"<?php echo !empty($this->autoPrint) ? ' data-cb-autoprint="1"' : '';?>>
	<p class="cb-eyebrow cb-legal-page-kicker"><?php echo hsc(KText::_('LEGAL_LINKS_TITLE', 'Legal'));?></p>
	<h1 class="page-heading cb-legal-page-title"><?php echo hsc($this->heading);?></h1>
	<p class="cb-hint cb-legal-page-meta">
		<?php if (!empty($this->updatedDate)) { ?>
			<span class="cb-legal-page-updated"><?php echo hsc(sprintf(KText::_('LEGAL_LAST_UPDATED', 'Last updated %s'), $this->updatedDate));?></span>
			<span class="cb-legal-page-sep" aria-hidden="true">·</span>
		<?php } ?>
		<button type="button" class="cb-link cb-link-inline cb-legal-print" data-cb-print="1"><?php echo hsc(KText::_('LEGAL_PRINT', 'Print'));?></button>
	</p>
</header>

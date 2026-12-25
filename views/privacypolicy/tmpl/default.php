<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The store's privacy policy: the head (part legalpage/head - "Legal", the heading, "Last updated …", Print), "On this
 * page" with the text's headings where it has more than one ($this->toc), the text ($this->privacyPolicy) and the way to
 * "Your data" ($this->urlYourData).
 *
 * @var $this ConfigboxViewPrivacypolicy
 */
?>
<div <?php echo $this->getViewAttributes();?>>
	<article class="cb-legal-page cb-legal-page-privacypolicy">
		<?php $this->renderPartOf('legalpage', 'head'); ?>
		<?php if (count($this->toc) > 1) { ?>
			<nav class="cb-legal-toc" aria-labelledby="cb-legal-toc-title">
				<p class="cb-eyebrow cb-legal-toc-title" id="cb-legal-toc-title"><?php echo hsc(KText::_('LEGAL_ON_THIS_PAGE', 'On this page'));?></p>
				<ol class="cb-legal-toc-list">
					<?php foreach ($this->toc as $entry) { ?>
						<li><a class="cb-link cb-link-inline" href="#<?php echo hsc($entry['id']);?>"><?php echo hsc($entry['title']);?></a></li>
					<?php } ?>
				</ol>
			</nav>
		<?php } ?>
		<div class="cb-legal-text cb-legal-text-privacypolicy">
			<?php echo $this->privacyPolicy;?>
		</div>
		<?php if ($this->urlYourData !== '') { ?>
			<p class="cb-notice cb-legal-your-data">
				<span><?php echo hsc(KText::_('LEGAL_HAVE_ACCOUNT', 'Have an account?'));?> <a class="cb-link cb-link-inline" href="<?php echo hsc($this->urlYourData);?>"><?php echo hsc(KText::_('LEGAL_DOWNLOAD_YOUR_DATA', 'Download your data from your customer area.'));?></a></span>
			</p>
		<?php } ?>
	</article>
</div>

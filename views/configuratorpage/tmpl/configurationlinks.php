<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Share this configuration": the buttons "Copy link" and "Create short link". Both put a link that opens this
 * configuration into the clipboard and then say so themselves (is-copied). configbox/configurationlinks does the work,
 * found by the two trigger classes and the data-cb-link-* attributes. Placed with $this->getConfigurationLinksHtml().
 *
 * @var $this ConfigboxViewConfiguratorpage
 */
?>
<section class="cb-configuration-links" data-cb-configuration-links
	data-text-copied="<?php echo hsc(KText::_('CONFIGURATION_LINK_COPIED', 'Link copied'));?>"
	data-text-not-copied="<?php echo hsc(KText::_('CONFIGURATION_LINK_NOT_COPIED', 'The link could not be copied. Please try again.'));?>"
	data-text-outdated="<?php echo hsc(KText::_('CONFIGURATION_LINK_SHORT_OUTDATED', 'Your short link opens the earlier selections. Create a new one for these.'));?>"
	data-text-failed="<?php echo hsc(KText::_('CONFIGURATION_LINK_FAILED', 'The link could not be made. Please try again.'));?>">
	<h3 class="cb-title cb-configuration-links-title"><?php echo hsc(KText::_('CONFIGURATION_LINK_SHARE_TITLE', 'Share this configuration'));?></h3>
	<p class="cb-hint"><?php echo hsc(KText::_('CONFIGURATION_LINK_SHARE_HINT', 'Anyone who has the link sees your selections.'));?></p>
	<div class="cb-configuration-links-buttons">
		<?php if ($this->showCopyLink) { ?>
			<button type="button" class="cb-btn cb-btn-outline cb-btn-sm cb-configuration-links-button trigger-copy-configuration-link">
				<span class="cb-btn-label-idle"><?php echo ConfigboxStorefrontIconHelper::get('link');?><?php echo hsc(KText::_('CONFIGURATION_LINK_COPY', 'Copy link'));?></span>
				<span class="cb-btn-label-copied"><?php echo ConfigboxStorefrontIconHelper::get('check');?><?php echo hsc(KText::_('CONFIGURATION_LINK_COPIED', 'Link copied'));?></span>
			</button>
		<?php } ?>
		<?php if ($this->showShortLink) { ?>
			<button type="button" class="cb-btn cb-btn-outline cb-btn-sm cb-configuration-links-button trigger-short-configuration-link">
				<span class="cb-btn-label-idle"><?php echo ConfigboxStorefrontIconHelper::get('clock');?><?php echo hsc(KText::_('CONFIGURATION_LINK_SHORT', 'Create short link'));?></span>
				<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('CONFIGURATION_LINK_CREATING', 'Creating link…'));?>"></span>
				<span class="cb-btn-label-copied"><?php echo ConfigboxStorefrontIconHelper::get('check');?><?php echo hsc(KText::_('CONFIGURATION_LINK_COPIED', 'Link copied'));?></span>
			</button>
		<?php } ?>
	</div>
	<p class="cb-hint cb-configuration-links-status" data-cb-link-status role="status"></p>
	<span class="cb-configuration-links-announcement" data-cb-link-announcement role="status"></span>
</section>

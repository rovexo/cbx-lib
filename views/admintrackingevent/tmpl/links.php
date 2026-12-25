<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The two ways to a product or a product list: its form here and its page in the store, each in a new tab.
 *
 * @var $this ConfigboxViewAdmintrackingevent
 */
if ($this->links['urlEdit'] === '' && $this->links['urlStore'] === '') {
	return;
}
?>
<span class="cb-tracking-links">
	<?php if ($this->links['urlEdit'] !== '') { ?><a href="<?php echo hsc($this->links['urlEdit']);?>" target="_blank" rel="noopener"><?php echo hsc(KText::_('TRACKING_OPEN_SETTINGS', 'Open its settings'));?></a><?php } ?>
	<?php if ($this->links['urlStore'] !== '') { ?><a href="<?php echo hsc($this->links['urlStore']);?>" target="_blank" rel="noopener"><?php echo hsc(KText::_('TRACKING_OPEN_IN_STORE', 'View in the store'));?></a><?php } ?>
</span>

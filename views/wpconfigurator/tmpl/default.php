<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewWpconfigurator */
?>
<div <?php echo $this->getViewAttributes();?> data-page-id="<?php echo intval($this->pageId);?>">
	<?php
	// The configurator comes by XHR after the page (configbox/wp loadConfigurator(), which replaces this).
	// Meanwhile the visitor sees that something is on its way, and the footer does not jump up and down.
	?>
	<div class="cb-configurator-loading" role="status">
		<span class="spinner-border text-secondary" aria-hidden="true"></span>
		<span class="cb-configurator-loading-text"><?php echo hsc(KText::_('CONFIGURATOR_LOADING', 'Loading the configurator …'));?></span>
	</div>
</div>

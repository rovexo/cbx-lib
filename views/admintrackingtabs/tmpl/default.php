<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewAdmintrackingtabs
 */
?>
<nav class="cb-tracking-tabs" aria-label="<?php echo hsc(KText::_('TRACKING_SETTINGS_GROUP', 'Conversion tracking'));?>">
	<ul class="nav nav-tabs">
		<?php foreach ($this->tabs as $tab) { ?>
			<li class="nav-item"><a class="nav-link<?php echo $tab['current'] ? ' active' : '';?>"<?php echo $tab['current'] ? ' aria-current="page"' : '';?> href="<?php echo hsc($tab['url']);?>"><?php echo hsc($tab['title']);?></a></li>
		<?php } ?>
	</ul>
</nav>

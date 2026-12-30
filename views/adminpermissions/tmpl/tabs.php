<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this \Rovexo\CbxCore\Access\Views\Admin\PermissionsView
 */
?>
<nav class="cb-permissions-tabs" aria-label="<?php echo hsc(KText::_('PERMISSIONS_TITLE', 'Permissions'));?>">
	<ul class="nav nav-tabs">
		<?php foreach ($this->getTabs() as $url => $tab) { ?>
			<li class="nav-item"><a class="nav-link<?php echo $tab['isCurrent'] ? ' active' : '';?>"<?php echo $tab['isCurrent'] ? ' aria-current="page"' : '';?> href="<?php echo hsc($url);?>"><?php echo hsc($tab['title']);?></a></li>
		<?php } ?>
	</ul>
</nav>

<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdminmainmenu */

// The items come from the services in src/Store/BackOffice/Menu - add or change them there, or
// in a site's onConfigboxGetAdminMenu observer, never here: a host's own menu (Joomla's sidebar,
// WordPress, Magento) is built from the same data and would not see an item that exists only here.
$renderItem = function($item) use (&$renderItem) {
	?>
	<li class="cb-menu-item item-<?php echo hsc($item['cssName']);?><?php echo $item['cssClasses'] ? ' '.hsc($item['cssClasses']) : '';?>">
		<?php if ($item['type'] == 'producttree') { ?>
			<div class="trigger-toggle-sub-items closed"><button type="button" class="cb-heading-toggle cb-menu-toggle" aria-expanded="false" aria-controls="cb-menu-sub-<?php echo hsc($item['cssName']);?>"><?php echo hsc($item['title']);?></button></div>
			<div class="cb-menu-subitems closed" id="cb-menu-sub-<?php echo hsc($item['cssName']);?>">
				<div class="cb-tree-wrapper"><?php KenedoView::getView('ConfigboxViewAdminproducttree')->display();?></div>
			</div>
		<?php } elseif ($item['type'] == 'group') { ?>
			<?php // The group's title is a button (keyboard, aria-expanded - admin.js keeps it in step); the
			      // row around it stays the click area and carries the hosts' chevron. ?>
			<div class="trigger-toggle-sub-items <?php echo $item['open'] ? 'opened' : 'closed';?>"<?php echo $item['hint'] ? ' title="'.hsc($item['hint']).'"' : '';?>><button type="button" class="cb-heading-toggle cb-menu-toggle" aria-expanded="<?php echo $item['open'] ? 'true' : 'false';?>" aria-controls="cb-menu-sub-<?php echo hsc($item['cssName']);?>"><?php echo hsc($item['title']);?></button></div>
			<div class="cb-menu-subitems <?php echo $item['open'] ? 'opened' : 'closed';?>" id="cb-menu-sub-<?php echo hsc($item['cssName']);?>">
				<ul class="cb-menu-list">
					<?php foreach ($item['children'] as $child) { $renderItem($child); } ?>
				</ul>
			</div>
		<?php } else { ?>
			<a class="cb-menu-link<?php echo $item['ajax'] ? ' ajax-target-link' : '';?>" href="<?php echo hsc($item['url']);?>"<?php echo $item['hint'] ? ' title="'.hsc($item['hint']).'"' : '';?>><?php
				if ($item['muted']) { ?><span class="opacity-50"><?php echo hsc($item['title']);?></span><?php } else { echo hsc($item['title']); }
				if ($item['note']) { ?> <span class="small opacity-50 ms-1"><?php echo hsc($item['note']);?></span><?php }
				if ($item['badge'] !== '') { ?> <span class="badge text-bg-<?php echo hsc($item['badgeStyle']);?> cb-menu-badge"><?php echo hsc($item['badge']);?></span><?php }
			?></a>
		<?php } ?>
	</li>
	<?php
};
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php foreach ($this->menuSections as $section) { ?>
		<ul class="cb-menu-list<?php echo $section['listClass'] ? ' '.hsc($section['listClass']) : '';?>">
			<?php foreach ($section['items'] as $item) { $renderItem($item); } ?>
		</ul>
	<?php } ?>

	<?php // Deprecated: a site's templates/adminmainmenu/extra_menu_items.php (the core file is empty).
	      // Use onConfigboxGetAdminMenu - see docs/customization/com_configbox_admin_menu.md. ?>
	<?php $this->renderView('extra_menu_items');?>

</div>

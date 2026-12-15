<?php
defined('CB_VALID_ENTRY') or die('Restricted access');
/** @var $this ConfigboxViewBlockNavigation */
?>

<?php if (count($this->pages) > 1) { ?>

	<div class="<?php echo hsc($this->wrapperClasses);?>">


		<ul class="nav nav-tabs" role="tablist">
			<?php foreach ($this->pages as $page) { ?>
				<li role="presentation" class="<?php echo hsc($this->listItemCssClasses[$page->id]);?>">
					<a role="tab"
					   aria-selected="<?php echo ($page->id == $this->pageId) ? 'true' : 'false';?>"
					   data-page-id="<?php echo intval($page->id);?>"
					   class="<?php echo hsc($this->tabLinkClasses[$page->id]);?>"
					   href="<?php echo $page->url;?>">
						<span><?php echo hsc($page->title);?></span>
					</a>
				</li>
			<?php } ?>
		</ul>
	</div>

<?php } ?>
<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The row of tabs above the cards: "All" and the categories, each a link to its own page. Shown by
 * default.php while there are any ($this->categories).
 *
 * data-cb-plist-in-place: configbox/productlist opens this one without loading the page.
 *
 * @var $this ConfigboxViewProductlist
 */
?>
<nav class="cb-plist-filter" aria-label="<?php echo hsc(KText::_('PRODUCTLIST_FILTER_LABEL', 'Filter products'));?>" data-cb-plist-region="filter">
	<ul class="cb-chips">
		<li><a class="cb-chip" href="<?php echo hsc($this->urlAllCategories);?>"<?php echo ($this->categoryId == 0) ? ' aria-current="true"' : '';?><?php echo $this->allCategoriesInPlace ? ' data-cb-plist-in-place' : '';?>><?php echo hsc(KText::_('PRODUCTLIST_FILTER_ALL', 'All'));?></a></li>
		<?php foreach ($this->categories as $category) { ?>
			<li><a class="cb-chip" data-cb-list-id="<?php echo intval($category['id']);?>" href="<?php echo hsc($category['url']);?>"<?php echo ($category['current']) ? ' aria-current="true"' : '';?><?php echo $category['inPlace'] ? ' data-cb-plist-in-place' : '';?>><?php echo hsc($category['title']);?></a></li>
		<?php } ?>
	</ul>
</nav>

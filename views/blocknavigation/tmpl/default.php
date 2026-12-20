<?php
defined('CB_VALID_ENTRY') or die('Restricted access');
/**
 * The product's pages as numbered steps, the current one marked (aria-current). A step is a link
 * to its page; configurator.js (onPageNavClick) switches pages in place.
 *
 * @var $this ConfigboxViewBlocknavigation
 */
?>
<?php if (count($this->pages) > 1) { ?>
	<nav class="cb-content configbox-block block-navigation" aria-label="<?php echo hsc(KText::_('CONFIGURATOR_STEPS_LABEL', 'Steps of the configuration'));?>">
		<ol class="cb-steps">
			<?php foreach (array_values($this->pages) as $index => $page) { ?>
				<li>
					<a class="cb-step trigger-switch-page"<?php echo ($page->id == $this->pageId) ? ' aria-current="step"' : '';?>
					   data-page-id="<?php echo intval($page->id);?>"
					   href="<?php echo $page->url;?>">
						<span class="cb-step-number"><?php echo $index + 1;?></span>
						<span class="cb-step-title"><?php echo hsc($page->title);?></span>
					</a>
				</li>
			<?php } ?>
		</ol>
	</nav>
<?php } ?>

<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Content of the per-screen help drawer. Included by ConfigboxHelpHelper::renderScreenPanel()
 * (not rendered through KenedoView - it is a fragment inside the admin shell's drawer, both on
 * full page loads and as the response of the adminhelp controller's panel task).
 *
 * @var array|null $panelNote Screen note (title, article, html) from docs/admin-guide/_screens/, NULL if none
 * @var array|null $panelArticle Rendered guide article going deeper (title, path, html), NULL if none
 * @var string $panelSystemLabel The article's guide system, for the eyebrow
 * @var string $panelScreenName The screen's controller or view name
 */
?>
<div class="cb-help-panel-content" data-help-screen="<?php echo hsc($panelScreenName);?>">

	<?php if ($panelNote || $panelArticle) { ?>

		<div class="cb-help-panel-head">
			<div class="cb-help-panel-eyebrow">
				<?php echo ($panelSystemLabel) ? hsc($panelSystemLabel) : KText::_('This screen');?>
			</div>
			<?php if ($panelNote) { ?>
				<h2 class="cb-help-panel-title"><?php echo hsc($panelNote['title']);?></h2>
			<?php } ?>
		</div>

		<?php if ($panelNote) { ?>
			<div class="cb-help-panel-note cb-help-article">
				<?php echo $panelNote['html'];?>
			</div>
		<?php } ?>

		<?php if ($panelArticle) { ?>

			<?php if ($panelNote) { ?>
				<div class="cb-help-panel-divider"><span><?php echo KText::_('From the Admin Guide');?></span></div>
			<?php } ?>

			<div class="cb-help-panel-article cb-help-article">
				<?php echo $panelArticle['html'];?>
			</div>

		<?php } ?>

		<div class="cb-help-panel-footer">
			<?php if ($panelArticle) { ?>
				<a class="cb-help-panel-cta ajax-target-link" href="<?php echo ConfigboxHelpHelper::getHelpUrl($panelArticle['path']);?>">
					<?php echo KText::_('Open in the guide');?>
				</a>
			<?php } ?>
			<a class="cb-help-panel-link ajax-target-link" href="<?php echo ConfigboxHelpHelper::getHelpUrl();?>"><?php echo KText::_('Browse the guide');?></a>
		</div>

	<?php } else { ?>

		<div class="cb-help-panel-head">
			<div class="cb-help-panel-eyebrow"><?php echo KText::_('This screen');?></div>
		</div>

		<p class="cb-help-panel-unmapped"><?php echo KText::_('No help is written for this screen yet. The Admin Guide covers these areas:');?></p>

		<ul class="cb-help-panel-systems">
			<?php foreach (ConfigboxHelpHelper::getGuideIndex()['systems'] as $panelSystem) { ?>
				<?php if (!$panelSystem['readme']) continue; ?>
				<li>
					<a class="cb-help-panel-system ajax-target-link" href="<?php echo ConfigboxHelpHelper::getHelpUrl($panelSystem['readme']['path']);?>">
						<span class="cb-help-panel-system-title"><?php echo hsc($panelSystem['label']);?></span>
						<span class="cb-help-panel-system-desc"><?php echo hsc($panelSystem['readme']['description']);?></span>
					</a>
				</li>
			<?php } ?>
		</ul>

		<div class="cb-help-panel-footer">
			<a class="cb-help-panel-cta ajax-target-link" href="<?php echo ConfigboxHelpHelper::getHelpUrl();?>"><?php echo KText::_('Browse the guide');?></a>
		</div>

	<?php } ?>

</div>

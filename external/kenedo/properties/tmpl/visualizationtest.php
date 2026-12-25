<?php
defined('CB_VALID_ENTRY') or die();
/**
 * configbox/adminVisualization fills the result: the image or 3D model, or why there is none, and what was sent.
 *
 * @var $this KenedoPropertyVisualizationtest
 */
$productId = $this->getProductId();
$problem = ConfigboxVisualization::getLastProblem($this->isForStore() ? null : ($productId ? $this->data : null));
$productTitle = $productId ? (string) (ConfigboxCacheHelper::getProduct($productId)->title ?? '') : '';
$contractUrl = ConfigboxDocsLibrary::getWebsiteUrl('technical/com_configbox_visualization_endpoint.md');
$rendererUrl = ConfigboxDocsLibrary::getWebsiteUrl('customization/com_configbox_visualization_renderers.md');
?>
<div class="cb-vis-test" data-cb-vis-test
	data-product-id="<?php echo (int) $productId;?>"
	data-controller="<?php echo $this->isForStore() ? 'adminconfig' : 'adminproducts';?>"
	data-text-failed="<?php echo hsc(KText::_('VISUALIZATION_TEST_REQUEST_FAILED', 'That did not work. Check your connection and try it again.'));?>"
	data-text-none="<?php echo hsc(KText::_('VISUALIZATION_TEST_NONE', 'It works, but there is no image of this configuration. Customers see the product image.'));?>"
	data-text-done="<?php echo hsc(KText::_('VISUALIZATION_TEST_DONE', 'Made in %s seconds.'));?>"
	data-text-alt="<?php echo hsc($productTitle);?>">

	<div class="cb-vis-test-links">
		<?php echo ConfigboxHelpHelper::getArticleLinkHtml('products/show-generated-images.md', KText::_('VISUALIZATION_GUIDE', 'How to set it up'));?>
		<?php if ($contractUrl) { ?>
			<a href="<?php echo hsc($contractUrl);?>" target="_blank" rel="noopener"><i class="fa fa-code" aria-hidden="true"></i> <?php echo hsc(KText::_('VISUALIZATION_DOCS_ENDPOINT', 'For developers: what the program gets and sends back'));?></a>
		<?php } ?>
		<?php if ($rendererUrl) { ?>
			<a href="<?php echo hsc($rendererUrl);?>" target="_blank" rel="noopener"><i class="fa fa-code" aria-hidden="true"></i> <?php echo hsc(KText::_('VISUALIZATION_DOCS_RENDERER', 'For developers: make the images inside CBX'));?></a>
		<?php } ?>
		<?php if (!$this->isForStore()) { ?>
			<a href="<?php echo hsc(ConfigboxCommerce2SettingsFields::getSettingsLink('visualization_start'));?>"><i class="fa fa-cog" aria-hidden="true"></i> <?php echo hsc(KText::_('VISUALIZATION_TO_SETTINGS', 'Settings for all products'));?></a>
		<?php } ?>
	</div>

	<?php foreach (ConfigboxVisualizationRendererRegistry::getSkippedFiles() as $file => $reason) { ?>
		<div class="alert alert-warning cb-vis-skipped"><?php echo hsc(sprintf(KText::_('VISUALIZATION_FILE_SKIPPED', 'The file %1$s is not offered as a choice: %2$s'), $file, $reason));?></div>
	<?php } ?>
	<?php if ($problem) { ?>
		<div class="alert alert-warning cb-vis-last-problem"><?php echo hsc(sprintf(KText::_('VISUALIZATION_LAST_PROBLEM', 'The last image could not be made (%1$s): %2$s'), ConfigboxScheduledJobsHelper::formatTime((int) $problem['at']), $problem['message']));?></div>
	<?php } ?>

	<?php if (!$productId) { ?>
		<div class="form-text"><?php echo hsc($this->isForStore() ? KText::_('VISUALIZATION_TEST_NO_PRODUCT', 'Publish a product to try it.') : KText::_('VISUALIZATION_TEST_SAVE_FIRST', 'Save the product and add its questions to try it.'));?></div>
	<?php } else { ?>
		<div class="cb-vis-test-line">
			<button type="button" class="btn btn-outline-secondary cb-vis-test-run">
				<span class="cb-idle"><?php echo hsc(KText::_('VISUALIZATION_TEST_RUN', 'Make an image'));?></span>
				<span class="cb-busy-label"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo hsc(KText::_('VISUALIZATION_TEST_RUNNING', 'Making an image…'));?></span>
			</button>
			<?php if ($this->isForStore()) { ?>
				<button type="button" class="btn btn-outline-secondary cb-vis-discard" data-text-done="<?php echo hsc(KText::_('VISUALIZATION_DISCARD_DONE', 'Done. Each image is made again when somebody needs it.'));?>">
					<span class="cb-idle"><?php echo hsc(KText::_('VISUALIZATION_DISCARD', 'Discard all kept images'));?></span>
					<span class="cb-busy-label"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo hsc(KText::_('VISUALIZATION_DISCARDING', 'Discarding…'));?></span>
				</button>
			<?php } ?>
		</div>
		<div class="form-text">
			<?php echo hsc($this->isForStore()
				? sprintf(KText::_('VISUALIZATION_TEST_HELP_STORE', 'Uses the settings above as they are now, saved or not, and the default answers of the product %1$s. CBX keeps each image for %2$s days: discard them when your program draws differently from now on. Images on orders stay.'), $productTitle, ConfigboxVisualization::KEEP_DAYS)
				: KText::_('VISUALIZATION_TEST_HELP', 'Uses the settings above as they are now, saved or not, and the default answers of this product.'));?>
		</div>
		<div class="cb-vis-test-result" role="status" aria-live="polite"></div>
		<div class="cb-vis-test-picture" hidden></div>
		<details class="cb-fold cb-vis-test-request" hidden>
			<summary class="cb-fold-summary" aria-expanded="false"><span class="cb-fold-chevron" aria-hidden="true"></span><?php echo hsc(KText::_('VISUALIZATION_TEST_REQUEST', 'What was sent'));?></summary>
			<pre><code class="cb-vis-test-json"></code></pre>
		</details>
	<?php } ?>
</div>

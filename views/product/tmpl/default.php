<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The product page: the slideshow on the left; title, description, price, the two buttons and the
 * facts on the right (in view while the slideshow scrolls past, on a wide screen); the long
 * description, the detail panes and the reviews below. "Buy" puts something in the cart, so it is a POST form with
 * the form token (.cb-buy-form; configbox/cart sends it without leaving the page first).
 *
 * @var $this ConfigboxViewProduct
 */
$priceHtml = ConfigboxStorefrontCatalogHelper::getPriceHtml($this->price, $this->priceNote);
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php if (ConfigboxPermissionHelper::canQuickEdit()) echo ConfigboxQuickeditHelper::renderProductPageButtons($this->product);?>

	<?php if ($this->showBreadcrumb) { ?>
		<nav class="cb-breadcrumb" aria-label="<?php echo hsc(KText::_('PRODUCT_PAGE_BREADCRUMB', 'Breadcrumb'));?>">
			<ol>
				<li><a href="<?php echo hsc($this->urlList);?>"><?php echo hsc($this->listTitle);?></a></li>
				<li><span aria-current="page"><?php echo hsc($this->product->title);?></span></li>
			</ol>
		</nav>
	<?php } ?>

	<div class="cb-product-hero">

		<?php if ($this->productMedia) { ?>
			<div class="cb-product-media"><?php echo $this->productMedia;?></div>
		<?php } ?>

		<div class="cb-product-info">

			<h1 class="cb-product-title page-title"><?php echo hsc($this->product->title);?></h1>

			<?php echo $this->ratingLine;?>

			<?php if ($this->product->description) { ?>
				<div class="cb-product-lead"><?php echo $this->product->description;?></div>
			<?php } ?>

			<?php if ($priceHtml !== '') { ?>
				<p class="cb-price cb-price-xl cb-product-price"><?php echo $priceHtml;?></p>
			<?php } elseif ($this->showPricesOnRequest) { ?>
				<p class="cb-notice cb-prices-on-request"><?php echo hsc(KText::_('PRICES_ON_REQUEST_NOTE', 'Prices on request – you receive them with your quote.'));?></p>
			<?php } ?>

			<?php if ($this->product->isConfigurable || $this->urlBuy) { ?>
				<div class="cb-product-actions">
					<?php if ($this->product->isConfigurable) { ?>
						<a class="cb-btn cb-btn-primary cb-btn-lg link-configure" href="<?php echo hsc($this->urlConfiguratorPage);?>"><?php echo sprintf(hsc(KText::_('Configure %s')), hsc($this->product->title));?><?php echo ConfigboxStorefrontIconHelper::get('arrow-right');?></a>
						<?php if ($this->urlBuy) { ?>
							<form class="cb-buy-form" method="post" action="<?php echo hsc($this->urlBuy);?>">
								<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
								<button type="submit" class="cb-btn cb-btn-outline cb-btn-lg link-buy trigger-ga-track-add-to-cart"><?php echo hsc($this->buyLeadsToQuote ? KText::_('PRODUCT_PAGE_QUOTE_AS_SHOWN', 'Ask for a quote as shown') : KText::_('PRODUCT_PAGE_BUY_AS_SHOWN', 'Buy as shown'));?></button>
							</form>
						<?php } ?>
					<?php } else { ?>
						<form class="cb-buy-form" method="post" action="<?php echo hsc($this->urlBuy);?>">
							<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
							<button type="submit" class="cb-btn cb-btn-primary cb-btn-lg link-buy trigger-ga-track-add-to-cart"><?php echo hsc($this->buyLeadsToQuote ? KText::_('PRODUCT_PAGE_QUOTE', 'Ask for a quote') : KText::_('PRODUCT_PAGE_BUY', 'Buy'));?></button>
						</form>
					<?php } ?>
				</div>
			<?php } ?>

			<?php if ($this->facts) { ?>
				<dl class="cb-product-facts">
					<?php foreach ($this->facts as $fact) { ?>
						<div class="cb-product-fact">
							<dt><?php echo hsc($fact['label']);?></dt>
							<dd><?php echo hsc($fact['value']);?></dd>
						</div>
					<?php } ?>
				</dl>
			<?php } ?>

		</div>

	</div>

	<?php if ($this->product->longdescription) { ?>
		<div class="cb-product-description"><?php echo $this->product->longdescription;?></div>
	<?php } ?>

	<?php if ($this->showProductDetailPanes) { ?>
		<div class="cb-product-panes"><?php echo $this->productDetailPanes; ?></div>
	<?php } ?>

	<?php echo $this->reviews;?>

	<?php if ($this->structuredData) { ?>
		<script type="application/ld+json"><?php echo $this->structuredData;?></script>
	<?php } ?>

	<?php if ($this->useGaEnhancedTracking) $this->renderView('metadata'); ?>

</div>

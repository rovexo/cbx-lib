<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The product list page. The tabs (filter.php) and "Show more" are links and the sort is a GET form, so the
 * page works without JavaScript; configbox/productlist fetches the same URLs and swaps the
 * [data-cb-plist-region] parts in place - the parts "edit" and "head" only for another list. "Buy" puts something in the cart, so it is a POST form with
 * the form token (.cb-buy-form; configbox/cart sends it without leaving the page first).
 *
 * @var $this ConfigboxViewProductlist
 */
$sortFieldId = 'cb-plist-sort-'.(int) $this->listId;
?>
<div <?php echo $this->getViewAttributes();?> data-cb-plist data-cb-plist-title="<?php echo hsc($this->documentTitle);?>" data-cb-plist-host-parts="<?php echo hsc(implode(', ', $this->getHostPartSelectors()));?>">

	<?php if ($this->canQuickEdit) { ?>
		<div data-cb-plist-region="edit"><?php echo ConfigboxQuickeditHelper::renderProductListButtons($this->productList);?></div>
	<?php } ?>

	<div class="cb-plist-head" data-cb-plist-region="head">

		<div class="cb-plist-intro">
			<h1 class="cb-plist-title page-title"><?php echo hsc($this->pageHeading);?></h1>
			<?php if ($this->productList->description) { ?>
				<div class="cb-plist-description"><?php echo $this->productList->description;?></div>
			<?php } ?>
		</div>

		<?php if (count($this->sortOptions) > 1 && count($this->products) > 1) { ?>
			<form class="cb-plist-sort" method="get" action="<?php echo hsc($this->sortFormAction);?>" data-cb-plist-region="sort">
				<?php foreach ($this->sortFormFields as $name => $value) { ?>
					<input type="hidden" name="<?php echo hsc($name);?>" value="<?php echo hsc($value);?>" />
				<?php } ?>
				<label class="cb-plist-sort-label" for="<?php echo $sortFieldId;?>"><?php echo hsc(KText::_('PRODUCTLIST_SORT_BY', 'Sort by'));?></label>
				<span class="cb-select">
					<select class="cb-field" id="<?php echo $sortFieldId;?>" name="<?php echo hsc(ConfigboxViewProductlist::PARAM_SORT);?>">
						<?php foreach ($this->sortOptions as $key => $label) { ?>
							<option value="<?php echo hsc($key);?>"<?php echo ($key === $this->sort) ? ' selected' : '';?>><?php echo hsc($label);?></option>
						<?php } ?>
					</select>
					<?php echo ConfigboxStorefrontIconHelper::get('chevron-down');?>
				</span>
				<noscript>
					<button type="submit" class="cb-btn cb-btn-outline"><?php echo hsc(KText::_('PRODUCTLIST_SORT_APPLY', 'Sort'));?></button>
				</noscript>
			</form>
		<?php } ?>

	</div>

	<?php if ($this->categories) $this->renderView('filter');?>

	<?php if ($this->showPricesOnRequest) { ?>
		<p class="cb-notice cb-prices-on-request"><?php echo hsc(KText::_('PRICES_ON_REQUEST_NOTE', 'Prices on request – you receive them with your quote.'));?></p>
	<?php } ?>

	<div class="cb-plist-results" data-cb-plist-region="results">

		<?php if ($this->featuredProduct) {
			$product = $this->featuredProduct;
			$price = ConfigboxStorefrontCatalogHelper::getPriceHtml($this->prices[$product->id]);
			$opens = $this->hasProductLink($product);
			?>
			<article class="cb-plist-featured" id="<?php echo $this->getCardId($product);?>" aria-labelledby="<?php echo $this->getCardId($product);?>-title">
				<?php if ($opens) { ?>
					<a class="cb-plist-featured-picture trigger-ga-track-product-click" data-id="<?php echo (int) $product->id;?>" href="<?php echo hsc($this->urlsProductLink[$product->id]);?>" tabindex="-1" aria-hidden="true">
				<?php } else { ?>
					<div class="cb-plist-featured-picture">
				<?php } ?>
					<?php if ($product->prod_image_href) { ?>
						<img src="<?php echo hsc($product->prod_image_href);?>" alt="" decoding="async" />
					<?php } ?>
				<?php echo $opens ? '</a>' : '</div>';?>
				<div class="cb-plist-featured-body">
					<p class="cb-eyebrow"><?php echo hsc(KText::_('PRODUCTLIST_FEATURED', 'Featured'));?></p>
					<h2 class="cb-plist-featured-title" id="<?php echo $this->getCardId($product);?>-title">
						<?php if ($opens) { ?>
							<a class="trigger-ga-track-product-click" data-id="<?php echo (int) $product->id;?>" href="<?php echo hsc($this->urlsProductLink[$product->id]);?>"><?php echo hsc($product->title);?></a>
						<?php } else { ?>
							<?php echo hsc($product->title);?>
						<?php } ?>
					</h2>
					<?php if ($this->teasers[$product->id] !== '') { ?>
						<p class="cb-plist-featured-teaser"><?php echo hsc($this->teasers[$product->id]);?></p>
					<?php } ?>
					<div class="cb-plist-featured-foot">
						<p class="cb-price cb-price-lg"><?php echo $price;?></p>
						<?php if ($product->isConfigurable) { ?>
							<a class="cb-btn cb-btn-primary link-configure trigger-ga-track-product-click" data-id="<?php echo (int) $product->id;?>" href="<?php echo hsc($this->urlsConfiguratorPage[$product->id]);?>" aria-label="<?php echo hsc(sprintf(KText::_('PRODUCTLIST_CONFIGURE_PRODUCT', 'Configure %s'), $product->title));?>"><?php echo hsc(KText::_('PRODUCTLIST_CONFIGURE', 'Configure'));?></a>
						<?php } elseif ($this->urlsBuy[$product->id] !== '') { ?>
							<form class="cb-buy-form" method="post" action="<?php echo hsc($this->urlsBuy[$product->id]);?>">
								<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
								<button type="submit" class="cb-btn cb-btn-primary link-buy trigger-ga-track-add-to-cart" data-id="<?php echo (int) $product->id;?>" aria-label="<?php echo hsc(sprintf(KText::_('PRODUCTLIST_BUY_PRODUCT', 'Buy %s'), $product->title));?>"><?php echo hsc(KText::_('PRODUCTLIST_BUY', 'Buy'));?></button>
							</form>
						<?php } ?>
					</div>
				</div>
			</article>
		<?php } ?>

		<?php if ($this->shownProducts) { ?>

			<ul class="cb-plist-grid">

				<?php foreach ($this->shownProducts as $product) {
					$cardId = $this->getCardId($product);
					$price = ConfigboxStorefrontCatalogHelper::getPriceHtml($this->prices[$product->id]);
					$opens = $this->hasProductLink($product);
					?>
					<li class="cb-plist-item" id="<?php echo $cardId;?>">
						<article class="cb-product-card" aria-labelledby="<?php echo $cardId;?>-title">

							<?php if ($this->canQuickEdit) echo ConfigboxQuickeditHelper::renderProductButtons($product);?>

							<?php if ($opens) { ?>
								<a class="cb-product-card-picture trigger-ga-track-product-click" data-id="<?php echo (int) $product->id;?>" href="<?php echo hsc($this->urlsProductLink[$product->id]);?>" tabindex="-1" aria-hidden="true">
							<?php } else { ?>
								<div class="cb-product-card-picture">
							<?php } ?>
								<?php if ($product->prod_image_href) { ?>
									<img src="<?php echo hsc($product->prod_image_href);?>" alt="" loading="lazy" decoding="async" />
								<?php } ?>
							<?php echo $opens ? '</a>' : '</div>';?>

							<div class="cb-product-card-body">

								<h2 class="cb-product-card-title" id="<?php echo $cardId;?>-title">
									<?php if ($opens) { ?>
										<a class="trigger-ga-track-product-click" data-id="<?php echo (int) $product->id;?>" href="<?php echo hsc($this->urlsProductLink[$product->id]);?>"><?php echo hsc($product->title);?></a>
									<?php } else { ?>
										<?php echo hsc($product->title);?>
									<?php } ?>
								</h2>

								<?php if ($product->showReviews && !empty($this->productRatingStarHtml[$product->id])) { ?>
									<div class="cb-product-card-rating product-rating-wrapper">
										<?php echo $this->productRatingStarHtml[$product->id];?>
										<?php echo $this->productRatingCountHtml[$product->id];?>
									</div>
								<?php } ?>

								<?php if ($this->teasers[$product->id] !== '') { ?>
									<p class="cb-product-card-teaser"><?php echo hsc($this->teasers[$product->id]);?></p>
								<?php } ?>

								<div class="cb-product-card-foot">

									<p class="cb-price"><?php echo $price;?></p>

									<div class="cb-product-card-actions">
										<?php if ($product->isConfigurable) { ?>
											<?php if ($this->urlsBuy[$product->id] !== '') { ?>
												<form class="cb-buy-form" method="post" action="<?php echo hsc($this->urlsBuy[$product->id]);?>">
													<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
													<button type="submit" class="cb-btn cb-btn-outline cb-product-card-buy link-buy trigger-ga-track-add-to-cart" data-id="<?php echo (int) $product->id;?>" aria-label="<?php echo hsc(sprintf(KText::_('PRODUCTLIST_BUY_AS_SHOWN_PRODUCT', 'Buy %s as shown'), $product->title));?>"><?php echo hsc(KText::_('PRODUCTLIST_BUY', 'Buy'));?></button>
												</form>
											<?php } ?>
											<a class="cb-product-card-cta link-configure trigger-ga-track-product-click" data-id="<?php echo (int) $product->id;?>" href="<?php echo hsc($this->urlsConfiguratorPage[$product->id]);?>" aria-label="<?php echo hsc(sprintf(KText::_('PRODUCTLIST_CONFIGURE_PRODUCT', 'Configure %s'), $product->title));?>"><?php echo hsc(KText::_('PRODUCTLIST_CONFIGURE', 'Configure'));?><?php echo ConfigboxStorefrontIconHelper::get('arrow-right');?></a>
										<?php } elseif ($this->urlsBuy[$product->id] !== '') { ?>
											<form class="cb-buy-form" method="post" action="<?php echo hsc($this->urlsBuy[$product->id]);?>">
												<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
												<button type="submit" class="cb-product-card-cta link-buy trigger-ga-track-add-to-cart" data-id="<?php echo (int) $product->id;?>" aria-label="<?php echo hsc(sprintf(KText::_('PRODUCTLIST_BUY_PRODUCT', 'Buy %s'), $product->title));?>"><?php echo hsc(KText::_('PRODUCTLIST_BUY', 'Buy'));?><?php echo ConfigboxStorefrontIconHelper::get('arrow-right');?></button>
											</form>
										<?php } elseif ($this->urlsProductPage[$product->id] !== '') { ?>
											<a class="cb-product-card-cta trigger-ga-track-product-click" data-id="<?php echo (int) $product->id;?>" href="<?php echo hsc($this->urlsProductPage[$product->id]);?>" aria-label="<?php echo hsc(sprintf(KText::_('PRODUCTLIST_VIEW_PRODUCT', 'View %s'), $product->title));?>"><?php echo hsc(KText::_('PRODUCTLIST_VIEW', 'View'));?><?php echo ConfigboxStorefrontIconHelper::get('arrow-right');?></a>
										<?php } ?>
									</div>

								</div>

							</div>

						</article>
					</li>
				<?php } ?>

			</ul>

		<?php } elseif (!$this->featuredProduct) { ?>

			<div class="cb-notice cb-plist-empty">
				<p class="cb-plist-empty-text"><?php echo hsc(KText::_('PRODUCTLIST_EMPTY_CATEGORY', 'No products in this category yet.'));?></p>
				<?php if ($this->urlShowAllProducts !== '') { ?>
					<a class="cb-btn cb-btn-outline cb-plist-empty-link" href="<?php echo hsc($this->urlShowAllProducts);?>"<?php echo ($this->categoryId && $this->allCategoriesInPlace) ? ' data-cb-plist-in-place' : '';?>><?php echo hsc(KText::_('PRODUCTLIST_SHOW_ALL', 'Show all products'));?></a>
				<?php } ?>
			</div>

		<?php } ?>

		<?php if ($this->matchCount > 0) { ?>
			<div class="cb-plist-more">
				<p class="cb-hint cb-plist-count"><?php echo hsc($this->getCountText());?></p>
				<?php if ($this->urlShowMore) { ?>
					<a class="cb-btn cb-btn-outline cb-plist-more-btn" href="<?php echo hsc($this->urlShowMore);?>">
						<span class="cb-btn-label-idle"><?php echo hsc(KText::_('PRODUCTLIST_SHOW_MORE', 'Show more'));?></span>
						<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('PRODUCTLIST_LOADING', 'Loading…'));?>"></span>
					</a>
				<?php } ?>
			</div>
		<?php } ?>

	</div>

	<?php // What the page's script announces after it swapped the results in ?>
	<p class="visually-hidden" role="status" data-cb-plist-status></p>

	<?php if ($this->useGaEnhancedTracking)  $this->renderView('metadata'); ?>

</div>

<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewProductmedia */

if (empty($this->slides)) {
	return;
}

$count = count($this->slides);
$galleryId = $this->galleryId;
$productTitle = (string) $this->product->title;
?>
<div <?php echo $this->getViewAttributes();?>>

	<section class="<?php echo hsc($this->galleryCssClasses);?>"
		id="<?php echo hsc($galleryId);?>"
		data-cb-gallery
		aria-roledescription="<?php echo hsc(KText::_('PRODUCT_GALLERY_ROLE', 'slideshow'));?>"
		aria-label="<?php echo hsc(KText::sprintf('PRODUCT_GALLERY_LABEL', $productTitle));?>"
		data-dialog-label="<?php echo hsc(KText::sprintf('PRODUCT_GALLERY_LABEL', $productTitle));?>">

		<div class="cb-gallery-stage">

			<div class="cb-gallery-viewport" id="<?php echo hsc($galleryId);?>-slides" aria-live="polite">

				<?php foreach ($this->slides as $i => $slide) {
					$isFirst = ($i === 0);
					?>
					<div class="cb-gallery-slide cb-gallery-slide--<?php echo hsc($slide['type']);?><?php echo $isFirst ? ' is-current' : '';?>"
						role="group"
						aria-roledescription="<?php echo hsc(KText::_('PRODUCT_GALLERY_SLIDE_ROLE', 'slide'));?>"
						aria-label="<?php echo hsc($this->getSlideLabel($i));?>"
						data-index="<?php echo (int) $i;?>"
						data-type="<?php echo hsc($slide['type']);?>"
						<?php echo $isFirst ? '' : 'aria-hidden="true" inert';?>>

						<figure class="cb-gallery-figure">

							<div class="cb-gallery-media">

								<?php if ($slide['type'] === ConfigboxProductMediaHelper::TYPE_IMAGE) { ?>

									<img class="cb-gallery-image"
										src="<?php echo hsc($slide['src']);?>"
										alt="<?php echo hsc($slide['alt']);?>"
										<?php echo $isFirst ? 'fetchpriority="high"' : 'loading="lazy"';?>
										decoding="async" />

								<?php } elseif ($slide['type'] === ConfigboxProductMediaHelper::TYPE_VIDEO) { ?>

									<video class="cb-gallery-video" controls preload="metadata" playsinline
										<?php echo $slide['poster'] ? 'poster="'.hsc($slide['poster']).'"' : '';?>
										aria-label="<?php echo hsc($slide['alt']);?>">
										<source src="<?php echo hsc($slide['src']);?>" type="<?php echo hsc($slide['mime']);?>" />
										<a href="<?php echo hsc($slide['src']);?>"><?php echo hsc(KText::_('PRODUCT_GALLERY_VIDEO_DOWNLOAD', 'Download the video'));?></a>
									</video>

								<?php } else {
									$isYoutube = ($slide['type'] === ConfigboxProductMediaHelper::TYPE_YOUTUBE);
									$host = $isYoutube ? 'YouTube' : (string) parse_url($slide['embedUrl'], PHP_URL_HOST);
									?>

									<div class="cb-gallery-embed"
										data-embed-url="<?php echo hsc($slide['embedUrl']);?>"
										data-embed-kind="<?php echo hsc($slide['type']);?>"
										data-embed-title="<?php echo hsc($slide['title'] !== '' ? $slide['title'] : $slide['alt']);?>"
										<?php echo $isYoutube ? '' : 'data-embed-sandbox="'.hsc(ConfigboxProductMediaHelper::getEmbedSandbox()).'"';?>>

										<?php // Loads only on this click, which counts as agreeing to content from other sites for the page (configbox/consent) ?>
										<button type="button" class="cb-gallery-play" data-cbx-consent-grant="external_media">
											<?php if ($slide['poster']) { ?>
												<img class="cb-gallery-poster" src="<?php echo hsc($slide['poster']);?>" alt="" <?php echo $isFirst ? '' : 'loading="lazy"';?> decoding="async" />
											<?php } ?>
											<span class="cb-gallery-play-icon" aria-hidden="true"></span>
											<span class="cb-gallery-play-text">
												<span class="cb-gallery-play-label"><?php echo hsc($isYoutube ? KText::_('PRODUCT_GALLERY_PLAY_VIDEO', 'Play video') : KText::_('PRODUCT_GALLERY_PLAY_EMBED', 'Show'));?></span>
												<span class="visually-hidden">: <?php echo hsc($slide['alt']);?></span>
											</span>
										</button>
										<?php // Outside the button, so its privacy policy link is a link of its own (next in the Tab order) ?>
										<p class="cb-gallery-play-note">
											<?php echo hsc($isYoutube ? KText::_('PRODUCT_GALLERY_YOUTUBE_COOKIES', 'The video plays from YouTube, which sets cookies once you press play.') : KText::sprintf('PRODUCT_GALLERY_LOADS_FROM', $host));?>
											<?php if ($this->privacyPolicyUrl !== '') { ?>
												<a class="cb-gallery-play-policy" href="<?php echo hsc($this->privacyPolicyUrl);?>" target="_blank" rel="noopener"><?php echo hsc(KText::_('PRIVACY_POLICY_LINK', 'Privacy policy'));?></a>
											<?php } ?>
										</p>

									</div>

								<?php } ?>

							</div>

							<?php if ($slide['title'] !== '') { ?>
								<figcaption class="cb-gallery-caption"><?php echo hsc($slide['title']);?></figcaption>
							<?php } ?>

						</figure>

					</div>
				<?php } ?>

			</div>

			<?php if ($count > 1) { ?>
				<button type="button" class="cb-gallery-nav cb-gallery-prev" aria-controls="<?php echo hsc($galleryId);?>-slides" aria-label="<?php echo hsc(KText::_('PRODUCT_GALLERY_PREVIOUS', 'Previous slide'));?>">
					<?php echo ConfigboxStorefrontIconHelper::get('chevron-left');?>
				</button>
				<button type="button" class="cb-gallery-nav cb-gallery-next" aria-controls="<?php echo hsc($galleryId);?>-slides" aria-label="<?php echo hsc(KText::_('PRODUCT_GALLERY_NEXT', 'Next slide'));?>">
					<?php echo ConfigboxStorefrontIconHelper::get('chevron-right');?>
				</button>
				<span class="cb-gallery-counter" aria-hidden="true"><span class="cb-gallery-counter-current">1</span> / <?php echo (int) $count;?></span>
			<?php } ?>

			<?php if ($this->hasImages) { ?>
				<?php // Pictures only: a video or an embed plays in its slide. Hidden on those slides (configbox/productmedia). ?>
				<button type="button" class="cb-gallery-expand" aria-haspopup="dialog" aria-label="<?php echo hsc(KText::_('PRODUCT_GALLERY_ENLARGE', 'Show large'));?>"<?php echo ($this->slides[0]['type'] === ConfigboxProductMediaHelper::TYPE_IMAGE) ? '' : ' hidden';?>>
					<?php echo ConfigboxStorefrontIconHelper::get('expand');?>
				</button>
			<?php } ?>

		</div>

		<?php if ($count > 1) { ?>
			<div class="cb-gallery-thumbs" role="group" aria-label="<?php echo hsc(KText::_('PRODUCT_GALLERY_THUMBS', 'Choose a slide'));?>">
				<?php foreach ($this->slides as $i => $slide) {
					$still = ($slide['type'] === ConfigboxProductMediaHelper::TYPE_IMAGE) ? $slide['src'] : $slide['poster'];
					?>
					<button type="button" class="cb-gallery-thumb cb-gallery-thumb--<?php echo hsc($slide['type']);?><?php echo ($still === '') ? ' cb-gallery-thumb--nostill' : '';?>"
						data-index="<?php echo (int) $i;?>"
						aria-controls="<?php echo hsc($galleryId);?>-slides"
						aria-label="<?php echo hsc(KText::sprintf('PRODUCT_GALLERY_GO_TO', $this->getSlideLabel($i)));?>"
						<?php echo ($i === 0) ? 'aria-current="true"' : '';?>>
						<?php if ($still !== '') { ?>
							<img src="<?php echo hsc($still);?>" alt="" loading="lazy" decoding="async" />
						<?php } ?>
						<?php if ($slide['type'] !== ConfigboxProductMediaHelper::TYPE_IMAGE) { ?>
							<span class="cb-gallery-thumb-play" aria-hidden="true"></span>
						<?php } ?>
					</button>
				<?php } ?>
			</div>
		<?php } ?>

	</section>

	<?php if ($this->hasImages) { ?>
		<?php // The large view: configbox/productmedia copies it into the page when it opens (part of the storefront's dialog skin, storefront.css). ?>
		<template id="<?php echo hsc($galleryId);?>-dialog">
			<div class="cb-content cb-dialog-host">
				<div class="modal fade cb-gallery-dialog" tabindex="-1" aria-labelledby="<?php echo hsc($galleryId);?>-dialog-title" aria-hidden="true">
					<div class="modal-dialog modal-xl modal-dialog-centered modal-fullscreen-md-down">
						<div class="modal-content">
							<div class="modal-header">
								<h2 class="modal-title" id="<?php echo hsc($galleryId);?>-dialog-title"><?php echo hsc($productTitle);?></h2>
								<span class="cb-gallery-dialog-counter" aria-hidden="true"></span>
								<button type="button" class="cb-icon-btn" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('PRODUCT_GALLERY_CLOSE', 'Close the large view'));?>"><?php echo ConfigboxStorefrontIconHelper::get('close');?></button>
							</div>
							<div class="modal-body">
								<figure class="cb-gallery-dialog-figure">
									<div class="cb-gallery-dialog-stage">
										<img class="cb-gallery-dialog-image" src="" alt="" decoding="async" />
										<?php if ($this->imageCount > 1) { ?>
											<button type="button" class="cb-gallery-nav cb-gallery-prev" aria-label="<?php echo hsc(KText::_('PRODUCT_GALLERY_PREVIOUS_PICTURE', 'Previous picture'));?>"><?php echo ConfigboxStorefrontIconHelper::get('chevron-left');?></button>
											<button type="button" class="cb-gallery-nav cb-gallery-next" aria-label="<?php echo hsc(KText::_('PRODUCT_GALLERY_NEXT_PICTURE', 'Next picture'));?>"><?php echo ConfigboxStorefrontIconHelper::get('chevron-right');?></button>
										<?php } ?>
									</div>
									<figcaption class="cb-gallery-dialog-caption" hidden></figcaption>
								</figure>
								<?php if ($this->imageCount > 1) {
									$pictureNumber = 0;
									?>
									<div class="cb-gallery-dialog-thumbs" role="group" aria-label="<?php echo hsc(KText::_('PRODUCT_GALLERY_CHOOSE_PICTURE', 'Choose a picture'));?>">
										<?php foreach ($this->slides as $i => $slide) {
											if ($slide['type'] !== ConfigboxProductMediaHelper::TYPE_IMAGE) {
												continue;
											}
											$pictureNumber++;
											?>
											<button type="button" class="cb-gallery-dialog-thumb" data-index="<?php echo (int) $i;?>" aria-label="<?php echo hsc(sprintf(KText::_('PRODUCT_GALLERY_SHOW_PICTURE', 'Show picture %s of %s'), $pictureNumber, $this->imageCount));?>">
												<img src="<?php echo hsc($slide['src']);?>" alt="" loading="lazy" decoding="async" />
											</button>
										<?php } ?>
									</div>
								<?php } ?>
							</div>
						</div>
					</div>
				</div>
			</div>
		</template>
	<?php } ?>

</div>

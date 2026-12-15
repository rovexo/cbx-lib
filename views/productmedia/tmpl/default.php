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

	<section class="cb-gallery<?php echo ($count === 1) ? ' cb-gallery--single' : '';?>"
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

										<button type="button" class="cb-gallery-play">
											<?php if ($slide['poster']) { ?>
												<img class="cb-gallery-poster" src="<?php echo hsc($slide['poster']);?>" alt="" <?php echo $isFirst ? '' : 'loading="lazy"';?> decoding="async" />
											<?php } ?>
											<span class="cb-gallery-play-icon" aria-hidden="true"></span>
											<span class="cb-gallery-play-text">
												<span class="cb-gallery-play-label"><?php echo hsc($isYoutube ? KText::_('PRODUCT_GALLERY_PLAY_VIDEO', 'Play video') : KText::_('PRODUCT_GALLERY_PLAY_EMBED', 'Show'));?></span>
												<span class="visually-hidden">: <?php echo hsc($slide['alt']);?></span>
												<span class="cb-gallery-play-note"><?php echo hsc(KText::sprintf('PRODUCT_GALLERY_LOADS_FROM', $host));?></span>
											</span>
										</button>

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
					<span aria-hidden="true" class="cb-gallery-chevron cb-gallery-chevron--prev"></span>
				</button>
				<button type="button" class="cb-gallery-nav cb-gallery-next" aria-controls="<?php echo hsc($galleryId);?>-slides" aria-label="<?php echo hsc(KText::_('PRODUCT_GALLERY_NEXT', 'Next slide'));?>">
					<span aria-hidden="true" class="cb-gallery-chevron cb-gallery-chevron--next"></span>
				</button>
				<span class="cb-gallery-counter" aria-hidden="true"><span class="cb-gallery-counter-current">1</span> / <?php echo (int) $count;?></span>
			<?php } ?>

			<button type="button" class="cb-gallery-expand" aria-label="<?php echo hsc(KText::_('PRODUCT_GALLERY_ENLARGE', 'Show large'));?>" data-label-open="<?php echo hsc(KText::_('PRODUCT_GALLERY_ENLARGE', 'Show large'));?>" data-label-close="<?php echo hsc(KText::_('PRODUCT_GALLERY_CLOSE', 'Close the large view'));?>">
				<span aria-hidden="true" class="cb-gallery-expand-icon"></span>
			</button>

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

</div>

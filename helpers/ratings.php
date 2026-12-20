<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Stars and the line beside them: the product list's cards, the product page, its reviews.
 * Looks: storefront.css, "Stars" (the token --cb-rating is their colour).
 */
class ConfigboxRatingsHelper {

	/** A star on a 24 x 24 grid */
	const STAR_PATH = 'M12 2.2l2.95 6.1 6.7.9-4.9 4.67 1.2 6.66L12 17.3l-5.95 3.23 1.2-6.66L2.35 9.2l6.7-.9z';

	/** Where the drawn star starts in the grid and how wide it is, its outline included */
	const STAR_LEFT = 1.55;
	const STAR_WIDTH = 20.9;

	/**
	 * Five stars, the last one filled as far as the rating says (4.6: the fifth to six tenths).
	 *
	 * @param float|string|null $rating
	 * @return string HTML, '' for NULL (nobody has rated yet)
	 */
	static function getRatingStarHtml($rating) {

		if ($rating === NULL) {
			return '';
		}

		$rating = max(0, min(5, (float) $rating));
		$html = '<span class="cb-stars rating-stars" role="img" data-rating="'.round($rating, 1).'" aria-label="'.hsc(self::getStarsText($rating)).'">';

		for ($i = 0; $i < 5; $i++) {
			$html .= self::getStarSvg($rating - $i);
		}

		return $html.'</span>';

	}

	/**
	 * @param float $share How much of the star is filled: 0 or less is an empty one, 1 or more a full one
	 * @return string One star as SVG
	 */
	static function getStarSvg($share) {

		$html = '<svg class="cb-star rating-star" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path class="cb-star-outline" d="'.self::STAR_PATH.'"/>';

		if ($share > 0) {
			// An SVG in the SVG cuts off what is wider than itself - a clip path would need an id of its own per star.
			$width = number_format(($share >= 1) ? 24 : self::STAR_LEFT + $share * self::STAR_WIDTH, 2, '.', '');
			$html .= '<svg width="'.$width.'" height="24" viewBox="0 0 '.$width.' 24"><path class="cb-star-fill" d="'.self::STAR_PATH.'"/></svg>';
		}

		return $html.'</svg>';

	}

	/**
	 * @param float $rating
	 * @return string "4.6 out of 5 stars", the number as the language writes it
	 */
	static function getStarsText($rating) {
		return sprintf(KText::_('REVIEW_STARS_TEXT', '%s out of 5 stars'), KText::getLocalizedNumber(round($rating, 1)));
	}

	/**
	 * @param float $average
	 * @return string The average with one decimal ("5.0"), as the language writes it
	 */
	static function getAverageText($average) {
		return KText::getLocalizedNumber(number_format((float) $average, 1, '.', ''));
	}

	/**
	 * @param int $count
	 * @return string "1 review", "12 reviews"
	 */
	static function getCountText($count) {
		return ((int) $count === 1) ? KText::_('1 review') : KText::sprintf('COUNT_REVIEWS', (int) $count);
	}

	/**
	 * Where a product's reviews are read: the section at the end of its page. A product without a page of its
	 * own has them on a page by themselves (view=reviews).
	 *
	 * @param int $productId
	 * @return string
	 */
	static function getReviewsUrl($productId) {

		$product = KenedoModel::getModel('ConfigboxModelProduct')->getProduct((int) $productId);

		if ($product && $product->product_details_page_type == 'configbox_page' && !KenedoPlatform::p()->hostOwnsProductPages()) {
			return KLink::getRoute('index.php?option=com_configbox&view=product&prod_id='.(int) $productId, false).'#reviews';
		}

		return KLink::getRoute('index.php?option=com_configbox&view=reviews&product_id='.(int) $productId, false);

	}

	/**
	 * The link to a product's reviews ("12 reviews"), or to the form while there are none ("Write the first
	 * review"). configbox/reviews takes it over where the reviews are on the same page.
	 *
	 * @param int $productId
	 * @param int $count
	 * @return string HTML
	 */
	static function getRatingCountHtml($productId, $count) {

		$url = self::getReviewsUrl($productId);

		if ((int) $count === 0) {
			return '<a class="cb-rating-link trigger-show-review-form" href="'.hsc(strtok($url, '#').'#write-review').'">'.hsc(KText::_('REVIEW_WRITE_FIRST', 'Write the first review')).'</a>';
		}

		return '<a class="cb-rating-link trigger-show-reviews" href="'.hsc($url).'">'.hsc(self::getCountText($count)).'</a>';

	}

	/**
	 * The line a product carries: stars, average, number of reviews (the link). Without reviews the invitation to
	 * write one.
	 *
	 * @param int $productId
	 * @param float|null $average
	 * @param int $count
	 * @return string HTML
	 */
	static function getRatingLineHtml($productId, $average, $count) {

		$html = '';

		// The stars' own text says the number too, so it is for the eyes only.
		if ($average !== NULL) {
			$html = self::getRatingStarHtml($average).'<strong class="cb-rating-average" aria-hidden="true">'.hsc(self::getAverageText($average)).'</strong>';
		}

		return '<div class="cb-rating-line">'.$html.self::getRatingCountHtml($productId, $count).'</div>';

	}

}

<?php

namespace Rovexo\CbxCore\Store\Controllers;

use ConfigboxApiResponse;
use ConfigboxRateLimitHelper;
use ConfigboxRatingsHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use KSession;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Controllers\ReviewsController as ConfigboxControllerReviews;
use Rovexo\CbxCore\Store\Models\ReviewsModel as ConfigboxModelReviews;
use Rovexo\CbxCore\Store\Views\ReviewsView as ConfigboxViewReviews;
use Throwable;

use function in_array;
use function sprintf;
use function strtok;
use function trim;

#[LegacyName('ConfigboxControllerReviews')]
class ReviewsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'reviews';

	/**
	 * @return ConfigboxModelReviews $model
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelReviews');
	}

	/**
	 * @return ConfigboxViewReviews
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewReviews');
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewList() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * A product's reviews on a page of their own
	 */
	function display() {

		if (!$this->getDefaultModel()->takesReviews(KRequest::getInt('product_id', 0))) {
			throw new Exception(KText::_('LOCATOR_NOT_FOUND', 'Page not found'), 404);
		}

		parent::display();

	}

	/**
	 * Takes a review (form: ConfigboxViewReviewform, sent by configbox/reviews). It is stored unpublished and shows once
	 * the store has approved it in the back office. Being a task that stores something, it answers only a POST with the
	 * session's form token (KenedoController::getRequestGuard()).
	 *
	 * Answers 200 with meta.feedback; 404 where the product takes no reviews; 422 with validationIssues per field; 429
	 * after too many reviews from one address (rate limit `review`); 500 when it could not be saved.
	 */
	public function storeReview() {

		$model = $this->getDefaultModel();

		$productId = KRequest::getInt('productId', 0);

		if (!$model->takesReviews($productId)) {
			$this->answer(ConfigboxApiResponse::notFound('REVIEWS_NOT_AVAILABLE', KText::_('REVIEW_NOT_POSSIBLE', 'Reviews cannot be written for this product.')), $productId);
			return;
		}

		$thanks = ConfigboxApiResponse::ok(array('stored' => true))->addMeta('feedback', KText::_('REVIEW_THANKS_TITLE', 'Thank you for your review').'. '.KText::_('REVIEW_THANKS_TEXT', 'We read it first. It appears here as soon as it is approved.'));

		// A bot is told it worked, and nothing is stored.
		if (trim((string) KRequest::getString(ConfigboxModelReviews::HONEYPOT, '')) !== '') {
			KLog::log('A review with the trap field filled in was dropped.', 'info');
			$this->answer($thanks, $productId);
			return;
		}

		$review = $model->getReviewFromRequest();
		$problems = $model->checkReview($review);

		if ($problems) {
			$response = ConfigboxApiResponse::validationFailed('REVIEW_INVALID', KText::_('REVIEW_INVALID', 'Check the marked fields.'));
			foreach ($problems as $field => $code) {
				$response->addIssue($field, in_array($code, array('REQUIRED', 'TOO_LONG')) ? $code : 'REFUSED', $this->getProblemText($field, $code));
			}
			$this->answer($response, $productId);
			return;
		}

		// Only complete reviews count, so a visitor who corrects a field is not shut out.
		$limit = ConfigboxRateLimitHelper::hit('review');

		if (!$limit['allowed']) {
			KenedoPlatform::p()->setResponseHeader('Retry-After', (string) $limit['retryAfter']);
			$this->answer(ConfigboxApiResponse::problem(429, 'TOO_MANY_REVIEWS', KText::_('REVIEW_TOO_MANY', 'You have sent several reviews in a short time. Please try again in an hour.')), $productId);
			return;
		}

		try {
			$stored = $model->storeReview($productId, $review->name, $review->comment, (int) $review->rating, NULL, $review);
		}
		catch (Throwable $e) {
			KLog::log($e->getMessage(), 'error');
			$stored = false;
		}

		if (!$stored) {
			KLog::log('A review for product ID '.$productId.' could not be stored.', 'error');
			$this->answer(ConfigboxApiResponse::serverError('REVIEW_NOT_STORED', KText::_('REVIEW_FAILED', 'Your review could not be saved. Please try again later.')), $productId);
			return;
		}

		// The review is in. A mail that does not go out must not tell the visitor otherwise.
		try {
			$model->notifyOnReview($productId, 'product', $review->name, $review->comment, (int) $review->rating, $review);
		}
		catch (Throwable $e) {
			KLog::log('The notification about a new review could not be sent: '.$e->getMessage(), 'error');
		}

		$this->answer($thanks, $productId);

	}

	/**
	 * The answer to the script, or - for a form sent without it - the reviews' page with the message. There the form
	 * opens again with what was typed (the session keeps it until then).
	 *
	 * @param ConfigboxApiResponse $response
	 * @param int $productId
	 */
	protected function answer(ConfigboxApiResponse $response, $productId) {

		if (ConfigboxApiResponse::isPlainFormPost()) {
			KSession::set(ConfigboxModelReviews::DRAFT_KEY, ($response->isError() == false) ? NULL : array(
				'productId' => $productId,
				'name' => KRequest::getString('name', ''),
				'comment' => KRequest::getVar('comment', '', 'METHOD', 'string'),
				'rating' => KRequest::getInt('rating', 0),
				'review' => $this->getDefaultModel()->getReviewFromRequest(),
			));
		}

		$url = ($productId > 0) ? strtok(ConfigboxRatingsHelper::getReviewsUrl($productId), '#') : '';
		$response->sendOrRedirect($url, $url);

	}

	/**
	 * @param string $field
	 * @param string $code See ConfigboxModelReviews::getReviewProblems()
	 * @return string What to tell the visitor
	 */
	protected function getProblemText($field, $code) {

		// The message itself: of a store's own field or an observer
		if (!in_array($code, array('REQUIRED', 'TOO_LONG'))) {
			return $code;
		}

		if ($code === 'TOO_LONG') {
			return sprintf(KText::_('REVIEW_TOO_LONG', 'This is too long. Up to %s characters fit.'), $this->getDefaultModel()->getMaxLength($field));
		}

		switch ($field) {
			case 'rating':
				return KText::_('REVIEW_RATING_MISSING', 'Choose one to five stars.');
			case 'comment':
				return KText::_('REVIEW_COMMENT_MISSING', 'Write a few words about the product.');
			case 'name':
				return KText::_('REVIEW_NAME_MISSING', 'Enter a name for the review.');
			default:
				return KText::_('REVIEW_INVALID', 'Check the marked fields.');
		}

	}

}

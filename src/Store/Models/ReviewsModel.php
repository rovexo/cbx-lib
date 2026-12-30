<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Models;

use CbSettings;
use ConfigboxAssignmentsHelper;
use ConfigboxCurrencyHelper;
use ConfigboxModelProduct;
use ConfigboxRecordReview;
use ConfigboxShopData;
use ConfigboxStoreHelper;
use ConfigboxWriteReview;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Rovexo\CbxCore\Store\Models\ReviewsModel as ConfigboxModelReviews;
use stdClass;

use function array_filter;
use function array_key_exists;
use function count;
use function function_exists;
use function implode;
use function is_string;
use function max;
use function mb_strlen;
use function mb_substr;
use function preg_match;
use function preg_replace;
use function round;
use function rtrim;
use function sprintf;
use function str_repeat;
use function trim;

/**
 * @method ConfigboxRecordReview|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordReview[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteReview getDataFromRequest()
 */
#[LegacyName('ConfigboxModelReviews')]
class ReviewsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'reviews';

    // ------ folded in from the former ConfigboxModelReviews (admin-prefix removal) ------

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'review';
    }

    /**
     * @return string Table used for storage
     */
    public function getTableName()
    {
        return '#__cbx_reviews';
    }

    /**
     * @return string Name of the table's primary key
     */
    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id',
            'type' => 'id',
            'default' => 0,
            'label' => KText::_('ID'),
            'positionList' => 10,
            'positionForm' => 100,
        ];

        $propDefs['name'] = [
            'name' => 'name',
            'label' => KText::_('Name'),
            'type' => 'string',
            'required' => 1,
            'positionList' => 20,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminreviews',
            'positionForm' => 200,
            'apiTitle' => 'Reviewer',
            'apiDescription' => 'Name shown with the review.',
        ];

        $propDefs['rating'] = [
            'name' => 'rating', 'dataType' => 'decimal(2,1)',
            'label' => KText::_('Rating'),
            'type' => 'number',
            'choices' => [
                '0' => KText::_('No rating'),
                '1.0' => 1,
                '2.0' => 2,
                '3.0' => 3,
                '4.0' => 4,
                '5.0' => 5,
            ],
            'default' => '5.0',
            'positionList' => 40,
            'canSortBy' => true,
            'listValue' => ['ConfigboxModelReviews', 'getRatingCellHtml'],
            'positionForm' => 300,
            'apiTitle' => 'Rating',
            'apiDescription' => 'Score given, on the store\'s review scale.',
        ];

        $propDefs['comment'] = [
            'name' => 'comment', 'dataType' => 'text',
            'label' => KText::_('Comment'),
            'type' => 'string',
            'required' => 1,
            'controller' => 'adminreviews',
            'options' => 'USE_TEXTAREA',
            'style' => 'height:200px',
            'positionList' => 50,
            'listValue' => ['ConfigboxModelReviews', 'getCommentCellHtml'],
            'positionForm' => 400,
            'apiTitle' => 'Comment',
            'apiDescription' => 'The review text.',
        ];

        $propDefs['date_created'] = [
            'name' => 'date_created',
            'label' => KText::_('Creation date'),
            'type' => 'datetime',
            'default' => '',
            'positionList' => 60,
            'canSortBy' => true,
            'positionForm' => 500,
            'apiTitle' => 'Submitted',
            'apiDescription' => 'When the review was left.',
        ];

        $propDefs['product_id'] = [
            'name' => 'product_id', 'nullable' => true,
            'label' => KText::_('Product'),
            'defaultlabel' => KText::_('Select Product'),
            'type' => 'join',

            'propNameKey' => 'id',
            'propNameDisplay' => 'title',

            'modelClass' => 'ConfigboxModelProducts',
            'modelMethod' => 'getFilterSelectData',
            'required' => 0,
            'positionList' => 30,
            'canSortBy' => true,
            'addDropdownFilter' => true,
            'positionForm' => 600,
            'apiTitle' => 'Product',
            'apiDescription' => 'The product being reviewed.',
        ];

        $propDefs['language_tag'] = [
            'name' => 'language_tag',
            'label' => KText::_('Language'),
            'tooltip' => KText::_('The language of the review. The language is automatically determined by the site language at the time of writing.'),
            'type' => 'pseudojoin', 'dataType' => 'varchar(5)',
            'isPseudoJoin' => true,

            'required' => 1,
            'propNameKey' => 'tag',
            'propNameDisplay' => 'label',

            'modelClass' => 'ConfigboxModelLanguages',
            'modelMethod' => 'getActiveLanguages',
            'positionForm' => 800,
        ];

        $propDefs['published'] = [
            'name' => 'published',
            'label' => KText::_('Active'),
            'default' => 1,
            'type' => 'published',
            'positionList' => 140,
            'canSortBy' => true,
            'addDropdownFilter' => true,
            // A review a visitor writes waits unpublished until the store approves it (storeReview())
            'filterChoices' => ['1' => KText::_('REVIEWS_FILTER_APPROVED', 'Approved'), '0' => KText::_('REVIEWS_FILTER_WAITING', 'Waiting for approval')],
            'listCellWidth' => '60px',
            'positionForm' => 000,
        ];

        return $propDefs;

    }

    /**
     * The rating in the back office's list: stars, with the number for screen readers.
     *
     * @param stdClass $record
     * @return string HTML
     */
    public static function getRatingCellHtml($record)
    {

        $rating = (float) $record->rating;

        if ($rating <= 0) {
            return '<span class="text-body-secondary cb-review-rating-none">'.hsc(KText::_('No rating')).'</span>';
        }

        $full = (int) round($rating);
        $stars = str_repeat('★', $full).str_repeat('☆', max(0, 5 - $full));
        $label = sprintf(KText::_('REVIEWS_RATING_OF_FIVE', '%s of 5 stars'), ConfigboxCurrencyHelper::getFormattedDecimal($rating, 1));

        return '<span class="cb-review-rating" data-rating="'.hsc((string) $rating).'" role="img" aria-label="'.hsc($label).'" title="'.hsc($label).'">'.$stars.'</span>';
    }

    /**
     * The start of a review's text in the back office's list.
     *
     * @param stdClass $record
     * @return string HTML
     */
    public static function getCommentCellHtml($record)
    {

        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $record->comment));
        $max = 80;

        if (mb_strlen($text) > $max) {
            $text = rtrim(mb_substr($text, 0, $max - 1)).'…';
        }

        return '<span class="cb-review-excerpt">'.hsc($text).'</span>';
    }

    /**
     * @return int How many reviews wait for the store's approval
     */
    public function countWaiting()
    {
        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT COUNT(*) FROM `'.$this->getTableName()."` WHERE `published` = '0'");
        return (int) $db->loadResult();
    }

    // ------ end of folded-in admin model ------

    /** Most characters a visitor's name and text may have */
    public const NAME_MAX = 100;
    public const COMMENT_MAX = 5000;

    /** The form field nobody sees. A bot fills it in; what it sends is dropped. */
    public const HONEYPOT = 'review_website';

    /** Session key of what was typed into a form that was refused as a plain post (no script) */
    public const DRAFT_KEY = 'cb_review_draft';

    /**
     * @param int $productId
     * @return bool Whether the product exists, is published and shows reviews (the settings', else the product's switch)
     */
    public function takesReviews($productId)
    {

        if ((int) $productId <= 0) {
            return false;
        }

        $product = KenedoModel::getModel(ConfigboxModelProduct::class)->getProduct((int) $productId);

        return ($product && $product->published == '1' && !empty($product->showReviews));

    }

    /**
     * A store's own fields (model_property_customization/reviews.php) that the form asks visitors for: those with
     * 'askInReviewForm' => true. Others stay in the back office - the form is open to anybody.
     *
     * @return KenedoProperty[] Keys are the names, in the order of positionForm
     */
    public function getReviewFormProperties()
    {
        return $this->getPropertiesWithSetting('askInReviewForm');
    }

    /**
     * A store's own fields that show with a review on the storefront: those with 'showInReview' => true.
     *
     * @return KenedoProperty[] Keys are the names, in the order of positionForm
     */
    public function getReviewDisplayProperties()
    {
        return $this->getPropertiesWithSetting('showInReview');
    }

    /**
     * @param string $setting
     * @return KenedoProperty[]
     */
    protected function getPropertiesWithSetting($setting)
    {
        return array_filter($this->getProperties(), function ($property) use ($setting) {
            return $property->getPropertyDefinition($setting, false) == true && $property->isVisible();
        });
    }

    /**
     * The review in the request: what the form asks for, and nothing else of the record.
     *
     * @return stdClass
     */
    public function getReviewFromRequest()
    {

        $review = new stdClass();
        $review->product_id = KRequest::getInt('productId', 0);
        $review->name = trim((string) KRequest::getString('name', ''));
        $review->comment = trim((string) KRequest::getVar('comment', '', 'METHOD', 'string'));
        $review->rating = KRequest::getString('rating', '');

        foreach ($this->getReviewFormProperties() as $property) {
            $property->getDataFromRequest($review);
        }

        return $review;

    }

    /**
     * Checks a visitor's review, a store's own fields and observers included. Event: onConfigboxBeforeStoreReview
     * (&$review, &$problems).
     *
     * @param stdClass $review See getReviewFromRequest(). An observer may change it.
     * @return string[] Field => REQUIRED, TOO_LONG or the message for the visitor; empty when all is well
     */
    public function checkReview($review)
    {

        $problems = $this->getReviewProblems($review->name, $review->comment, $review->rating);

        foreach ($this->getReviewFormProperties() as $name => $property) {

            $value = $review->$name;

            try {

                $property->check($review);

                if (is_string($value) && mb_strlen($value, 'UTF-8') > $this->getMaxLength($name)) {
                    $problems[$name] = 'TOO_LONG';
                } elseif ((string) $value !== '' && $property->getValueSet() && !array_key_exists($value, $property->getValueSet())) {
                    $problems[$name] = 'REQUIRED';
                }

            } catch (KenedoValidationException $e) {
                $problems[$name] = $e->getMessage();
            }
        }

        KenedoObserver::triggerEvent('onConfigboxBeforeStoreReview', [&$review, &$problems]);

        return $problems;

    }

    /**
     * @param string $field name, comment or a field of the store's own
     * @return int Most characters a visitor may write there
     */
    public function getMaxLength($field)
    {

        if ($field === 'name') {
            return self::NAME_MAX;
        }

        $properties = $this->getReviewFormProperties();

        if (isset($properties[$field]) && preg_match('/^(?:var)?char\((\d+)\)/i', (string) $properties[$field]->getDataType(), $match)) {
            $maxLength = $properties[$field]->getPropertyDefinition('maxLength', $match[1]);

            return is_numeric($maxLength) ? (int) $maxLength : (int) $match[1];
        }

        return self::COMMENT_MAX;

    }

    /**
     * What keeps a visitor's review from being stored.
     *
     * @param string $name
     * @param string $comment
     * @param int|string $rating
     * @return string[] Field (rating, comment, name) => REQUIRED or TOO_LONG, empty when all is well
     */
    public function getReviewProblems($name, $comment, $rating)
    {

        $problems = [];

        // Whole stars only
        if (!preg_match('/^[1-5]$/D', (string) $rating)) {
            $problems['rating'] = 'REQUIRED';
        }

        foreach (['comment' => [$comment, self::COMMENT_MAX], 'name' => [$name, self::NAME_MAX]] as $field => $entry) {

            list($text, $max) = $entry;

            if (trim((string) $text) === '') {
                $problems[$field] = 'REQUIRED';
            } elseif (mb_strlen(trim((string) $text), 'UTF-8') > $max) {
                $problems[$field] = 'TOO_LONG';
            }
        }

        return $problems;

    }

    /**
     * @param int $productId
     * @return stdClass[] The approved reviews with all fields of the model, newest first
     */
    public function getReviews($productId)
    {

        if (function_exists('getReviews')) {
            $reviews = getReviews($productId);
            return $reviews;
        }

        return $this->getRecords(
            ['reviews.product_id' => [(int) $productId], 'reviews.published' => '1'],
            [],
            [['propertyName' => 'date_created', 'direction' => 'DESC'], ['propertyName' => 'id', 'direction' => 'DESC']]
        );

    }

    /**
     * @param int $listId
     * @return array<int, array{average: float|null, count: int}>
     */
    public function getRatingInfoList($listId)
    {

        $productIds = ConfigboxAssignmentsHelper::getListProductIds($listId);

        return $this->getRatingInfoProducts($productIds);

    }

    /**
     * @param int $productId
     * @return array{average: float|null, count: int} with keys average and count
     */
    public function getRatingInfoProduct($productId)
    {
        $ratingInfo = $this->getRatingInfoProducts([$productId]);
        return $ratingInfo[$productId];
    }

    /**
     * Counts the approved reviews. The average leaves out those without a rating (0, "No rating" in the back office);
     * it is NULL where there is none.
     *
     * @param int[] $productIds
     * @return array<int, array{average: float|null, count: int}>
     */
    public function getRatingInfoProducts($productIds)
    {

        if (count($productIds) == 0) {
            return [];
        }

        // Prime the ratings array to return
        $ratings = [];
        foreach ($productIds as $id) {
            $ratings[$id] = [
                'average' => null,
                'count' => 0,
            ];
        }

        $query = '
		SELECT AVG(NULLIF(`rating`, 0)) AS `average`, COUNT(*) AS `count`, `product_id`
		FROM `#__cbx_reviews`
		WHERE `product_id` IN ('.implode(', ', $productIds).") AND `published` = '1'
		GROUP BY `product_id`
		";
        $db = KenedoPlatform::getDb();
        $db->setQuery($query);
        $infos = $db->loadAssocList('product_id');

        foreach ($infos as $productId => $info) {
            $ratings[$productId] = [
                'average' => ($info['average'] === null) ? null : round((float) $info['average'], 1),
                'count' => (int) $info['count'],
            ];
        }

        return $ratings;

    }

    /**
     * Stores a visitor's review, unpublished: it shows once the store has approved it.
     *
     * @param int $productId
     * @param string $name
     * @param string $comment
     * @param int $rating Whole stars, 1 to 5
     * @param string|null $languageTag NULL for the language of the page
     * @param stdClass|null $review The review as checkReview() left it, for the store's own fields in it
     * @return bool false when something is missing
     * @throws Exception when the database refuses
     */
    public function storeReview($productId, $name, $comment, $rating, $languageTag = null, $review = null)
    {

        if (function_exists('storeReview')) {
            $result = storeReview($productId, $name, $comment, $rating, $languageTag);
            return $result;
        }

        if ($this->getReviewProblems($name, $comment, $rating)) {
            return false;
        }

        $object = new stdClass();

        // A store's own fields: what was typed, else their default
        foreach ($this->getProperties() as $property) {
            $this->setDeclaredDefault($object, $property);
        }

        foreach ($this->getReviewFormProperties() as $field => $property) {
            if ($review && isset($review->$field)) {
                $object->$field = $review->$field;
                $property->prepareForStorage($object);
            }
        }

        $object->id = 0;
        $object->name = $name;
        $object->rating = $rating;
        $object->comment = $comment;
        $object->published = 0;
        $object->language_tag = ($languageTag !== null) ? $languageTag : KenedoPlatform::p()->getLanguageTag();
        $object->date_created = KenedoTimeHelper::getNormalizedTime('NOW', 'datetime');
        $object->product_id = $productId;

        $stored = clone $object;
        $this->store($object);
        $stored->id = $object->id;

        KenedoObserver::triggerEvent('onConfigboxAfterStoreReview', [$stored]);

        return true;

    }

    /**
     * Tells the store about a new review (setting "Review notification email"), in the store's language. Event:
     * onConfigboxReviewNotification (&$mail, $review), $mail with recipient, senderEmail, senderName, subject and body;
     * the recipient is the setting, or the store's sales address where the setting is empty; an empty recipient after the
     * event sends nothing.
     *
     * @param int $id
     * @param string $kind
     * @param string $name
     * @param string $comment
     * @param int $rating
     * @param stdClass|null $review See storeReview()
     * @return bool Whether a mail went out
     */
    public function notifyOnReview($id, $kind, $name, $comment, $rating, $review = null)
    {

        $originalLanguageTag = KText::getLanguageTag();
        $storeLanguageTag = CbSettings::getInstance()->get('language_tag');

        try {

            if ($storeLanguageTag != $originalLanguageTag) {
                KText::setLanguage($storeLanguageTag);
            }

            $shopData = ConfigboxStoreHelper::getStoreRecord() ?? new ConfigboxShopData();

            $subject = KText::sprintf('New Review from %s', $name);
            $body = KText::_('A new review was created. Please review it at Order Management - Reviews.');

            if ($rating) {
                $body .= "\n\n".KText::sprintf('Rating is %s stars.', $rating);
            }

            if ($comment) {
                $body .= "\n\n".KText::_('Review comment is')."\n".$comment;
            }

            foreach ($this->getReviewFormProperties() as $field => $property) {
                if ($review && isset($review->$field) && (string) $review->$field !== '') {
                    $label = $property->getPropertyDefinition('label', $field);
                    $body .= "\n\n".(is_string($label) ? $label : $field)."\n".$property->getOutputValueFromRecordData($review);
                }
            }

            $mail = (object) [
                'recipient' => (trim((string) CbSettings::getInstance()->get('review_notification_email')) !== '') ? trim((string) CbSettings::getInstance()->get('review_notification_email')) : trim((string) $shopData->shopemailsales),
                'senderEmail' => $shopData->shopemailsales,
                'senderName' => $shopData->shopname,
                'subject' => $subject,
                'body' => $body,
            ];

            KenedoObserver::triggerEvent('onConfigboxReviewNotification', [&$mail, $review]);

            if ($mail->recipient === '') {
                return false;
            }

            return (bool) KenedoPlatform::p()->sendEmail($mail->senderEmail, $mail->senderName, $mail->recipient, $mail->subject, $mail->body);

        } finally {
            if (KText::getLanguageTag() != $originalLanguageTag) {
                KText::setLanguage($originalLanguageTag);
            }
        }

    }

}

<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Models;

use CbSettings;
use ConfigboxAnswerSurchargeHelper;
use ConfigboxAssignmentsHelper;
use ConfigboxCacheHelper;
use ConfigboxCartData;
use ConfigboxCartPositionData;
use ConfigboxCartPositionSelectionsData;
use ConfigboxChatOutcomeHelper;
use ConfigboxConfiguration;
use ConfigboxConfiguratorApiHelper;
use ConfigboxCurrencyHelper;
use ConfigboxDeliveryMethodData;
use ConfigboxDraftVisibility;
use ConfigboxModelCart;
use ConfigboxModelProduct;
use ConfigboxPaymentmethodData;
use ConfigboxPrices;
use ConfigboxProductData;
use ConfigboxQuestion;
use ConfigboxRulesHelper;
use ConfigboxUserHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use KSession;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Rovexo\CbxCore\Sales\Shipping\Parcels\ConfiguredSize;
use stdClass;

use function array_flip;
use function array_merge;
use function count;
use function function_exists;
use function implode;
use function intval;
use function number_format;
use function round;
use function urldecode;
use function var_export;

#[LegacyName('ConfigboxModelCartPosition')]
class CartPositionModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'cartposition';

    /** @var int|string|null The position the model works with */
    protected $id;
    /** @var stdClass|null Memo of getPosition() */
    public $position;
    /** @var ConfigboxCartPositionData|null Not used any more, only emptied */
    public $positionDetails;

    public function __construct($component = '')
    {
        // KenedoModel's constructor records the component and REFUSES an empty one, so it has to run.
        // KenedoModelLight had no constructor at all, which is why this override never called up.
        parent::__construct($component);
        $this->setId();
    }

    /**
     * Which position the model works with.
     *
     * @param int|string $id 0: find it out (autoDetermineId())
     * @param bool $remember Whether the session goes on with it
     * @return bool Whether there is one
     */
    public function setId($id = 0, $remember = true)
    {

        if ($id) {
            KLog::log('Order ID to be set to "'.$id.'".');
        }

        // Check input
        if ((int)$id != $id) {
            KLog::log('Non integer value provided as parameter. Value was "'.var_export($id, true).'"', 'error', KText::_('A system error occured.'));
            return false;
        }

        // If no input or 0, auto-determine id
        if ($id === 0) {
            $id = $this->autoDetermineId();
        }

        $this->forgetMemoizedData();

        if ($id !== 0) {
            KLog::log('Cart position id set to "'.$id.'".');
            $this->id = $id;
            if ($remember) {
                KSession::set('cart_position_id', $id, 'com_configbox');
            }
            return true;
        } else {
            KLog::log('Could not set cart position id.');
            return false;
        }

    }

    /**
     * The position the model works with.
     *
     * @return int|string|null
     */
    public function getId()
    {
        return $this->id;
    }

    /**
     * The position the visitor works on: the request's, if it is theirs, else the session's, else the cart's last unfinished
     * one of the product.
     *
     * @return int|string 0 when there is none
     */
    public function autoDetermineId()
    {

        // Check if an cart_position_id comes from request and check it (belongs to user)
        $requestId = KRequest::getInt('cart_position_id', 0);
        KLog::log('During autoDetermineId found cart position id in session as "'.$requestId.'" (by request).', 'debug');
        if ($requestId) {
            $userId = ConfigboxUserHelper::getUserId();
            if ($this->userOwnsPosition($requestId, $userId) == true) {
                KLog::log('Determined cart_position_id "'.$requestId.'" by request. User check passed.', 'debug');
                return $requestId;
            } else {
                $msg = 'Determined cart_position_id "'.$requestId.'" by request, but user check not passed. User ID was "'.$userId.'"';
                KLog::log($msg, 'debug');
            }
        }

        // Else get the session id
        /** @var int|string $sessionOrderId */
        $sessionOrderId = KSession::get('cart_position_id', 0, 'com_configbox') ?? 0;
        KLog::log('During autoDetermineId the cart position id was found to be "'.$sessionOrderId.'" (by session).', 'debug');

        /** @var int|string|null $cartId */
        $cartId = KSession::get('cart_id', 0, 'com_configbox');
        KLog::log('During autoDetermineId the cart id was found to be "'.$cartId.'".', 'debug');

        // If no product id is requested, session is our best guess
        $prodId = KRequest::getInt('prod_id');
        if (!$prodId) {
            return $sessionOrderId;
        }

        $db = KenedoPlatform::getDb();

        // Check if the user has an unfinished configuration mathing the product id and cart id and session id
        $query = 'SELECT `id` FROM `#__cbx_cart_positions` WHERE `prod_id` = '.(int)$prodId.' AND `id` = '.(int)$sessionOrderId.' AND `cart_id` = '.(int)$cartId." AND `finished` = '0' ORDER BY `created` DESC  LIMIT 1";
        $db->setQuery($query);
        $exists = (bool)$db->loadResult();
        if ($exists) {
            return $sessionOrderId;
        }

        // If not, do the same without the cart position id
        $query = '
			SELECT `id`
			FROM `#__cbx_cart_positions`
			WHERE `prod_id` = '.(int)$prodId." AND `finished` = '0' AND `cart_id` = ".(int)$cartId.'
			ORDER BY `created` DESC
			LIMIT 1';

        $db->setQuery($query);
        $dbCartPositionId = $db->loadResult();
        if ($dbCartPositionId) {
            KLog::log('During autoDetermineId the cart position id was found to be "'.$dbCartPositionId.'" (by DB, first unfinished position in cart with matching product id).', 'debug');
            return $dbCartPositionId;
        }

        KLog::log('Could not autodetermine a position id (which is fine).', 'debug');
        return 0;

    }

    /**
     * @param int $cartId CB cart ID
     * @param int $productId CB product ID
     * @param null $void
     * @param array<int, mixed> $selections - Optional if you want to make selections other than defaults
     * @return int The new cart position ID
     * @throws Exception
     */
    public function createPosition($cartId, $productId, $void = null, $selections = [])
    {

        $positionId = $this->createEmptyPosition($cartId, $productId);

        // Init the selections

        if (count($selections)) {
            $selections = $this->getSelectionsFromRawValues($selections);
        } else {
            // Get defaults
            $selections = $this->getSelectionsFromDefaults($productId);
            // Get request selections (to be removed once we got a standard way of passing through selections)
            $requestSelections = $this->getSelectionsFromRequest();
            // Merge in request selections
            $selections = $requestSelections + $selections;
        }

        // Get the configuration and set simSelections (so we can determine later if making the selections is possible)
        $configuration = ConfigboxConfiguration::getInstance($positionId);
        $configuration->addSimSelections($selections);

        foreach ($selections as $questionId => $selection) {

            $question = ConfigboxQuestion::getQuestion($questionId);

            if ($question->applies()) {
                // For questions with answers, see if the answer exists and if it is possible
                if (!empty($question->answers)) {
                    if (isset($question->answers[$selection])) {
                        if ($question->answers[$selection]->applies()) {
                            $configuration->setSelection($questionId, $selection);
                        }
                    }
                } else {
                    $configuration->setSelection($questionId, $selection);
                }

            }

            unset($question);

        }

        $configuration->unsetSimSelections();

        $autoSelects = ConfigboxRulesHelper::getAutoSelectItems(true);

        foreach ($autoSelects as $questionId => $autoSelect) {
            /** @var stdClass $autoSelect */
            $configuration->setSelection($questionId, $autoSelect->selection);
        }

        return $positionId;

    }

    /**
     * A new position without any selection, not even the starting answers. It becomes the current one.
     *
     * @param int $cartId CB cart ID
     * @param int $productId CB product ID
     * @return int The new cart position ID
     * @throws Exception
     */
    public function createEmptyPosition($cartId, $productId)
    {

        if (!$cartId) {
            throw new Exception('Could not create position, no cart id was passed');
        }

        if (!$productId) {
            throw new Exception('Could not create position, no product id was passed');
        }

        $db = KenedoPlatform::getDb();

        // Insert the position
        try {
            $time = KenedoTimeHelper::getFormattedOnly('NOW', 'datetime');
            $query = '
			INSERT INTO `#__cbx_cart_positions` 
			SET 
			    `cart_id` = '.intval($cartId).', 
			    `prod_id` = '.intval($productId).", 
			    `created` = '".$db->getEscaped($time)."',
			    `finished` = 0";
            $db->setQuery($query);
            $db->query();
        } catch (Exception $e) {
            throw new Exception('Could not create cart position row. Error was '.$e->getMessage());
        }

        $positionId = $db->insertid();

        KLog::log('Created position with cart id "'.$cartId.'" and product id "'.$productId.'". Insert id was "'.$positionId.'".');
        $this->setId($positionId);

        return $positionId;

    }

    /**
     * The questions' starting answers.
     *
     * @param int $productId
     * @return array<int, string> Question id => selection
     */
    protected function getSelectionsFromDefaults($productId)
    {

        // A product may have no question assignments yet
        $questionIds = ConfigboxAssignmentsHelper::getProductQuestionIds($productId);

        $selections = [];

        foreach ($questionIds as $questionId) {
            $question = ConfigboxQuestion::getQuestion($questionId);
            if ($question->getInitialValue() !== null) {
                $selections[$question->id] = $question->getInitialValue();
            }
            unset($question);
        }

        return $selections;

    }

    /**
     * @param array<int, mixed> $rawValues Keys are question IDs, values are selections
     * @return array<int, string>
     */
    protected function getSelectionsFromRawValues($rawValues)
    {

        $selections = [];

        foreach ($rawValues as $questionId => $selection) {
            if ($selection !== null && !is_scalar($selection)) {
                continue;
            }
            $selection = urldecode((string) $selection);
            $question = ConfigboxQuestion::getQuestion($questionId);
            if ($question) {
                if (count($question->answers)) {
                    if (!empty($question->answers[$selection])) {
                        $selections[$questionId] = $selection;
                    }
                } else {
                    $selections[$questionId] = $selection;
                }
            }
            unset($question);
        }

        return $selections;
    }

    /**
     * What the address or the form says (`selections`).
     *
     * @return array<int, string> Question id => selection
     */
    protected function getSelectionsFromRequest()
    {

        /** @var array<int, mixed> $requests */
        $requests = KRequest::getArray('selections', []);

        return $this->getSelectionsFromRawValues($requests);

    }

    /**
     * The position is read from the database again when it is asked for next.
     *
     * @return void
     */
    public function forgetMemoizedData()
    {
        $this->position = null;
        $this->positionDetails = null;
    }

    /**
     * Works with no position any more, and neither does the session.
     *
     * @return void
     */
    public function resetPositionDataCache()
    {

        $this->id = null;
        $this->position = null;
        $this->positionDetails = null;

        KSession::set('cart_position_id', 0, 'com_configbox');
    }

    /**
     * Whether the acting customer owns this cart position - the ownership gate every runtime task
     * and the chat advisor's endpoint ask before touching a position named by id.
     *
     * ANSWERS "NO" FOR ANYTHING IT CANNOT POSITIVELY MATCH. The query gives NULL for a position
     * that does not exist and for one whose cart row is gone, and a customer who has not been
     * given a ConfigBox user yet is user 0 - and `NULL == 0` is TRUE in PHP, so the
     * comparison is a strict one. Some callers ask nothing but this question
     * (ConfigboxControllerChatadvisor::sendMessage() among them). User 0 owns nothing either: a cart
     * is only ever created after a user exists
     * (ConfigboxModelConfiguratorpage::ensureProperCartEnvironment, addProductToCart), so "no user
     * yet" can have no positions, and a `user_id` 0 cart row - which only a legacy or hand-made row
     * can be - is nobody's.
     *
     * @param int $positionId
     * @param int|null $userId The ConfigBox user id to check against; NULL for the session's
     * @return bool
     */
    public function userOwnsPosition($positionId, $userId = null)
    {

        // Get the user ID
        if ($userId === null) {
            $userId = ConfigboxUserHelper::getUserId();
        }

        $query = '
		SELECT c.user_id
		FROM `#__cbx_cart_positions` AS p
		LEFT JOIN `#__cbx_carts` AS c ON c.id = p.cart_id
		WHERE p.id = '.intval($positionId);
        $db = KenedoPlatform::getDb();
        $db->setQuery($query);
        $cartUserId = $db->loadResult();

        KLog::log('Comparing user ID for position id "'.$positionId.'": Current user id is "'.$userId.'", cart user ID is "'.$cartUserId.'".', 'debug');

        if ($cartUserId === null || (int) $cartUserId === 0 || (int) $userId === 0) {
            return false;
        }

        return ((int) $cartUserId === (int) $userId);

    }

    /**
     * The position asked for first is kept until forgetMemoizedData() or setId().
     *
     * @param int|string|null $positionId
     * @return stdClass|null The row of the position, null when there is none
     */
    public function getPosition($positionId)
    {

        if (!$positionId) {
            return null;
        }

        if (!$this->position) {
            $db = KenedoPlatform::getDb();
            $query = 'SELECT * FROM `#__cbx_cart_positions` WHERE `id` = '.intval($positionId);
            $db->setQuery($query);
            $this->position = $db->loadObject();
        }

        return $this->position;

    }

    /**
     * Gives you all details about the position. Expects the right cart position id set (using setId)
     *
     * @param null|stdClass $baseData You can provide the raw position data (from getPosition) if you got them for performance
     * @return null|ConfigboxCartPositionData
     * @throws Exception If no position id was set
     */
    public function getPositionDetails($baseData = null)
    {

        $positionId = $this->getId();

        if (!$positionId) {
            throw new Exception('getPositionDetails called without a set cart position id.');
        }

        if ($baseData == null) {
            $position = $this->getPosition($positionId);
        } else {
            $position = $baseData;
        }
        /** @var ConfigboxCartPositionData $position */

        if (!$position) {
            KLog::log('getPositionDetails called. Could not load base position data', 'warning');
            return null;
        }

        if (empty($position->quantity)) {
            $position->quantity = 1;
        }

        $productModel = KenedoModel::getModel(ConfigboxModelProduct::class);

        // Get the product data
        /** @var ConfigboxProductData $product */
        $product = $productModel->getProduct($position->prod_id);
        $position->productData = $product;

        // Store if the product is configurable
        $position->isConfigurable = ($position->productData->isConfigurable != 0);

        // Set the order's product title (see later for product title override)
        $position->productTitle = $position->productData->title;

        // Product base prices
        $position->baseProductBasePriceNet		= $position->productData->basePriceNet;
        $position->baseProductBasePriceTax		= $position->productData->basePriceTax;
        $position->baseProductBasePriceGross	= $position->baseProductBasePriceNet + $position->baseProductBasePriceTax;

        // Same for recurring
        $position->baseProductBasePriceRecurringNet 	= $position->productData->basePriceRecurringNet;
        $position->baseProductBasePriceRecurringTax 	= $position->productData->basePriceRecurringTax;
        $position->baseProductBasePriceRecurringGross 	= $position->baseProductBasePriceRecurringNet + $position->baseProductBasePriceRecurringTax;

        // Init the order totals - Not to be confused with the baseProductBasePrice, which is just the product base price and not any total
        $position->baseTotalUnreducedNet 	= $position->productData->basePriceNet;
        $position->baseTotalUnreducedTax 	= $position->productData->basePriceTax;
        $position->baseTotalUnreducedGross 	= $position->baseTotalUnreducedNet + $position->baseTotalUnreducedTax;

        // Same for recurring
        $position->baseTotalUnreducedRecurringNet 	= $position->productData->basePriceRecurringNet;
        $position->baseTotalUnreducedRecurringTax 	= $position->productData->basePriceRecurringTax;
        $position->baseTotalUnreducedRecurringGross = $position->baseTotalUnreducedRecurringNet + $position->baseTotalUnreducedRecurringTax;

        // Init order weight
        $position->weight = $position->productData->baseweight;

        $configuration = ConfigboxConfiguration::getInstance($position->id);
        /** @var ConfigboxCartPositionSelectionsData[] $selections */
        $selections = $this->getSelectionRecords($configuration, $position->productData->id);
        $position->selections = $selections;

        // Add selection's price and weight to the cart position
        foreach ($position->selections as $selection) {

            // Increment the position totals
            $position->baseTotalUnreducedNet 			+= round((float) $selection->basePriceNet, 4);
            $position->baseTotalUnreducedRecurringNet 	+= round((float) $selection->basePriceRecurringNet, 4);

            // Increment the weight
            $position->weight += $selection->weight;

        }

        // The size of one piece as configured, in the store's length unit; not known while a side is 0
        $position->size = Cbx::get(ConfiguredSize::class)->getOfPiece((int) $position->productData->id, $position->productData, $configuration->getSelections());

        // Deal with position product title overrides
        foreach ($position->selections as $selection) {

            $question = ConfigboxQuestion::getQuestion($selection->questionId);

            // Set the position's product title if the question setting is there
            if (!empty($question->asproducttitle) && $question->getOutputValue($selection->selection)) {
                $position->productTitle = $question->getOutputValue($selection->selection);
                unset($question);
                break;
            }
            unset($question);
        }

        // Multiply position prices with quantity now
        $position->baseTotalUnreducedNet = $position->baseTotalUnreducedNet * $position->quantity;
        $position->baseTotalUnreducedRecurringNet = $position->baseTotalUnreducedRecurringNet * $position->quantity;

        $position->baseTotalUnreducedGross = ConfigboxPrices::getPositionPriceGross($position->baseTotalUnreducedNet, $position->productData->id, true);
        $position->baseTotalUnreducedTax = $position->baseTotalUnreducedGross - $position->baseTotalUnreducedNet;

        $position->baseTotalUnreducedRecurringGross = ConfigboxPrices::getPositionPriceRecurringGross($position->baseTotalUnreducedRecurringNet, $position->productData->id, true);
        $position->baseTotalUnreducedRecurringTax = $position->baseTotalUnreducedRecurringGross - $position->baseTotalUnreducedRecurringNet;

        // Indicate if position got recurring pricing
        $position->usesRecurring = ($position->baseTotalUnreducedRecurringNet != 0);

        // Append the currency prices
        ConfigboxCurrencyHelper::appendCurrencyPrices($position);

        if (function_exists('postGetPositionDetails')) {
            postGetPositionDetails($position);
        }

        /** @var ConfigboxCartPositionData $position */
        return $position;
    }

    /**
     * A position's selections with their texts, prices and weights, sorted by page and question.
     *
     * @param ConfigboxConfiguration $configuration
     * @param int $productId
     * @return stdClass[] See ConfigboxCartPositionSelectionsData for what each has
     * @throws Exception
     */
    protected function getSelectionRecords($configuration, $productId)
    {

        $selectedQuestionIds = $configuration->getQuestionIdsWithSelection(false);

        // Sort the questions per page and question
        $selectedQuestionIds = $this->getQuestionIdsSorted($selectedQuestionIds, $productId);

        $selections = [];

        foreach ($selectedQuestionIds as $questionId) {

            $selection = new stdClass();

            $question = ConfigboxQuestion::getQuestion($questionId);
            $answer = $question->answers[(string) $configuration->getSelection($questionId)] ?? null;

            // Base data
            $selection->type = $question->getType();
            $selection->questionId = $questionId;
            $selection->questionTitle = $question->title;
            $selection->selection = $configuration->getSelection($questionId);

            // Workaround for any no-longer-selected checkbox questions that are still selected with '' value
            if ($selection->type == 'checkbox' && $selection->selection == '') {
                unset($question);
                continue;
            }

            $selection->outputValue = $question->getOutputValue($configuration->getSelection($questionId));
            $selection->showInOverviews = ($question->show_in_overview != 0);

            // Selection pricing
            $selection->basePriceNet 	= $question->getPrice(true, true);
            $selection->basePriceGross 	= $question->getPrice(false, true);
            $selection->basePriceTax 	= $selection->basePriceGross - $selection->basePriceNet;

            // Selection recurring pricing
            $selection->basePriceRecurringGross 	= $question->getPriceRecurring(false, true);
            $selection->basePriceRecurringNet 		= $question->getPriceRecurring(true, true);
            $selection->basePriceRecurringTax 		= $selection->basePriceRecurringGross - $selection->basePriceRecurringNet;

            // Add static price overrides
            //
            // The condition asks whether the ANSWER CARRIES AN OVERRIDE, not merely whether the answer
            // exists — those are different questions, and testing the latter was a bug. The four
            // override properties are declared `'platforms' =>
            // OnlyWhere::CBX_SETS_PRICES` in the answers' model, and KenedoModel::getProperties() drops a property
            // declared for other platforms at runtime. So on Magento the answer object is perfectly
            // valid and simply has no such property: Magento prices from its own catalogue, which is
            // the same reason `baseprice` is not a Magento property either. The column exists on every
            // platform (one shared schema) — it is the MODEL property that is scoped.
            //
            // Testing the answer alone therefore passed on Magento and then read a property that was
            // never there: "Undefined property: ConfigboxAnswer::$price_overrides", which developer
            // mode promotes to an exception and turns into a 500 on any configurator page reaching
            // this line. isset() on the property answers the right question and covers the missing
            // answer at the same time, so the count() that used to guard it is redundant.
            //
            // The recurring twin shares the primary's platform scope exactly (answers.php 310/344 and
            // 580/613 carry identical lists), so the pair moves together and one test governs both.
            $selection->priceOverrides = '[]';
            $selection->priceRecurringOverrides = '[]';
            if (isset($answer->price_overrides)) {
                $selection->priceOverrides = $answer->price_overrides;
                $selection->priceRecurringOverrides = $answer->price_recurring_overrides;
            }

            // Add price calculation overrides — same reasoning as the block above.
            $selection->priceCalculationOverrides = '[]';
            $selection->priceRecurringCalculationOverrides = '[]';
            if (isset($answer->price_calculation_overrides)) {
                $selection->priceCalculationOverrides = $answer->price_calculation_overrides;
                $selection->priceRecurringCalculationOverrides = $answer->price_recurring_calculation_overrides;
            }

            // Selection weight
            $selection->weight = $question->getWeight();

            // Append currency prices
            ConfigboxCurrencyHelper::appendCurrencyPrices($selection);

            /** @var stdClass $selection */
            $selections[] = $selection;

            unset($question);

        }

        return $selections;

    }

    /**
     * Copies a position with its selections into the same cart. The copy becomes the current one.
     *
     * @param int|string|null $positionId
     * @return int|string|false The new position, false when there is none to copy
     */
    public function copyPosition($positionId = null)
    {

        if ($positionId !== null) {
            $this->setId($positionId);
        }

        $position = $this->getPosition($positionId);
        if (!$position) {
            return false;
        }

        // Get the current date/time
        $time = KenedoTimeHelper::getFormattedOnly('NOW', 'datetime');
        $configuration = ConfigboxConfiguration::getInstance($positionId);
        $selections = $configuration->getSelections();

        // Insert the order
        $db = KenedoPlatform::getDb();
        $query = '
		INSERT INTO `#__cbx_cart_positions` 
		SET 
			`cart_id` = '.intval($position->cart_id).', 
			`prod_id` = '.intval($position->prod_id).", 
			`created` = '".$db->getEscaped($time)."'";
        $db->setQuery($query);
        $db->query();
        $newPositionId = $db->insertid();

        $this->setId($newPositionId);

        // Each type says what the copy stores (ConfigboxQuestion::onSelectionCopied): an answer id or
        // an entry as it is, the upload type a record pointing at a COPY of the file. Before this the
        // stored JSON went over unchanged, so two lines shared one file and clearing either deleted it
        // under the other - and under any order frozen from it.
        $configuration = ConfigboxConfiguration::getInstance($newPositionId);
        foreach ($selections as $questionId => $selection) {

            $copied = ConfigboxQuestion::getQuestion($questionId)->onSelectionCopied($selection, (int) $position->id, (int) $newPositionId);

            if ($copied !== null) {
                $configuration->setSelection($questionId, $copied);
            }

        }

        return $newPositionId;

    }

    /**
     * Gets you the question ids that apply given the current selections in ConfigboxConfiguration
     * Takes the questions of the ConfigboxConfiguration's product
     * @return int[]
     * @throws Exception
     */
    public function getCurrentlyApplyingQuestionIds()
    {

        KLog::start('getProduct');
        $configuration = ConfigboxConfiguration::getInstance();
        $productId = $configuration->getProductId();
        KLog::stop('getProduct');

        KLog::start('getAssignments');
        $questionIds = ConfigboxAssignmentsHelper::getProductQuestionIds($productId);
        KLog::stop('getAssignments');

        KLog::start('findApplyingQuestions');
        $applyingQuestionIds = [];

        foreach ($questionIds as &$questionId) {

            if (isset($question)) {
                unset($question);
            }

            $question = ConfigboxQuestion::getQuestion($questionId);
            if ($question && $question->applies()) {

                if (count($question->answers) == 0) {
                    $good = true;
                } else {
                    $good = false;
                    foreach ($question->answers as $answer) {
                        if ($answer->applies()) {
                            $good = true;
                            break;
                        }
                    }
                }

                if ($good) {
                    $applyingQuestionIds[] = $question->id;
                }

            }
        }

        KLog::stop('findApplyingQuestions');
        return $applyingQuestionIds;

    }

    /**
     * Returns $questionIds sorted by page and question ordering
     * @param int[] $questionIds
     * @param int $productId
     * @return int[]
     */
    public function getQuestionIdsSorted($questionIds, $productId)
    {

        if (!$productId) {
            return $questionIds;
        }

        if (count($questionIds) == 0) {
            return $questionIds;
        }

        $questionIds = array_flip($questionIds);

        $productQuestionIds = ConfigboxAssignmentsHelper::getProductQuestionIds($productId);

        $return = [];
        foreach ($productQuestionIds as $id) {
            if (isset($questionIds[$id])) {
                $return[] = $id;
            }
        }
        return $return;
    }

    /**
     * Returns an array with instructions on which questions/answers to show/hide on the configurator page
     * Data is used in the JS after a selection update
     *
     * @param int $pageId Page id of the configurator page you want to check
     * @return array{questions: array<int, bool>, answers: array<int, array<int, bool>>} Array with data see method description
     */
    public function getPageItemVisibility($pageId)
    {

        $questionIds = ConfigboxAssignmentsHelper::getPageQuestionIds($pageId);
        $pageQuestions = [];
        $pageAnswers = [];
        foreach ($questionIds as $questionId) {
            $question = ConfigboxQuestion::getQuestion($questionId);
            $pageQuestions[$questionId] = $question->applies();
            foreach ($question->answers as $answer) {
                if ($pageQuestions[$questionId] == false) {
                    $pageAnswers[$questionId][$answer->id] = false;
                } else {
                    $pageAnswers[$questionId][$answer->id] = $answer->applies();
                }
            }
            unset($question);
        }
        return ['questions' => $pageQuestions, 'answers' => $pageAnswers];

    }

    /**
     * Gets min/max values for each question on the new configuration
     *
     * $values[$question->id]['minval'] = $question->getMinimumValue();
     * $values[$question->id]['maxval'] = $question->getMaximumValue();
     *
     * @param int $pageId Page id of the configurator page you want to check
     * @return array<int, array{minval: mixed, maxval: mixed}>
     */
    public function getDynamicValidationValues($pageId)
    {

        $questionIds = ConfigboxAssignmentsHelper::getPageQuestionIds($pageId);
        $values = [];
        foreach ($questionIds as $questionId) {
            $question = ConfigboxQuestion::getQuestion($questionId);
            if ($question->hasCalculatedLimits() == false) {
                unset($question);
                continue;
            }
            $values[$questionId]['minval'] = $question->getMinimumValue();
            $values[$questionId]['maxval'] = $question->getMaximumValue();
            unset($question);
        }

        return $values;

    }

    /**
     * Where the store shows answer prices as surcharges (ConfigboxAnswerSurchargeHelper): each answer's texts
     * under $pricing['answers'][id] (priceSurchargeText, priceSurchargeSpoken, priceSurchargeIsAmount,
     * priceRecurringSurchargeText, priceRecurringSurchargeSpoken) and each question's longest text under
     * $pricing['questions'][id]['priceSurchargeLongest'] - the same texts the page renders, so after a
     * selection configurator.js (updateAnswerPrices) rewrites every answer of a question together. Made from
     * the prices the customer sees on the page (a kind the store hides counts as 0, as there). The keys name
     * a price, so ConfigboxConfiguratorApiHelper::pricingForBrowser() drops them where the prices are hidden.
     *
     * @param array<string, mixed> $pricing getPricing() as far as it is
     * @param int $productId
     * @param ConfigboxProductData $product
     * @param array<int, string> $questionTypes [questionId => question_type]
     * @param ConfigboxConfiguration $configuration
     * @return void
     */
    protected function addAnswerSurcharges(&$pricing, $productId, $product, $questionTypes, $configuration)
    {

        if (ConfigboxAnswerSurchargeHelper::isOn() == false) {
            return;
        }

        $shown = ConfigboxConfiguratorApiHelper::getShownPrices($productId);
        $label = ($shown['questionsRecurring'] && !empty($product->use_recurring_pricing)) ? (string) $product->priceLabelRecurring : '';

        /** @var array<int, array{questionId: int, price: float, priceRecurring: float}> $answers */
        $answers = $pricing['answers'];
        /** @var array<int, array<string, mixed>> $questions */
        $questions = $pricing['questions'];

        $byQuestion = [];
        foreach ($answers as $answerId => $answer) {
            $byQuestion[$answer['questionId']][$answerId] = [
                'price' => $shown['questions'] ? (float) $answer['price'] : 0.0,
                'priceRecurring' => $shown['questionsRecurring'] ? (float) $answer['priceRecurring'] : 0.0,
            ];
        }

        foreach ($byQuestion as $questionId => $prices) {

            $type = isset($questionTypes[$questionId]) ? $questionTypes[$questionId] : '';
            $selection = $configuration->getSelection($questionId);
            $selectedId = ($selection !== null && isset($prices[(int) $selection])) ? (int) $selection : null;

            foreach (ConfigboxAnswerSurchargeHelper::getTexts($type, $prices, $selectedId, $label) as $answerId => $texts) {
                $answers[$answerId] = array_merge($answers[$answerId], $texts);
            }

            $questions[$questionId]['priceSurchargeLongest'] = ConfigboxAnswerSurchargeHelper::getLongestText($type, $prices, $label);
        }

        $pricing['answers'] = $answers;
        $pricing['questions'] = $questions;
    }

    /**
     * This function returns a nested associative array with all prices and selection output values used for updating prices and the selection overview
     * Prices are in user currency and net/gross by configuration
     *
     * STRUCTURE OF RETURN ARRAY
     *
     * For all price related values there is a counterpart with suffix Formatted, giving you the localized and currency formatted value (100 -> EUR 100,00)
     *
     * $pricing['total']['productPrice'] 			float product base price (net/gross depending on B2B/B2C mode)
     * $pricing['total']['productPriceRecurring']	float product base price recurring (net/gross depending on B2B/B2C mode)
     *
     * $pricing['total']['priceNet'] 				float product total price * quantity
     * $pricing['total']['priceGross']				float
     * $pricing['total']['priceTax']				float
     * $pricing['total']['priceRecurringNet']		float
     * $pricing['total']['priceRecurringGross']		float
     * $pricing['total']['priceRecurringTax']		float
     *
     * $pricing['pages'][$pageId]['price']				float	Configurator page subtotal
     * $pricing['pages'][$pageId]['priceRecurring']
     *
     * $pricing['questions'][$questionId]['price'] 				float 	Question price
     * $pricing['questions'][$questionId]['priceRecurring']
     * $pricing['questions'][$questionId]['outputValue']		string 	Parsed question selection outputValue @see ConfigboxQuestion::getOutputValue
     * $pricing['questions'][$questionId]['showInOverview']		int 	1 if it should be shown in the selection overview block @see view block_pricing, 0 if not
     *
     * $pricing['answers'][$answerId]['price']							float 	Price of an xref
     * $pricing['answers'][$answerId]['priceRecurring']
     * $pricing['answers'][$answerId]['priceSurchargeText'] etc.		string	Only with answer prices as surcharges (addAnswerSurcharges())
     *
     * $pricing['total']['pricePerItemNet']								float	Product total price per item
     * $pricing['total']['pricePerItemTax']								float
     * $pricing['total']['pricePerItemGross']							float
     *
     *
     * $pricing['delivery']['title'] 				string	Delivery rate title
     * $pricing['delivery']['taxRate'] 				float	Tax rate
     * $pricing['delivery']['priceNet'] 			float
     * $pricing['delivery']['priceTax']
     * $pricing['delivery']['priceGross']
     *
     * $pricing['payment']['title'] 				string	Payment method title
     * $pricing['payment']['taxRate'] 				float	Tax rate
     * $pricing['payment']['priceNet'] 				float
     * $pricing['payment']['priceTax'] 				float
     * $pricing['payment']['priceGross'] 			float
     *
     * $pricing['taxes'][$taxRate]					float	Sum of taxes per tax rate
     *
     * $pricing['totalPlusExtras']['priceNet']		float	product total * quantity + delivery + shipping
     * $pricing['totalPlusExtras']['priceTax']		float
     * $pricing['totalPlusExtras']['priceGross']	float
     *
     * @param int|string|null $positionId Position ID we deal with
     * @param boolean $skipDeliveryAndPayment To force skipping of delivery and payment method pricing
     * @return array<string, mixed>
     */
    public function getPricing($positionId = null, $skipDeliveryAndPayment = false)
    {

        if (!$positionId) {
            $positionId = $this->getId();
        }

        $position = $this->getPosition($positionId);

        if (!$position) {
            KLog::log('getPricing called, but could not load position details data', 'warning');
            return [];
        }

        $pricing['quantity'] = $position->quantity;

        $productId = $position->prod_id;

        $productModel = KenedoModel::getModel(ConfigboxModelProduct::class);
        /** @var ConfigboxProductData $product */
        $product = $productModel->getProduct($productId);

        // Set price labels
        $pricing['priceLabel'] = $product->priceLabel;
        $pricing['priceRecurringLabel'] = $product->priceLabelRecurring;

        $configuration = ConfigboxConfiguration::getInstance($positionId);
        $selections = $configuration->getSelections();

        // Set the product price (see product base price)
        $pricing['total']['productPrice'] 			= ConfigboxPrices::getProductPrice($productId, null, false);
        $pricing['total']['productPriceNet'] 			= ConfigboxPrices::getProductPrice($productId, true, false);
        $pricing['total']['productPriceGross'] 			= ConfigboxPrices::getProductPrice($productId, false, false);

        $pricing['total']['productPriceRecurring'] 	= ConfigboxPrices::getProductPriceRecurring($productId, null, false);
        $pricing['total']['productPriceNetRecurring'] 	= ConfigboxPrices::getProductPriceRecurring($productId, true, false);
        $pricing['total']['productPriceGrossRecurring'] 	= ConfigboxPrices::getProductPriceRecurring($productId, false, false);

        // Init total price for later adding
        $pricing['total']['price'] 				= $pricing['total']['productPrice'];
        $pricing['total']['priceRecurring'] 	= $pricing['total']['productPriceRecurring'];

        $pricing['total']['priceNet'] 	= ConfigboxPrices::getProductPrice($productId, true, false);
        $pricing['total']['priceGross']	= ConfigboxPrices::getProductPrice($productId, false, false);
        $pricing['total']['priceTax']	= $pricing['total']['priceGross'] - $pricing['total']['priceNet'];

        $pricing['total']['priceRecurringNet']		= ConfigboxPrices::getProductPriceRecurring($productId, true, false);
        $pricing['total']['priceRecurringGross']	= ConfigboxPrices::getProductPriceRecurring($productId, false, false);
        $pricing['total']['priceRecurringTax']		= $pricing['total']['priceRecurringGross'] - $pricing['total']['priceRecurringNet'];

        $pricing['pages'] = [];
        $pricing['questions'] = [];
        $pricing['answers'] = [];

        $questionIds = ConfigboxAssignmentsHelper::getProductQuestionIds($productId);
        $questionTypes = [];

        foreach ($questionIds as $questionId) {

            $pageId = (int) ConfigboxAssignmentsHelper::getPageIdForQuestion($questionId);

            $question = ConfigboxQuestion::getQuestion($questionId);

            foreach ($question->answers as $answer) {
                $pricing['answers'][$answer->id]['price'] = $answer->getPrice();
                $pricing['answers'][$answer->id]['priceRecurring'] = $answer->getPriceRecurring();
                $pricing['answers'][$answer->id]['questionId'] = $questionId;
            }

            $questionTypes[$questionId] = $question->question_type;

            $pricing['questions'][$questionId]['questionTitle'] = $question->title;
            $pricing['questions'][$questionId]['outputValue'] = $question->getOutputValue($configuration->getSelection($questionId));
            $pricing['questions'][$questionId]['showInOverview'] = $question->show_in_overview;
            $pricing['questions'][$questionId]['showButHidden'] = !isset($selections[$questionId]);

            // Preparing CSS classes for display in the overview view
            $classesListItem = [];
            $classesListItem[] = 'question-item';
            $classesListItem[] = 'question-item-'.$questionId;

            if ($pricing['questions'][$questionId]['showButHidden'] == true) {
                $classesListItem[] = 'hidden-item';
            }

            $pricing['questions'][$questionId]['cssClassesList'] = implode(' ', $classesListItem);
            $pricing['questions'][$questionId]['cssClassesOutputValue'] = 'question-item-outputvalue question-item-outputvalue-'.$questionId;
            $pricing['questions'][$questionId]['cssClassesPrice'] = 'item-price pricing-question pricing-question-'.$questionId;

            $price          = $question->getPrice();
            $priceRecurring = $question->getPriceRecurring();

            $priceNet 	        = $question->getPrice(true);
            $priceRecurringNet 	= $question->getPriceRecurring(true);

            $pricing['questions'][$questionId]['price'] = $price;
            $pricing['questions'][$questionId]['priceRecurring'] = $priceRecurring;

            if (!isset($pricing['pages'][$pageId]['price'])) {
                $pricing['pages'][$pageId]['price'] = 0;
                $pricing['pages'][$pageId]['priceRecurring'] = 0;
            }

            $pricing['pages'][$pageId]['price'] += $price;
            $pricing['pages'][$pageId]['priceRecurring'] += $priceRecurring;

            if (isset($selections[$questionId])) {

                $pricing['total']['price'] 					+= $price;
                $pricing['total']['priceRecurring'] 		+= $priceRecurring;

                $pricing['total']['priceNet']				+= $priceNet;
                $pricing['total']['priceRecurringNet']		+= $priceRecurringNet;

            }
            unset($question);
        }

        // The line: the net of one piece times the quantity, and the tax on that - as the cart has it
        // (getPositionDetails()), so the configurator, the cart and the order agree to the cent. The
        // question/page rows above stay per-piece prices; total.* is the line. A question that drives the
        // cart quantity (ConfigboxQuestion::providesCartQuantity) sets it while the customer is still configuring.
        if ($pricing['quantity'] > 1) {
            $pricing['total']['price'] 				= $pricing['total']['price'] * $pricing['quantity'];
            $pricing['total']['priceRecurring'] 	= $pricing['total']['priceRecurring'] * $pricing['quantity'];
            $pricing['total']['priceNet'] 			= $pricing['total']['priceNet'] * $pricing['quantity'];
            $pricing['total']['priceRecurringNet'] 	= $pricing['total']['priceRecurringNet'] * $pricing['quantity'];
        }

        $pricing['total']['priceGross'] 			= ConfigboxPrices::getPositionPriceGross((float) $pricing['total']['priceNet'], $productId);
        $pricing['total']['priceTax'] 				= $pricing['total']['priceGross'] - $pricing['total']['priceNet'];

        $pricing['total']['priceRecurringGross'] 	= ConfigboxPrices::getPositionPriceRecurringGross($pricing['total']['priceRecurringNet'], $productId);
        $pricing['total']['priceRecurringTax'] 		= $pricing['total']['priceRecurringGross'] - $pricing['total']['priceRecurringNet'];

        // At prices with tax: the gross of the line, not the rounded gross of each part of one piece, added up
        if (ConfigboxPrices::showNetPrices() == false) {
            $pricing['total']['price'] 				= $pricing['total']['priceGross'];
            $pricing['total']['priceRecurring'] 	= $pricing['total']['priceRecurringGross'];
        }

        $pricing['total']['pricePerItem'] 					= $pricing['total']['price'] / $pricing['quantity'];
        $pricing['total']['pricePerItemRecurring'] 			= $pricing['total']['priceRecurring'] / $pricing['quantity'];

        $pricing['total']['pricePerItemNet']				= $pricing['total']['priceNet'] / $pricing['quantity'];
        $pricing['total']['pricePerItemTax']				= $pricing['total']['priceTax'] / $pricing['quantity'];
        $pricing['total']['pricePerItemGross']				= $pricing['total']['priceGross'] / $pricing['quantity'];

        $pricing['total']['pricePerItemRecurringNet']		= $pricing['total']['priceRecurringNet'] / $pricing['quantity'];
        $pricing['total']['pricePerItemRecurringTax']		= $pricing['total']['priceRecurringTax'] / $pricing['quantity'];
        $pricing['total']['pricePerItemRecurringGross']		= $pricing['total']['priceRecurringGross'] / $pricing['quantity'];

        foreach ($pricing['answers'] as &$item) {
            $item['priceFormatted'] = cbprice($item['price']);
            $item['priceRecurringFormatted'] = cbprice($item['priceRecurring']);
        }
        foreach ($pricing['questions'] as &$item) {
            $item['priceFormatted'] = cbprice($item['price']);
            $item['priceRecurringFormatted'] = cbprice($item['priceRecurring']);
        }
        foreach ($pricing['pages'] as &$item) {
            $item['priceFormatted'] = cbprice($item['price']);
            $item['priceRecurringFormatted'] = cbprice($item['priceRecurring']);
        }
        unset($item);

        $this->addAnswerSurcharges($pricing, $productId, $product, $questionTypes, $configuration);

        /** @var array{total: array{priceNet: float, priceTax: float, priceGross: float, ...<string, mixed>}, pages: array<int, array<string, mixed>>, questions: array<int, array<string, mixed>>, answers: array<int, array<string, mixed>>} $pricing */
        // Set the product's tax rates
        $taxRate = ConfigboxPrices::getProductTaxRate($productId);
        $pricing['total']['productTaxRate'] 				= $taxRate;
        $pricing['total']['productTaxRateRecurring'] 		= ConfigboxPrices::getProductTaxRateRecurring($productId);

        // Init the totals plus delivery and payment (delivery and payment amounts come later in the method)
        $pricing['totalPlusExtras']['priceNet']		= $pricing['total']['priceNet'];
        $pricing['totalPlusExtras']['priceTax']		= $pricing['total']['priceTax'];
        $pricing['totalPlusExtras']['priceGross']	= $pricing['total']['priceGross'];

        // Init the taxes
        $pricing['taxes'] = [];
        // Normalize the tax rate to 3 decimals to avoid duplicate entries like 20 and 20.00. The rate is
        // null for a product with no tax class to look up (seen on Magento, where PHP 8's deprecation of
        // number_format(null) becomes an exception in developer mode and failed cbx_shop_get_configuration).
        $taxRateKey = number_format((float) $taxRate, 3, '.', '');
        $pricing['taxes'][$taxRateKey] = $pricing['total']['priceTax'];

        // Add delivery amounts
        $pricing['delivery'] = null;
        // Add payment amounts
        $pricing['payment'] = null;

        if ($skipDeliveryAndPayment == false) {

            if ($product->pm_show_delivery_options || $product->pm_show_payment_options) {

                /** @var ConfigboxCartPositionData $positionDetails */
                $positionDetails = $this->getPositionDetails();

                if ($product->pm_show_delivery_options) {
                    $this->addDeliveryData($pricing, $positionDetails);
                }

                if ($product->pm_show_payment_options) {
                    $this->addPaymentData($pricing, $positionDetails);
                }

            }

        }

        /** @var array{total: array<string, mixed>, totalPlusExtras: array<string, mixed>, taxes: array<string, float>, pages: array<int, array<string, mixed>>, questions: array<int, array<string, mixed>>, answers: array<int, array<string, mixed>>} $pricing */
        // Create the formatted prices
        $pricing['total']['pricePerItemNetFormatted']				= cbprice($pricing['total']['pricePerItemNet']);
        $pricing['total']['pricePerItemTaxFormatted']				= cbprice($pricing['total']['pricePerItemTax']);
        $pricing['total']['pricePerItemGrossFormatted']				= cbprice($pricing['total']['pricePerItemGross']);

        $pricing['total']['pricePerItemRecurringNetFormatted']		= cbprice($pricing['total']['pricePerItemRecurringNet']);
        $pricing['total']['pricePerItemRecurringTaxFormatted']		= cbprice($pricing['total']['pricePerItemRecurringTax']);
        $pricing['total']['pricePerItemRecurringGrossFormatted']	= cbprice($pricing['total']['pricePerItemRecurringGross']);

        $pricing['total']['pricePerItemFormatted'] 			= cbprice($pricing['total']['pricePerItem']);
        $pricing['total']['pricePerItemRecurringFormatted'] = cbprice($pricing['total']['pricePerItemRecurring']);

        $pricing['total']['priceFormatted'] 				= cbprice($pricing['total']['price']);
        $pricing['total']['priceRecurringFormatted'] 		= cbprice($pricing['total']['priceRecurring']);

        $pricing['total']['priceNetFormatted']				= cbprice($pricing['total']['priceNet']);
        $pricing['total']['priceTaxFormatted']				= cbprice($pricing['total']['priceTax']);
        $pricing['total']['priceGrossFormatted']			= cbprice($pricing['total']['priceGross']);

        $pricing['total']['priceRecurringNetFormatted']		= cbprice($pricing['total']['priceRecurringNet']);
        $pricing['total']['priceRecurringTaxFormatted']		= cbprice($pricing['total']['priceRecurringTax']);
        $pricing['total']['priceRecurringGrossFormatted']	= cbprice($pricing['total']['priceRecurringGross']);

        $pricing['total']['productPriceFormatted'] 			= cbprice($pricing['total']['productPrice']);
        $pricing['total']['productPriceNetFormatted'] 		= cbprice($pricing['total']['productPriceNet']);
        $pricing['total']['productPriceGrossFormatted'] 	= cbprice($pricing['total']['productPriceGross']);

        $pricing['total']['productPriceRecurringFormatted'] 		= cbprice($pricing['total']['productPriceRecurring']);
        $pricing['total']['productPriceNetRecurringFormatted'] 		= cbprice($pricing['total']['productPriceNetRecurring']);
        $pricing['total']['productPriceGrossRecurringFormatted'] 	= cbprice($pricing['total']['productPriceGrossRecurring']);

        $pricing['totalPlusExtras']['priceNetFormatted']	= cbprice($pricing['totalPlusExtras']['priceNet']);
        $pricing['totalPlusExtras']['priceTaxFormatted']	= cbprice($pricing['totalPlusExtras']['priceTax']);
        $pricing['totalPlusExtras']['priceGrossFormatted']	= cbprice($pricing['totalPlusExtras']['priceGross']);

        // Add the formatted tax values
        $pricing['taxesFormatted'] = [];
        foreach ($pricing['taxes'] as $key => $tax) {
            // Normalize the tax rate to 3 decimals to avoid duplicate entries like 20 and 20.00
            $taxRateKey = number_format((float) $key, 3, '.', '');
            $pricing['taxesFormatted'][$taxRateKey] = cbprice($tax);
        }

        $tree = [];
        $tree['pages'] = [];

        foreach ($questionIds as $questionId) {
            $pageId = (int) ConfigboxAssignmentsHelper::getPageIdForQuestion($questionId);

            if (!isset($tree['pages'][$pageId]['questions'][$questionId])) {
                $tree['pages'][$pageId]['questions'][$questionId] = [];
            }

            // Set titles
            $tree['pages'][$pageId]['pageTitle'] = ConfigboxCacheHelper::getTranslation('#__cbx_strings', 3, $pageId);

            // Set output value
            $tree['pages'][$pageId]['questions'][$questionId] = $pricing['questions'][$questionId];

            // Set page prices
            $tree['pages'][$pageId]['price'] = $pricing['pages'][$pageId]['price'];
            $tree['pages'][$pageId]['priceRecurring'] = $pricing['pages'][$pageId]['priceRecurring'];

        }

        $pricing['tree'] = $tree;

        // Send the data through the override function
        if (function_exists('postGetPricing')) {
            postGetPricing($pricing);
        }

        return $pricing;
    }

    /**
     * Adds the cheapest delivery of the cart with this position in it.
     *
     * @param array<string, mixed> $pricing getPricing() as far as it is
     * @param ConfigboxCartPositionData $positionDetails
     * @return void
     */
    public function addDeliveryData(&$pricing, $positionDetails)
    {

        if (CbSettings::getInstance()->get('disable_delivery') == false) {

            $cartModel = KenedoModel::getModel(ConfigboxModelCart::class);
            /** @var ConfigboxCartData $cartDetails */
            $cartDetails = $cartModel->getCartDetails($positionDetails->cart_id);

            $weight        = $cartDetails->weight + (float) $positionDetails->weight * max(1, (int) $positionDetails->quantity);
            $maxDimensions = [];
            $cheapestOnly  = true;

            /** @var ConfigboxDeliveryMethodData[] $deliveryOptions */
            $deliveryOptions = (array) KenedoObserver::triggerEvent('onConfigboxGetDeliveryOptions', [
                $cartDetails->id,
                $cartDetails->userInfo,
                $weight,
                $maxDimensions,
                $cheapestOnly,
            ], true);

            if (count($deliveryOptions)) {
                $this->addExtraCosts($pricing, 'delivery', (string) $deliveryOptions[0]->rateTitle, $deliveryOptions[0]);
            }

        }

    }

    /**
     * Adds the cheapest payment method of the cart with this position in it.
     *
     * @param array<string, mixed> $pricing getPricing() as far as it is
     * @param ConfigboxCartPositionData $positionDetails
     * @return void
     */
    public function addPaymentData(&$pricing, $positionDetails)
    {

        $cartModel = KenedoModel::getModel(ConfigboxModelCart::class);
        /** @var ConfigboxCartData $cartDetails */
        $cartDetails = $cartModel->getCartDetails($positionDetails->cart_id);

        /** @var array{priceGross?: float}|null $delivery */
        $delivery = $pricing['delivery'] ?? null;
        $baseDeliveryGross = $delivery['priceGross'] ?? 0;
        $baseTotalGross = $cartDetails->baseTotalGross + $positionDetails->baseTotalUnreducedGross + $baseDeliveryGross;

        /** @var ConfigboxPaymentmethodData[] $paymentOptions */
        $paymentOptions = (array) KenedoObserver::triggerEvent('onConfigboxGetPaymentOptions', [$cartDetails->userInfo, $baseTotalGross], true);

        if (count($paymentOptions)) {
            $this->addExtraCosts($pricing, 'payment', (string) $paymentOptions[0]->title, $paymentOptions[0]);
        }

    }

    /**
     * Writes what the delivery or the payment method costs into the pricing, and adds it to the totals and the taxes.
     *
     * @param array<string, mixed> $pricing getPricing() as far as it is
     * @param string $kind delivery or payment: the pricing's key
     * @param string $title
     * @param ConfigboxDeliveryMethodData|ConfigboxPaymentmethodData $option
     * @return void
     */
    protected function addExtraCosts(array &$pricing, $kind, $title, $option)
    {

        /** @var array{priceNet: float, priceTax: float, priceGross: float} $totals */
        $totals = $pricing['totalPlusExtras'];
        /** @var array<string, float> $taxes */
        $taxes = $pricing['taxes'];

        $pricing[$kind] = [
            'title' => $title,
            'taxRate' => $option->taxRate,
            'priceNet' => $option->priceNet,
            'priceTax' => $option->priceTax,
            'priceGross' => $option->priceGross,
            'priceNetFormatted' => cbprice($option->priceNet),
            'priceTaxFormatted' => cbprice($option->priceTax),
            'priceGrossFormatted' => cbprice($option->priceGross),
        ];

        $totals['priceNet'] += $option->priceNet;
        $totals['priceTax'] += $option->priceTax;
        $totals['priceGross'] += $option->priceGross;

        if ($option->taxRate != 0 && $option->priceTax != 0) {
            // Normalize the tax rate to 3 decimals to avoid duplicate entries like 20 and 20.00
            $taxRateKey = number_format((float) $option->taxRate, 3, '.', '');
            $taxes[$taxRateKey] = ($taxes[$taxRateKey] ?? 0) + $option->priceTax;
        }

        $pricing['totalPlusExtras'] = $totals;
        $pricing['taxes'] = $taxes;

    }

    /**
     * Removes a position and what its selections own.
     *
     * @param int|string $positionId
     * @return bool
     */
    public function removePosition($positionId)
    {

        // Before anything is gone: what the line was can still be read
        KenedoObserver::triggerEvent('onConfigboxBeforeCartPositionRemoved', [(int) $positionId]);

        // Discard the configuration: each question releases what its selection owns (the upload type
        // its file), then the selections go from the session and the DB table
        $configuration = ConfigboxConfiguration::getInstance($positionId);
        $configuration->discardSelections();

        // Remove entry in positions table
        $db = KenedoPlatform::getDb();
        $query = 'DELETE FROM `#__cbx_cart_positions` WHERE `id` = '.intval($positionId);
        $db->setQuery($query);
        if (!$db->query()) {
            return false;
        }

        // Reset order and reset cart data
        $this->resetPositionDataCache();

        // Avoid any stale memo-cache problems
        $cartModel = KenedoModel::getModel(ConfigboxModelCart::class);
        $cartModel->forgetMemoizedData();

        return true;

    }

    /**
     * The required questions without a selection.
     *
     * @param int|string|null $pageId Empty for all pages
     * @param int|string|null $positionId Empty for the current one
     * @return array<int, array{id: int, title: string, productId: int, pageId: int, message: string}>
     */
    public function getMissingSelections($pageId = null, $positionId = null)
    {

        $positionId = ($positionId) ? $positionId : $this->getId();

        $configuration = ConfigboxConfiguration::getInstance($positionId);
        $productId = $configuration->getProductId();

        if ($pageId) {
            $questionIds = ConfigboxAssignmentsHelper::getPageQuestionIds((int) $pageId);
        } else {
            $questionIds = ConfigboxAssignmentsHelper::getProductQuestionIds($productId);
        }

        $missingQuestions = [];

        $selections = $configuration->getSelections(false);

        foreach ($questionIds as $questionId) {
            $question = ConfigboxQuestion::getQuestion($questionId);

            if ($question->published && $question->required) {
                if ($question->applies() && !isset($selections[$questionId])) {
                    // A question with answers to pick from asks for one of them; any other for an entry
                    $isChoice = (count($question->answers) != 0 || !empty($question->getChoiceList()));
                    $missingQuestion = [
                        'id' => $question->id,
                        'title' => $question->title,
                        'productId' => $productId,
                        'pageId' => $question->page_id,
                        'message' => $isChoice ? KText::_('MESSAGE_MISSING_ANSWER', 'Please choose an answer.') : KText::_('MESSAGE_MISSING_SELECTION'),
                    ];
                    $missingQuestions[] = $missingQuestion;
                }
            }
            unset($question);
        }

        return $missingQuestions;

    }

    /**
     * @param int|string $positionId
     * @param int|string $qty
     * @return bool
     */
    public function updateQuantity($positionId, $qty)
    {
        return $this->editPosition($positionId, ['quantity' => $qty]);
    }

    /**
     * Changes columns of a position's row.
     *
     * @param int|string $positionId
     * @param array<string, mixed> $array Column => value
     * @return bool Always true
     * @throws Exception When the database refuses it
     */
    public function editPosition($positionId, $array)
    {

        $db = KenedoPlatform::getDb();

        // Finished is what puts a configuration into a cart, a quote or an order
        if (!empty($array['finished'])) {
            $db->setQuery('SELECT `prod_id` FROM `#__cbx_cart_positions` WHERE `id` = '.intval($positionId));
            ConfigboxDraftVisibility::assertReleased((int) $db->loadResult());
        }

        $set = [];
        foreach ($array as $field => $value) {
            $set[] = '`'.$field."` = '".$db->getEscaped($value)."'";
        }
        $set = implode(', ', $set);

        $query = 'UPDATE `#__cbx_cart_positions`';
        $query .= ' SET '.$set.' WHERE `id` = '.intval($positionId);
        $db->setQuery($query);
        $result = $db->query();

        if ($result == false) {
            throw new Exception('Could not edit cart position data. See log files');
        }

        // In the cart: the conversation about this line got that far, whoever pressed the button
        if (!empty($array['finished'])) {
            ConfigboxChatOutcomeHelper::noteInCart((int) $positionId);
        }

        $cartModel = KenedoModel::getModel(ConfigboxModelCart::class);
        $cartModel->forgetMemoizedData();
        $this->forgetMemoizedData();

        if (!empty($array['finished'])) {
            KenedoObserver::triggerEvent('onConfigboxCartPositionFinished', [(int) $positionId]);
        }

        return true;

    }

    /**
     * @param int|string|null $positionId position id to copy
     * @return int|string|false new position id
     *   @deprecated 2.7 Use self::copyPosition instead
     */
    public function copyOrder($positionId = null)
    {
        KLog::logLegacyCall('copyOrder is now called copyPosition');
        return $this->copyPosition($positionId);
    }

    /**
     * @return stdClass|null Basic position data
     *   @deprecated 2.7 Use self::getPosition instead
     */
    public function getOrder()
    {
        KLog::logLegacyCall('getOrder is now called getPosition');
        return $this->getPosition($this->getId());
    }

    /**
     * @return bool $success;
     * @deprecated 2.7 Use self::removePosition instead
     */
    public function removeOrder()
    {
        KLog::logLegacyCall('removeOrder is now called removePosition');
        $positionId = KRequest::getInt('order_id');
        return $this->removePosition($positionId);
    }

    /**
     * @param array<string, mixed> $array array holding new basic position data (key/value like DB field key/value)
     * @return bool $success
     *   @deprecated 2.7 Use self::editPosition instead
     */
    public function editOrder($array)
    {
        KLog::logLegacyCall('editOrder is now called editPosition');
        $positionId = KRequest::getInt('order_id');
        return $this->editPosition($positionId, $array);
    }

    /**
     * @param stdClass $baseData optional position base data to set (will be loaded if not present)
     * @return ConfigboxCartPositionData|null Object holding detailed position data
     *   @deprecated 2.7 Use self::getPositionDetails instead
     */
    public function getOrderDetails($baseData = null)
    {
        KLog::logLegacyCall('getOrderDetails is now called getPositionDetails');
        return $this->getPositionDetails($baseData);
    }

    /**
     * @deprecated 2.7 Use self::createPosition() instead
     * @param int $cartId Cart id
     * @param int $productId Product id
     * @return int $positionId New position id
     */
    public function createOrder($cartId, $productId = null)
    {
        KLog::logLegacyCall('createOrder is now called createPosition');
        return $this->createPosition($cartId, (int) $productId);
    }

    /**
     * @param int $positionId Position id to check
     * @return bool
     * @deprecated 2.7 Use self::userOwnsPosition() instead
     */
    public function userOwnsOrder($positionId)
    {
        KLog::logLegacyCall('userOwnsOrder is now called userOwnsPosition');
        return $this->userOwnsPosition($positionId);
    }

    /**
     * @param bool $bool true for finished, false otherwise
     *   @deprecated 2.7 use self::editPosition(array('finished' => 0 or 1) instead
     * @return void
     */
    public function setFinished($bool)
    {

    }

}

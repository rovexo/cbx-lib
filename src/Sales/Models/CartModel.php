<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Models;

use CbSettings;
use ConfigboxCartData;
use ConfigboxCartPositionData;
use ConfigboxConfigurationCodes;
use ConfigboxCurrencyHelper;
use ConfigboxCustomerGroupHelper;
use ConfigboxDeliveryMethodData;
use ConfigboxDiscountData;
use ConfigboxDiscountSplit;
use ConfigboxGroupData;
use ConfigboxModelCartposition;
use ConfigboxModelOrderrecord;
use ConfigboxModelOrders;
use ConfigboxPaymentmethodData;
use ConfigboxPermissionHelper;
use ConfigboxPrices;
use ConfigboxTaxTreatment;
use ConfigboxUpdateHelper;
use ConfigboxUserData;
use ConfigboxUserHelper;
use Exception;
use KenedoPlatform;
use KSession;
use ObserverOrders;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use stdClass;

use function array_map;
use function array_pop;
use function count;
use function implode;
use function intval;
use function number_format;
use function round;
use function ucfirst;
use function var_export;

#[LegacyName('ConfigboxModelCart')]
class CartModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'cart';

    /**
     * @var int $id ID of the cart to deal with.
     * @deprecated and defunct. If you want the session cart id, use getSessionCartId
     */
    public $id;

    /**
     * @var array<int, stdClass>|null Memo-cache for getCartData()
     * @see getCartData()
     */
    public $cartData;

    /**
     * @var array<int, ConfigboxCartData|null>|null Memo-cache for getCartDetails()
     * @see getCartDetails()
     */
    public $cartDetails;

    /**
     * @deprecated and defunct. If you want the session cart id, use getSessionCartId
     *
     * @return never
     * @throws Exception if used
     */
    public function getId()
    {
        throw new Exception('ConfigboxModelCart::setId is no longer in use. All cart methods take cart id as parameter now.');
    }

    /**
     * @param int $id Cart ID
     * @param bool $remember If true, ID will be stored in session and will be used for auto-determine in later reqs.
     *   @deprecated and defunct All cart methods take cart id now.
     * @return void
     * @throws Exception if used
     */
    public function setId($id = 0, $remember = false)
    {
        if (!empty($id) && $remember == true) {
            KLog::log('ConfigboxModelCart::setId is deprecated. Use ::setSessionCartId instead (takes cart id as parameter)', 'deprecated');
            $this->setSessionCartId($id);
        } else {
            throw new Exception('ConfigboxModelCart::setId is no longer in use. All cart methods take cart id as parameter now.');
        }
    }

    /**
     * Which cart the session works with from now on.
     *
     * @param int|string $id 0 for none
     * @return void
     */
    public function setSessionCartId($id)
    {
        KSession::set('cart_id', $id, 'com_configbox');
    }

    /**
     * The cart the session works with. Never a cart that became a quote or an order
     * (Commerce2FreezeService::markCartClosed(), `cbx_closed_at`): its lines are that document's, so a
     * session still pointing at it is let go of and starts a new cart (0 here - every caller creates one
     * for 0). That holds whatever the order's payment state is: invoice, card, PayPal and a provider's
     * callback all freeze the cart the same way.
     *
     * The classic checkout is not affected by this: its carts are not closed this way, and a cart
     * abandoned at a payment provider is given back by releaseAbandonedCheckout() as before.
     *
     * @return int
     */
    public function getSessionCartId()
    {

        $cartId = KSession::get('cart_id', 0, 'com_configbox');
        $cartId = is_numeric($cartId) ? (int) $cartId : 0;

        if ($cartId && self::isClosedCart($cartId)) {
            KLog::log('The session cart '.$cartId.' became a quote or an order - starting a new one.', 'debug');
            $this->setSessionCartId(0);
            $this->forgetMemoizedData();
            return 0;
        }

        return $cartId;
    }

    /** @var bool[] Memo of isClosedCart(), by cart id - a cart is closed once and stays closed */
    protected static $closedCarts = [];

    /** @var bool Memo of hasClosedAtColumn() once it said yes - the column is only ever added */
    protected static $closedAtColumnExists = false;

    /**
     * Whether the carts table has cbx_closed_at yet (migration 3.8.63). Asking INFORMATION_SCHEMA costs
     * a few milliseconds each time, and the configurator asked it three times per page.
     *
     * @return bool
     */
    public static function hasClosedAtColumn()
    {
        if (self::$closedAtColumnExists == false) {
            self::$closedAtColumnExists = ConfigboxUpdateHelper::tableFieldExists('#__cbx_carts', 'cbx_closed_at');
        }
        return self::$closedAtColumnExists;
    }

    /**
     * Whether a cart became a quote or an order (cbx_closed_at, migration 3.8.63). False where the column
     * is not there yet.
     *
     * @param int $cartId
     * @return bool
     */
    public static function isClosedCart($cartId)
    {

        $cartId = (int) $cartId;

        if (!empty(self::$closedCarts[$cartId])) {
            return true;
        }

        if (self::hasClosedAtColumn() == false) {
            return false;
        }

        $db = KenedoPlatform::getDb();
        $db->setPreparedQuery('SELECT `cbx_closed_at` FROM `#__cbx_carts` WHERE `id` = :id', ['id' => $cartId]);
        $closed = ((string) $db->loadResult() !== '');

        if ($closed) {
            self::$closedCarts[$cartId] = true;
        }

        return $closed;
    }

    /**
     * Creates a new cart record, returns the new cart ID.
     * @return bool|int Cart Id
     * @throws Exception if inserting cart record fails
     */
    public function createCart()
    {

        // Get the user ID
        $userId = ConfigboxUserHelper::getUserId();

        // Get the current date/time
        $time = KenedoTimeHelper::getFormattedOnly('NOW', 'datetime');

        // Insert the cart record
        $db = KenedoPlatform::getDb();
        $query = 'INSERT INTO `#__cbx_carts` SET `user_id` = '. intval($userId).", `created_time` = '".$db->getEscaped($time)."'";
        $db->setQuery($query);
        $success = $db->query();

        if ($success == false) {
            KLog::log('SQL error when inserting cart. Error message was:'.$db->getErrorMsg(), 'error');
            throw new Exception('SQL error when inserting cart');
        } else {
            // Return the new cart ID
            return $db->insertid();
        }

    }

    /**
     * Resets cart data and details cache and drops the cart id session var. Use it if you want subsequent cart actions
     * to be in a new cart.
     *
     * @return void
     */
    public function resetCart()
    {
        $this->forgetMemoizedData();
        $this->setSessionCartId(0);
    }

    /**
     * Resets cart data and details cache, but does not drop the cart id in session or the set ID in model
     * @deprecated Use forgetMemoizedData instead
     *
     * @return void
     */
    public function resetCartDataCache()
    {
        $this->forgetMemoizedData();
    }

    /**
     * Carts are read from the database again when they are asked for next.
     *
     * @return void
     */
    public function forgetMemoizedData()
    {
        $this->cartData = null;
        $this->cartDetails = null;
    }

    /**
     * Give a cart back to its owner after a checkout that was opened and never finished.
     *
     * Opening checkout writes an order record at the 'checked out' status (see the checkout task in
     * controllers/cart.php), and from that moment the cart is not a basket: `editOrder` refuses it,
     * so the cart page hides its edit, remove and copy controls and the chat advisor is handed no
     * cart tools at all. That is correct while checkout is open. It is wrong the moment the visitor
     * is standing on the cart page again.
     *
     * There is a sanctioned way back - checkout's "back to cart" link, which deletes that record
     * (ConfigboxControllerCheckout::backToCart). Every other way back leaves it standing, and there
     * are plenty: the tab closed, the browser's Back button, a bookmark, a session that lapsed, and
     * - by ConfigBox's own design - a cancelled or failed payment, because views/checkoutpspbridge
     * points its cancel and failure URLs straight at this cart view. So the visitor who cancels at
     * the provider lands on a cart they cannot change, with nothing on the page offering to release
     * it. That is the state this method exists to undo.
     *
     * ARRIVING AT THE CART IS THE TRIGGER: being here means checkout is not open. This does what
     * backToCart() does, for the arrivals that never went through it.
     *
     * NARROW ON PURPOSE. Two conditions, not either:
     *
     *  - `goBackToCart`, the declared answer to "may this cart become a basket again?" - the same
     *    permission backToCart() asks before doing the very same thing, so a connector that
     *    renumbers or adds statuses is obeyed here too.
     *  - the record's status is the 'checked out' code specifically, asked of the observer the way
     *    the checkout task asks for it rather than hardcoded. `goBackToCart` alone also passes a
     *    Saved order (8), and deleting one of those would destroy something the customer chose to
     *    keep. backToCart() may do that because a human clicked; an automatic release may not.
     *    Saved orders and sent quotations are editable anyway, so there is nothing to release.
     *
     * @param int $cartId
     * @return bool Whether a record was dropped - i.e. whether the caller's cart details are stale
     */
    public function releaseAbandonedCheckout($cartId)
    {

        $cartId = (int) $cartId;

        if (!$cartId) {
            return false;
        }

        $checkedOutStatus = KenedoObserver::triggerEvent('onConfigBoxGetStatusCodeForType', ['checked out'], true);

        // No connector claims the type - then nothing here knows what an unfinished checkout looks
        // like, and guessing would be worse than leaving the cart as it is.
        if (!is_numeric($checkedOutStatus)) {
            return false;
        }

        $cartDetails = $this->getCartDetails($cartId);

        if (!$cartDetails || ConfigboxPermissionHelper::isPermittedAction('goBackToCart', $cartDetails) == false) {
            return false;
        }

        // A visitor with no ConfigBox user of their own can own nothing, and must not be handed a
        // record whose owner is also 0 by a loose comparison further down.
        $userId = (int) ConfigboxUserHelper::getUserId();

        if (!$userId) {
            return false;
        }

        // THE STATUS COLUMN, NOT getOrderRecord(). That method hydrates a whole order - addresses,
        // group data, currencies, positions, tax per position - and a record that only ever got as
        // far as an opened checkout has none of that, so loading one throws rather than answering.
        // Reading the two columns this decision needs also keeps an ordinary cart render to a single
        // indexed query.
        $db = KenedoPlatform::getDb();

        $db->setPreparedQuery(
            'SELECT `id`, `user_id` FROM `#__cbx_classic_order_records`
			WHERE `cart_id` = :cartId AND `status` = :status',
            ['cartId' => $cartId, 'status' => (int) $checkedOutStatus]
        );

        $records = (array) $db->loadObjectList();

        if (!$records) {
            return false;
        }

        $orderModel = KenedoModel::getModel(ConfigboxModelOrderrecord::class);
        $adminOrderModel = KenedoModel::getModel(ConfigboxModelOrders::class);

        $dropped = [];

        foreach ($records as $record) {

            // These rows were found FROM THE CART ID - this request never named one - so ownership is
            // established here rather than assumed.
            if ((int) $record->user_id !== $userId) {
                continue;
            }

            $adminOrderModel->delete([(int) $record->id]);
            $orderModel->unsetOrderRecord((int) $record->id);
            $orderModel->forgetSessionOrder((int) $record->id);

            $dropped[] = (int) $record->id;

        }

        if (!$dropped) {
            return false;
        }

        // The status a cart reports is read straight off that record (ObserverOrders::
        // onConfigBoxGetStatus), so everything memoized from it is now wrong.
        $this->forgetMemoizedData();

        KLog::log('Released cart "'.$cartId.'" from an unfinished checkout. Dropped order record(s) "'.implode(', ', $dropped).'".', 'debug');

        return true;

    }

    /**
     * Checks if given cart ID belongs to given user ID
     *
     * Says no to anything it cannot positively match - a cart that does not exist, a cart with no
     * user, and a caller with no user. See ConfigboxModelCartposition::userOwnsPosition() for the
     * `NULL == 0` trap this avoids; the same one applies here.
     *
     * @param int $cartId
     * @param int|null $userId NULL for current user ID
     * @return bool
     */
    public function cartBelongsToUser($cartId, $userId = null)
    {

        if ($userId == null) {
            $userId = ConfigboxUserHelper::getUserId();
        }

        $db = KenedoPlatform::getDb();
        $query = 'SELECT `user_id` FROM `#__cbx_carts` WHERE `id` = '.intval($cartId);
        $db->setQuery($query);
        $cartUserId = $db->loadResult();

        KLog::log('Comparing user id for cart id "'.$cartId.'": User id is "'.$userId.'", cart user id is "'.$cartUserId.'".', 'debug');

        if ($cartUserId === null || (int) $cartUserId === 0 || (int) $userId === 0) {
            return false;
        }

        return ((int) $cartUserId === (int) $userId);
    }

    /**
     * Tells if given cart ID exists
     * @param int $cartId
     * @return bool
     */
    public function cartExists($cartId)
    {
        $db = KenedoPlatform::getDb();
        $query = 'SELECT `id` FROM `#__cbx_carts` WHERE `id` = '.intval($cartId);
        $db->setQuery($query);
        $result = $db->loadResult();
        return ($result == $cartId);
    }

    /**
     * Returns raw cart data from DB. Expects setId() with a proper id set first.
     *
     * @param int $cartId
     * @return stdClass|null Cart data
     * @throws Exception if no cart id was set
     */
    public function getCartData($cartId = null)
    {

        if (empty($cartId)) {

            $cartId = $this->getSessionCartId();

            if (!$cartId) {
                KLog::log('getCartData() called without a ID. Set ID was "'.var_export($cartId, true).'"', 'error');
                KLog::log('Trace "'.(new Exception())->getTraceAsString().'"', 'error');
                throw new Exception('getCartData() called without a ID. use setId first.');
            }

        }

        if (empty($this->cartData[$cartId])) {

            $db = KenedoPlatform::getDb();
            $query = 'SELECT * FROM `#__cbx_carts` WHERE `id` = '.intval($cartId);
            $db->setQuery($query);
            $cartData = $db->loadObject();

            if ($cartData) {
                $this->cartData[$cartId] = $cartData;
                KenedoObserver::triggerEvent('onConfigBoxGetCbOrderId', [&$this->cartData[$cartId]]);
                KenedoObserver::triggerEvent('onConfigBoxGetStatus', [&$this->cartData[$cartId]]);
            } else {
                KLog::log('Could not get cart object, id requested was "'.$cartId.'", query was "'.$db->getQuery().'"', 'error', KText::_('A system error occured.'));
            }

        }

        return $this->cartData[$cartId] ?? null;
    }

    /**
     * @param int $cartId
     * @return null|ConfigboxCartData
     * @throws Exception If no $cartId provided (and none found in session data)
     */
    public function getCartDetails($cartId = null)
    {

        if (empty($cartId)) {

            $cartId = $this->getSessionCartId();

            if (!$cartId) {
                KLog::log('getCartData() called without a ID. Set ID was "'.var_export($cartId, true).'"', 'error');
                throw new Exception('getCartData() called without a ID. use setId first.');
            }

        }

        if (empty($this->cartDetails[$cartId])) {

            // Set the basic cart data
            // By reference: what asks for this cart meanwhile gets it as far as it is, and an observer may put
            // another object in its place
            /** @var ConfigboxCartData|null $cart */
            $cart = $this->getCartData($cartId);
            $this->cartDetails[$cartId] = &$cart;

            if (!$cart) {
                return null;
            }

            // Get the user record
            /** @var ConfigboxUserData $user Without a record it is an empty one, never null */
            $user = ConfigboxUserHelper::getUser($cart->user_id, true, true);
            $cart->userInfo = $user;

            // Set the group data
            /** @var ConfigboxGroupData $group */
            $group = ConfigboxUserHelper::getGroupData($cart->userInfo->group_id);
            $cart->groupData = $group;

            // How the customer is taxed (ConfigboxTaxTreatment: domestic, intra-EU supply, export ...) and,
            // from it, whether the order is VAT free (careful, does not mean all products have zero tax rate,
            // means that the order is VAT free because of the EU VAT rules or the country settings)
            /** @var stdClass $taxTreatment */
            $taxTreatment = ConfigboxTaxTreatment::forCustomer($cart->userInfo);
            $cart->taxTreatment = $taxTreatment;
            $cart->isVatFree = $taxTreatment->exempt;

            // Add position details to cart details
            $this->addPositionDetails($cart);

            // With the host's own product price where it keeps one (Magento) - before the discount: the
            // customer group's discount is on the whole line, and the whole line counts towards its tier
            /** @var ConfigboxCartPositionData[] $positions */
            $positions = array_map(['ConfigboxPrices', 'withHostProductPrice'], $cart->positions);
            $cart->positions = $positions;

            // Update all unreduced totals
            $this->updateUnreducedTotals($cart);

            // Trigger event for before processing discount
            KenedoObserver::triggerEvent('onConfigBoxCartProcessingBeforeDiscounts', [&$cart]);

            // Get the discount object
            /** @var ConfigboxDiscountData $discount */
            $discount = ConfigboxCustomerGroupHelper::getDiscount($cart->groupData, $cart->baseTotalUnreducedNet);
            /** @var ConfigboxDiscountData $discountRecurring */
            $discountRecurring = ConfigboxCustomerGroupHelper::getDiscountRecurring($cart->groupData, $cart->baseTotalUnreducedRecurringNet);
            $cart->discount = $discount;
            $cart->discountRecurring = $discountRecurring;

            // Apply the discount to all positions
            $this->applyDiscountToPositions($cart);

            // Update totals
            $this->updateTotalsExceptUnreduced($cart);

            // Trigger event
            KenedoObserver::triggerEvent('onConfigBoxCartProcessingAfterPositions', [&$cart]);

            // Add each line's configuration code
            ConfigboxConfigurationCodes::applyToCart($cart);

            // Set price labels (used in price overview) and flags about having recurring pricing etc.
            $this->addLabelsAndFlags($cart);

            // Add delivery and payment info info
            $this->addDeliveryAndPayment($cart);

            // Add array with taxes grouped by tax rate and price type
            $this->addGroupedTaxes($cart);

            // Append currency prices to all cart prices
            ConfigboxCurrencyHelper::appendCurrencyPrices($cart);

            // In another currency, the taxes from the converted nets - as the order will have them
            /** @var ConfigboxCartData $cart */
            $this->taxConvertedAmounts($cart);

        }

        return $this->cartDetails[$cartId] ?? null;

    }

    /**
     * Method used by getCartDetails to add all position details to the cart details
     *
     * This is just a way to make getCartDetails more readable, better don't use it for any other purpose
     *
     * @param ConfigboxCartData $cartDetails
     * @return void
     */
    protected function addPositionDetails($cartDetails)
    {

        // Get the basic position data for all finished positions
        // What is finished? Flag that tells if the configuration was finished. Each configuration adds a position flagged as unfinished, get's finished when clicking the finish
        // Configuration button (see base controller ->finishConfiguration() for reference)
        $db = KenedoPlatform::getDb();
        $query = 'SELECT * FROM `#__cbx_cart_positions` WHERE `cart_id` = '.intval($cartDetails->id). " AND `finished` = '1'";
        $db->setQuery($query);
        $basicPositionData = $db->loadObjectList('id');

        // Init the cart positions array
        $cartDetails->positions = [];

        // Load all position details from basic data (why? because we save a bunch of queries for single positions in getPositionDetails this way)
        if ($basicPositionData) {

            // Get the position details position model
            $positionModel = KenedoModel::getModel(ConfigboxModelCartposition::class);

            // Overrides may still set the position id with the remember option, so remember the old one and restore it afterwards
            $positionIdBefore = $positionModel->getId();

            foreach ($basicPositionData as $positionId => $basicPosition) {

                // Set the position id
                $positionModel->setId($positionId, false);

                // Replace the basic data with detail data
                /** @var ConfigboxCartPositionData $position It has its base data, so it is never null */
                $position = $positionModel->getPositionDetails($basicPosition);
                $cartDetails->positions[$positionId] = $position;

            }

            // Restore the position id like it was before scanning through the positions
            if ($positionIdBefore !== null && $positionIdBefore != $positionModel->getId()) {
                $positionModel->setId($positionIdBefore);
            }

        }
    }

    /**
     * Method used by getCartDetails to update the unreduced totals (see updateTotalsExceptUnreduced() for reference)
     *
     * This is just a way to make getCartDetails more readable, better don't use it for any other purpose
     *
     * @param ConfigboxCartData $cartDetails
     * @return void
     */
    protected function updateUnreducedTotals($cartDetails)
    {

        // These 3 blocks are added to the cart details:

        // Unreduced cart total - one-time
        $cartDetails->baseTotalUnreducedNet 	= 0;
        $cartDetails->baseTotalUnreducedGross 	= 0;
        $cartDetails->baseTotalUnreducedTax		= 0;

        // Unreduced cart total - recurring
        $cartDetails->baseTotalUnreducedRecurringNet 	= 0;
        $cartDetails->baseTotalUnreducedRecurringGross 	= 0;
        $cartDetails->baseTotalUnreducedRecurringTax 	= 0;

        // Total cart weight
        $cartDetails->weight = 0;

        foreach ($cartDetails->positions as $position) {

            $cartDetails->baseTotalUnreducedNet 	+= $position->baseTotalUnreducedNet;
            $cartDetails->baseTotalUnreducedGross 	+= $position->baseTotalUnreducedGross;
            $cartDetails->baseTotalUnreducedTax 	+= $position->baseTotalUnreducedTax;

            $cartDetails->baseTotalUnreducedRecurringNet 	+= $position->baseTotalUnreducedRecurringNet;
            $cartDetails->baseTotalUnreducedRecurringGross 	+= $position->baseTotalUnreducedRecurringGross;
            $cartDetails->baseTotalUnreducedRecurringTax 	+= $position->baseTotalUnreducedRecurringTax;

            // A position's weight is that of one piece
            $cartDetails->weight += (float) $position->weight * max(1, (int) $position->quantity);

        }

    }

    /**
     * Method used by getCartDetails to set the discount amounts and the reduced prices for all positions
     * Does NOT alter the totals for the cart
     * This is just a way to make getCartDetails more readable, better don't use it for any other purpose
     *
     * @param ConfigboxCartData $cartDetails
     * @return void
     */
    protected function applyDiscountToPositions($cartDetails)
    {

        // What each position's share of the discount is: split by tax rate first (each rate's share of the
        // net total), then within a rate by each position's net - rounded to the cent, with the remainder
        // on the largest share, so the shares add up to the discount exactly (ConfigboxDiscountSplit).
        $shares = $this->getDiscountShares($cartDetails, $cartDetails->discount, 'baseTotalUnreducedNet', false);
        $sharesRecurring = $this->getDiscountShares($cartDetails, $cartDetails->discountRecurring, 'baseTotalUnreducedRecurringNet', true);

        foreach ($cartDetails->positions as $positionKey => $position) {

            // These four blocks are added to each position:

            // Amount of discount for one-time price (negative numbers)
            $position->baseTotalDiscountNet = 0;
            $position->baseTotalDiscountTax = 0;
            $position->baseTotalDiscountGross = 0;

            // Amount of discount for recurring price (negative numbers)
            $position->baseTotalDiscountRecurringNet = 0;
            $position->baseTotalDiscountRecurringTax = 0;
            $position->baseTotalDiscountRecurringGross = 0;

            // Reduced position price - one-time
            $position->baseTotalReducedNet = 0;
            $position->baseTotalReducedTax = 0;
            $position->baseTotalReducedGross = 0;

            // Reduced position price - recurring
            $position->baseTotalReducedRecurringNet = 0;
            $position->baseTotalReducedRecurringTax = 0;
            $position->baseTotalReducedRecurringGross = 0;

            // The position's share of the regular and the recurring discount (negative values)
            if (isset($shares[$positionKey])) {
                $position->baseTotalDiscountNet = $shares[$positionKey]['net'];
                $position->baseTotalDiscountTax = $shares[$positionKey]['tax'];
            }

            // Made from the host shop's cart, where the discount is worked out already (setHostLines())
            if (isset($position->hostDiscountNet)) {
                $position->baseTotalDiscountNet = $position->hostDiscountNet;
                $position->baseTotalDiscountTax = ($position->baseTotalUnreducedNet != 0) ? $position->baseTotalUnreducedTax * $position->baseTotalDiscountNet / $position->baseTotalUnreducedNet : 0;
            }
            $position->baseTotalDiscountGross = $position->baseTotalDiscountNet + $position->baseTotalDiscountTax;

            if (isset($sharesRecurring[$positionKey])) {
                $position->baseTotalDiscountRecurringNet = $sharesRecurring[$positionKey]['net'];
                $position->baseTotalDiscountRecurringTax = $sharesRecurring[$positionKey]['tax'];
            }
            $position->baseTotalDiscountRecurringGross = $position->baseTotalDiscountRecurringNet + $position->baseTotalDiscountRecurringTax;

            // Add reduced totals to position - regular
            $position->baseTotalReducedNet 		= $position->baseTotalUnreducedNet 		+ $position->baseTotalDiscountNet;
            $position->baseTotalReducedTax 		= $position->baseTotalUnreducedTax 		+ $position->baseTotalDiscountTax;
            $position->baseTotalReducedGross 	= $position->baseTotalUnreducedGross 	+ $position->baseTotalDiscountGross;

            // Add reduced totals to position - recurring
            $position->baseTotalReducedRecurringNet 	= $position->baseTotalUnreducedRecurringNet 	+ $position->baseTotalDiscountRecurringNet;
            $position->baseTotalReducedRecurringTax 	= $position->baseTotalUnreducedRecurringTax 	+ $position->baseTotalDiscountRecurringTax;
            $position->baseTotalReducedRecurringGross 	= $position->baseTotalUnreducedRecurringGross 	+ $position->baseTotalDiscountRecurringGross;

            // Set the currency prices
            ConfigboxCurrencyHelper::appendCurrencyPrices($position);

        }

    }

    /**
     * Each position's share of the cart's discount, net and tax (negative amounts; ConfigboxDiscountSplit::
     * overLines()): the shares are cents and add up to the discount exactly - an amount discount of 40 is 40.00, not
     * 39.99 or 40.01 - and the tax of each rate is the tax of its reduced net.
     *
     * @param ConfigboxCartData $cartDetails
     * @param ConfigboxDiscountData $discount ConfigboxCustomerGroupHelper::getDiscount() (or ...Recurring())
     * @param string            $netField  baseTotalUnreducedNet | baseTotalUnreducedRecurringNet
     * @param bool              $recurring
     * @return array<int|string, array{net: float, tax: float}>
     */
    protected function getDiscountShares($cartDetails, $discount, $netField, $recurring)
    {

        if (empty($discount->level)) {
            return [];
        }

        $taxField = $recurring ? 'baseTotalUnreducedRecurringTax' : 'baseTotalUnreducedTax';

        // The discount on the whole cart, at full precision (a percentage of each position adds up to
        // the percentage of the total).
        $total = 0.0;
        $lines = [];

        foreach ($cartDetails->positions as $positionKey => $position) {
            $net = (float) $position->$netField;
            $lines[$positionKey] = ['net' => $net, 'tax' => (float) $position->$taxField, 'rate' => $this->getPositionRateKey($position, $recurring)];
            if ($discount->type != 'amount') {
                $total += $net / 100 * $discount->percentage;
            }
        }

        if ($discount->type == 'amount') {
            $total = (float) $discount->amount;
        }

        /** @var array<int|string, array{net: float, tax: float}> $shares */
        $shares = ConfigboxDiscountSplit::overLines($total, $lines);

        return $shares;
    }

    /**
     * The tax rate a position is taxed at, as a grouping key: the product's rate, or - where the
     * position does not carry one - what its tax and net say.
     *
     * @param ConfigboxCartPositionData $position
     * @param bool   $recurring
     * @return string
     */
    protected function getPositionRateKey($position, $recurring)
    {

        $field = $recurring ? 'taxRateRecurring' : 'taxRate';

        $rate = $position->productData->$field ?? null;

        if ($rate !== null && $rate !== '') {
            return ConfigboxDiscountSplit::rateKey($rate);
        }

        $net = (float) ($recurring ? $position->baseTotalUnreducedRecurringNet : $position->baseTotalUnreducedNet);
        $tax = (float) ($recurring ? $position->baseTotalUnreducedRecurringTax : $position->baseTotalUnreducedTax);

        return ConfigboxDiscountSplit::rateKey(($net != 0.0) ? $tax / $net * 100 : 0);
    }

    /**
     * Method used by getCartDetails to update all totals
     * This is just a way to make getCartDetails more readable, better don't use it for any other purpose
     *
     * @param ConfigboxCartData $cartDetails
     * @return void
     */
    protected function updateTotalsExceptUnreduced($cartDetails)
    {

        // These 4 blocks are added to the cart details

        // Cart total discount one-time (negative number)
        $cartDetails->baseTotalDiscountNet 		= 0;
        $cartDetails->baseTotalDiscountTax 		= 0;
        $cartDetails->baseTotalDiscountGross 	= 0;

        // Cart total discount recurring (negative number)
        $cartDetails->baseTotalDiscountRecurringNet 	= 0;
        $cartDetails->baseTotalDiscountRecurringTax 	= 0;
        $cartDetails->baseTotalDiscountRecurringGross 	= 0;

        // Cart total reduced price
        $cartDetails->baseTotalNet				= 0;
        $cartDetails->baseTotalTax				= 0;
        $cartDetails->baseTotalGross			= 0;

        // Cart total reduced price
        $cartDetails->baseTotalRecurringNet		= 0;
        $cartDetails->baseTotalRecurringTax		= 0;
        $cartDetails->baseTotalRecurringGross	= 0;

        foreach ($cartDetails->positions as $position) {

            // Cart Discount Total
            $cartDetails->baseTotalDiscountNet 		+= $position->baseTotalDiscountNet;
            $cartDetails->baseTotalDiscountTax 		+= $position->baseTotalDiscountTax;
            $cartDetails->baseTotalDiscountGross 	+= $position->baseTotalDiscountGross;

            // Cart Discount Recurring
            $cartDetails->baseTotalDiscountRecurringNet 	+= $position->baseTotalDiscountRecurringNet;
            $cartDetails->baseTotalDiscountRecurringTax 	+= $position->baseTotalDiscountRecurringTax;
            $cartDetails->baseTotalDiscountRecurringGross 	+= $position->baseTotalDiscountRecurringGross;

            // Cart Reduced Total
            $cartDetails->baseTotalNet		+= round((float) $position->baseTotalReducedNet, 2);
            $cartDetails->baseTotalTax		+= round((float) $position->baseTotalReducedTax, 2);
            $cartDetails->baseTotalGross	+= round((float) $position->baseTotalReducedGross, 2);

            // Cart Reduced Recurring
            $cartDetails->baseTotalRecurringNet		+= round((float) $position->baseTotalReducedRecurringNet, 2);
            $cartDetails->baseTotalRecurringTax		+= round((float) $position->baseTotalReducedRecurringTax, 2);
            $cartDetails->baseTotalRecurringGross	+= round((float) $position->baseTotalReducedRecurringGross, 2);

        }

        ConfigboxCurrencyHelper::appendCurrencyPrices($cartDetails);

    }

    /**
     * Adds the objects payment and delivery to the cartDetails object.
     *
     * This is just a helper method for getCartDetails, better don't use it for any other purpose
     *
     * @param ConfigboxCartData $cartDetails
     * @return void
     * @see ObserverOrders::onConfigboxGetDeliveryOptions, ObserverOrders::onConfigboxGetPaymentOptions
     */
    protected function addDeliveryAndPayment($cartDetails)
    {

        if (!empty($cartDetails->deliveryAndPaymentAdded)) {
            return;
        }

        // These are the variables set in this method
        $cartDetails->payment = null;
        $cartDetails->delivery = null;
        $cartDetails->deliveryAndPaymentAdded = true;

        // No positions, no payment/delivery
        if (count($cartDetails->positions) == 0) {
            return;
        }

        $db = KenedoPlatform::getDb();
        $query = '
		SELECT `delivery_id`, `payment_id` 
		FROM `#__cbx_classic_order_records` 
		WHERE `cart_id` = '.intval($cartDetails->id).'
		ORDER BY `id` DESC
		LIMIT 1
		';
        $db->setQuery($query);
        $orderRecordData = $db->loadAssoc();

        if (CbSettings::getInstance()->get('disable_delivery') == 0) {
            // Get possible delivery methods for the cart contents
            /** @var ConfigboxDeliveryMethodData[] $deliveryOptions */
            $deliveryOptions = (array) KenedoObserver::triggerEvent('onConfigboxGetDeliveryOptions', [$cartDetails->id, $cartDetails->userInfo, $cartDetails->weight, []], true);

            // If preferredDeliveryId is set, prepare the right one to be the chosen one
            if (!empty($cartDetails->preferredDeliveryId)) {
                foreach ($deliveryOptions as $deliveryOption) {
                    if ($cartDetails->preferredDeliveryId == $deliveryOption->id) {
                        $cartDetails->delivery = $deliveryOption;
                        break;
                    }
                }
            } elseif (!empty($orderRecordData['delivery_id'])) {
                foreach ($deliveryOptions as $deliveryOption) {
                    if ($orderRecordData['delivery_id'] == $deliveryOption->id) {
                        $cartDetails->delivery = $deliveryOption;
                        break;
                    }
                }
            }

            // If preferred delivery id was no option, then go for the first one (which is the cheapest since the array items
            // are sorted by price)
            if (empty($cartDetails->delivery) && !empty($deliveryOptions[0])) {
                $cartDetails->delivery = $deliveryOptions[0];
            }

        }

        // Now for payment method

        // Get the amount to be paid for getting payment options
        if ($cartDetails->isVatFree) {
            $basePaymentAmount = $cartDetails->baseTotalNet + (($cartDetails->delivery) ? $cartDetails->delivery->basePriceNet : 0);
        } else {
            $basePaymentAmount = $cartDetails->baseTotalGross + (($cartDetails->delivery) ? $cartDetails->delivery->basePriceGross : 0);
        }

        // Get all possible payment methods
        /** @var ConfigboxPaymentmethodData[] $paymentOptions */
        $paymentOptions = (array) KenedoObserver::triggerEvent('onConfigboxGetPaymentOptions', [$cartDetails->userInfo, $basePaymentAmount], true);

        // If preferredPaymentId is set, use it
        if (!empty($cartDetails->preferredPaymentId)) {
            foreach ($paymentOptions as $paymentOption) {
                if ($paymentOption->id == $cartDetails->preferredPaymentId) {
                    $cartDetails->payment = $paymentOption;
                    unset($paymentOption);
                    break;
                }
            }
        } elseif (!empty($orderRecordData['payment_id'])) {
            foreach ($paymentOptions as $paymentOption) {
                if ($paymentOption->id == $orderRecordData['payment_id']) {
                    $cartDetails->payment = $paymentOption;
                    unset($paymentOption);
                    break;
                }
            }
        }
        // Otherwise get the first one (which is the cheapest)
        elseif (!empty($paymentOptions)) {
            $cartDetails->payment = $paymentOptions[0];
        }

    }

    /**
     * Adds usesRecurring, labelRegular and labelRecurring to the cartDetails object. Price labels (e.g. 'setup price',
     * 'monthly service fee') can be chosen for each product. This method looks if we can use product specific labels
     * for the cart overview.
     *
     * This is just a helper method for getCartDetails, better don't use it for any other purpose
     *
     * @param ConfigboxCartData $cartDetails
     * @return void
     */
    protected function addLabelsAndFlags($cartDetails)
    {

        // These 3 variables are set in this method:

        // Indicates if cart got recurring pricing
        $cartDetails->usesRecurring = false;

        // Init price label (may get overwritten later in this method)
        $cartDetails->labelRegular = KText::_('Price');
        $cartDetails->labelRecurring = KText::_('Recurring Price');

        $labels = [
            'regular' => [],
            'recurring' => [],
        ];

        foreach ($cartDetails->positions as $position) {

            // Set flag for if cart uses recurring prices
            if ($position->usesRecurring == true) {
                $cartDetails->usesRecurring = true;
            }

            // Collect all unique price labels, used later on to see how many different labels we deal with
            $labels['regular'][$position->productData->priceLabel] = $position->productData->priceLabel;
            $labels['recurring'][$position->productData->priceLabelRecurring] = $position->productData->priceLabelRecurring;

        }

        // If we got a single price label for regular, use it for the price overview label
        if (count($labels['regular']) == 1) {
            $cartDetails->labelRegular = array_pop($labels['regular']);
        }

        // If we got a single price label for recurring, use it for the price overview label
        if (count($labels['recurring']) == 1) {
            $cartDetails->labelRecurring = array_pop($labels['recurring']);
        }

    }

    /**
     * Adds a taxes array to the cart details. Contains tax amounts grouped by tax rate (each got the tax amount for
     * regular and recurring).
     *
     * This is just a helper method for getCartDetails, better don't use it for any other purpose.
     *
     * @param ConfigboxCartData $cartDetails
     * @return void
     */
    protected function addGroupedTaxes($cartDetails)
    {

        $taxes = [];

        // Add taxes for positions
        foreach ($cartDetails->positions as $position) {

            // Tax rate for one-time pricing
            $taxRate = number_format((float) $position->productData->taxRate, 2, '.', '');

            // (float): the string "0.00" is true in PHP
            if ((float) $taxRate) {
                // Prime if not there
                if (!isset($taxes[$taxRate]['regular'])) {
                    $taxes[$taxRate]['regular'] = 0;
                }
                // Add the tax amount
                $taxes[$taxRate]['regular'] += $position->totalReducedTax;
            }

            // Tax rate for recurring pricing - keyed like the one-time rate: strval() made "19" next to
            // number_format()'s "19.00", and the cart showed "Plus 19% tax" twice, the second at 0.00
            $taxRateRecurring = number_format((float) $position->productData->taxRateRecurring, 2, '.', '');

            if ((float) $taxRateRecurring) {
                // Prime if not there
                if (!isset($taxes[$taxRateRecurring]['recurring'])) {
                    $taxes[$taxRateRecurring]['recurring'] = 0;
                }
                // Add the tax amount
                $taxes[$taxRateRecurring]['recurring'] 	+= $position->totalReducedRecurringTax;

            }

        }

        // Add taxes for delivery
        if ($cartDetails->delivery && $cartDetails->delivery->taxRate != 0) {
            // Numeric keys gave us some trouble, string works fine
            $taxRate = number_format((float) $cartDetails->delivery->taxRate, 2, '.', '');
            // Prime if not there yet
            if (!isset($taxes[$taxRate]['regular'])) {
                $taxes[$taxRate]['regular'] = 0;
            }
            // Add the delivery tax
            $taxes[$taxRate]['regular'] += $cartDetails->delivery->priceTax;
        }

        // Add taxes for payment
        if ($cartDetails->payment && $cartDetails->payment->taxRate != 0) {
            // Numeric keys gave us some trouble, string works fine
            $taxRate = number_format((float) $cartDetails->payment->taxRate, 2, '.', '');

            // Prime if not there yet
            if (!isset($taxes[$taxRate]['regular'])) {
                $taxes[$taxRate]['regular'] = 0;
            }
            // Add the payment tax
            $taxes[$taxRate]['regular'] += $cartDetails->payment->priceTax;
        }

        // Make sure each sub array has a value for convenience
        foreach ($taxes as &$tax) {
            if (!isset($tax['regular'])) {
                $tax['regular'] = 0;
            }
            if (!isset($tax['recurring'])) {
                $tax['recurring'] = 0;
            }
        }

        // Put the data in the cart details
        $cartDetails->taxes = $taxes;

    }

    /**
     * In a currency other than the base one, works the converted amounts' taxes out from the converted nets, line by
     * line, and adds the cart's totals up from those lines - what an order in that currency will say
     * (ConfigboxDocumentCurrency::scaleLines(), Commerce2FreezeService::figuresIn()). appendCurrencyPrices() converts
     * every amount on its own, and a converted, rounded tax comes out a cent off: at two for one euro 2 x 156.65 is
     * 313.30, while 19 % of 1648.98 is 313.31. Only the amounts in the customer's currency change; the base ones stay.
     *
     * @param ConfigboxCartData $cartDetails getCartDetails()'s cart, after appendCurrencyPrices()
     * @return void
     */
    protected function taxConvertedAmounts($cartDetails)
    {

        if ((float) ConfigboxCurrencyHelper::getCurrency()->multiplicator == 1.0 || empty($cartDetails->positions)) {
            return;
        }

        $sums = [];

        foreach ($cartDetails->positions as $position) {

            $rates = [
                '' => (float) (isset($position->productData->taxRate) ? $position->productData->taxRate : 0),
                'Recurring' => (float) (isset($position->productData->taxRateRecurring) ? $position->productData->taxRateRecurring : 0),
            ];
            $taxClasses = [
                '' => ConfigboxPrices::getProductTaxClassId($position->productData->id),
                'Recurring' => ConfigboxPrices::getProductTaxClassIdRecurring($position->productData->id),
            ];

            foreach ($rates as $kind => $rate) {

                foreach (['Unreduced', 'Reduced'] as $stage) {
                    $net = 'total'.$stage.$kind.'Net';
                    $tax = 'total'.$stage.$kind.'Tax';
                    $gross = 'total'.$stage.$kind.'Gross';
                    if (!isset($position->$net) || !isset($position->{'base'.ucfirst($tax)})) {
                        continue;
                    }
                    // A line without tax (or a rate of none) keeps its amounts
                    if ((float) $position->{'base'.ucfirst($tax)} != 0.0 && $rate != 0.0) {
                        // A rate of several taxes (GST + PST): each on its own (ConfigboxPrices::getLineTax())
                        $position->$tax = ConfigboxPrices::getLineTax((float) $position->$net, (int) $taxClasses[$kind], $rate, $position->productData->id);
                        $position->$gross = $position->$net + $position->$tax;
                    }
                    $sums[$stage.$kind] = (isset($sums[$stage.$kind]) ? $sums[$stage.$kind] : 0.0) + $position->$tax;
                }

                // The discount is the difference between the two
                $discountTax = 'totalDiscount'.$kind.'Tax';
                if (isset($position->totalReducedTax) && isset($position->$discountTax)) {
                    $position->$discountTax = $position->{'totalReduced'.$kind.'Tax'} - $position->{'totalUnreduced'.$kind.'Tax'};
                    $position->{'totalDiscount'.$kind.'Gross'} = $position->{'totalDiscount'.$kind.'Net'} + $position->$discountTax;
                }
            }
        }

        // The cart's totals: the lines' taxes added up, gross = net + tax
        $totals = [
            'totalUnreduced' => 'Unreduced', 'totalUnreducedRecurring' => 'UnreducedRecurring',
            'total' => 'Reduced', 'totalRecurring' => 'ReducedRecurring',
        ];
        foreach ($totals as $prefix => $key) {
            if (isset($sums[$key]) && isset($cartDetails->{$prefix.'Net'})) {
                $cartDetails->{$prefix.'Tax'} = round($sums[$key], 2);
                $cartDetails->{$prefix.'Gross'} = $cartDetails->{$prefix.'Net'} + $cartDetails->{$prefix.'Tax'};
            }
        }
        foreach (['', 'Recurring'] as $kind) {
            if (isset($cartDetails->{'totalDiscount'.$kind.'Net'})) {
                $cartDetails->{'totalDiscount'.$kind.'Tax'} = $cartDetails->{'total'.$kind.'Tax'} - $cartDetails->{'totalUnreduced'.$kind.'Tax'};
                $cartDetails->{'totalDiscount'.$kind.'Gross'} = $cartDetails->{'totalDiscount'.$kind.'Net'} + $cartDetails->{'totalDiscount'.$kind.'Tax'};
            }
        }

        // The tax rows the page prints, from the corrected lines
        $this->addGroupedTaxes($cartDetails);
    }

    /**
     * Legacy method, removed in 2.7 or 3.0
     *
     *  @deprecated  2.7  Use self::getCartDetails instead.
     *
     * @return ConfigboxCartData|null
     */
    public function getGrandOrderDetails()
    {
        KLog::logLegacyCall('Do not call getGrandOrderDetails, call getCartDetails() instead.');
        $cartId = $this->getSessionCartId();
        return $this->getCartDetails($cartId);
    }

    /**
     * Use self::createCart instead.
     *
     * @deprecated  2.7  Use self::createCart instead.
     *
     * @return bool|int Cart Id
     */
    public function createGrandOrder()
    {
        KLog::logLegacyCall('Do not call createGrandOrder, call createCart() instead.');
        return $this->createCart();
    }

    /**
     * Use self::cartBelongsToCurrentUser instead.
     *
     * @param int $cartId Cart id
     * @return bool
     * @deprecated  2.7  Use self::cartBelongsToCurrentUser instead.
     */
    public function userOwnsGrandOrder($cartId)
    {
        KLog::logLegacyCall('Do not call userOwnsGrandOrder, call cartBelongsToCurrentUser() instead.');
        return $this->cartBelongsToUser($cartId);
    }

    /**
     * No use anymore, remove if you got a call on it
     *
     * @deprecated  2.7  No use anymore
     *
     * @return void
     */
    public function setUserId()
    {
        KLog::logLegacyCall('Do not call setUserId anymore, has no use. If you need to set the cart id on cart of different users, use setIdForced instead.');
    }

    /**
     * Use self::resetCart instead.
     *
     * @deprecated  2.7  Use self::resetCart instead.
     *
     * @return void
     */
    public function resetGrandOrder()
    {
        KLog::logLegacyCall('Do not call resetGrandOrder, call resetCart() instead.');
        $this->resetCart();
    }

    /**
     * Use self::resetCartData instead.
     *
     * @deprecated  2.7  Use self::resetCartDataCache instead.
     *
     * @return void
     */
    public function resetGrandOrderData()
    {
        KLog::logLegacyCall('Do not call resetGrandOrderData, call resetCartDataCache() instead.');
        $this->forgetMemoizedData();
    }

    /**
     * Use self::getGrandOrder instead.
     *
     * @return stdClass|null holding basic cart data
     *   @deprecated  2.7  Use self::getCart instead.
     */
    public function getGrandOrder()
    {
        KLog::logLegacyCall('Do not call getGrandOrder, call getCartData() instead.');
        $cartId = $this->getSessionCartId();
        return $this->getCartData($cartId);
    }

}

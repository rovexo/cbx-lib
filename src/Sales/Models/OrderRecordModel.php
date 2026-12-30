<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Models;

use CbSettings;
use ConfigboxBomHelper;
use ConfigboxCacheHelper;
use ConfigboxCalculation;
use ConfigboxCartData;
use ConfigboxCartPositionData;
use ConfigboxConfiguration;
use ConfigboxConfigurationCodes;
use ConfigboxCountryHelper;
use ConfigboxCurrencyData;
use ConfigboxCurrencyHelper;
use ConfigboxCustomerGroupHelper;
use ConfigboxDeliveryMethodData;
use ConfigboxDiscountData;
use ConfigboxDiscountSplit;
use ConfigboxEuVatRates;
use ConfigboxGroupData;
use ConfigboxModelPayment;
use ConfigboxOrderData;
use ConfigboxOrderPositionConfigurationData;
use ConfigboxOrderPositionData;
use ConfigboxOrderTaxRounding;
use ConfigboxPaymentmethodData;
use ConfigboxPaymentSecrets;
use ConfigboxProductImageHelper;
use ConfigboxProviderSettings;
use ConfigboxPspHelper;
use ConfigboxQuestion;
use ConfigboxStoreHelper;
use ConfigboxTaxRates;
use ConfigboxTaxReport;
use ConfigboxTaxTreatment;
use ConfigboxUpdateHelper;
use ConfigboxUserData;
use ConfigboxUserHelper;
use ConfigboxVisualization;
use Exception;
use KenedoPlatform;
use KSession;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Compat\StoreCall;
use Rovexo\CbxCore\Framework\Data\Storage as KStorage;
use Rovexo\CbxCore\Framework\Errors\FrameworkException as KenedoException;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Files\Files as KenedoFileHelper;
use Rovexo\CbxCore\Framework\Html\Html as KenedoHtml;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Languages as KenedoLanguageHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Rovexo\CbxCore\Pricing\PriceThenOrdering;
use stdClass;

use function array_key_exists;
use function array_pop;
use function basename;
use function copy;
use function count;
use function floatval;
use function function_exists;
use function implode;
use function in_array;
use function intval;
use function is_array;
use function is_dir;
use function is_file;
use function is_object;
use function json_decode;
use function json_encode;
use function max;
use function mkdir;
use function round;
use function strip_tags;
use function strval;
use function var_export;

#[LegacyName('ConfigboxModelOrderRecord')]
class OrderRecordModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'orderrecord';

    /**
     * @var int|string Current session's order record ID
     */
    public $id;

    /**
     * @var array<int|string, ConfigboxOrderData|null>|null By order id
     */
    public $orderRecords;

    /**
     * @var array<int|string, array<int, array<int, array<int, array<int, array<int, array{tax_rate: float|int|string|null, tax_code: string}>>>>>>|null
     *      Order id => country => state => county => city => tax class
     */
    protected $taxRateCache;

    /**
     * @var array<int|string, array<int|string, ConfigboxGroupData|null>>|null Order id => group id
     */
    protected $orderGroupDataCache;

    /**
     * @var array<int|string, ConfigboxCurrencyData[]>|null By order id
     */
    protected $orderCurrencies;

    public function __construct($component = '')
    {
        parent::__construct($component);
        $this->setId();
    }

    /**
     * @param int|string|null $id 0: the session's order
     * @return void
     */
    public function setId($id = 0)
    {

        $id = (int)$id;

        if ($id) {
            $this->id = $id;
            $this->setSessionOrderId($id);
        }

        if (!$id) {
            $this->id = $this->getSessionOrderId();
        }

    }

    /**
     * @param int|string $id
     * @return void
     */
    public function setSessionOrderId($id)
    {
        KSession::set('order_id', $id, 'com_configbox');
    }

    /**
     * @return int|string 0 when there is none
     */
    public function getSessionOrderId()
    {
        /** @var int|string $orderId */
        $orderId = KSession::get('order_id', 0, 'com_configbox');

        return $orderId;
    }

    /**
     * The order is deleted: the visitor's session does not name it any more. Signing in would otherwise store the
     * address of an order that is not there, and fail.
     *
     * @param int $orderId
     * @return void
     */
    public function forgetSessionOrder($orderId)
    {
        if ((int) $this->getSessionOrderId() === (int) $orderId) {
            $this->setSessionOrderId(0);
            $this->id = 0;
        }
    }

    /**
     * @return int|string
     */
    public function getId()
    {
        return $this->id;
    }

    /**
     * @return list<stdClass> `id` and `title` of each
     */
    public function getOrderStatuses()
    {
        /** @var array<int|string, string> $statusCodes */
        $statusCodes = KenedoObserver::triggerEvent('onConfigBoxGetStatusCodes', [], true);
        $stati = [];
        foreach ($statusCodes as $id => $title) {
            $status = new stdClass();
            $status->id = $id;
            $status->title = $title;
            $stati[] = $status;
        }
        return $stati;
    }

    /**
     * @param int|string|null $orderId
     * @return bool
     */
    public function orderBelongsToUser($orderId)
    {

        $db = KenedoPlatform::getDb();
        $query = 'SELECT `user_id` FROM `#__cbx_classic_order_records` WHERE `id` = '.intval($orderId);
        $db->setQuery($query);
        $orderUserId = $db->loadResult();

        $userId = ConfigboxUserHelper::getUserId();

        KLog::log('Comparing user ID for order "'.$orderId.'": Current user id is "'.$userId.'", order user ID is "'.$orderUserId.'".', 'debug');

        // Fails closed: an order that does not exist, or a visitor without a user id, belongs to nobody (a loose
        // comparison made an unknown order "belong" to a visitor without an id - and the checkout then failed with a 500)
        if ($orderUserId === null || (int) $orderUserId === 0 || (int) $userId === 0) {
            return false;
        }

        return ((int) $userId === (int) $orderUserId);

    }

    /**
     * @return void
     */
    public function resetOrderData()
    {
        $this->orderRecords = [];
    }

    /**
     * @param int|string $orderId
     * @return void
     */
    public function unsetOrderRecord($orderId)
    {
        $this->orderRecords[$orderId] = null;
    }

    /**
     * @param int $orderRecordId
     * @return ConfigboxOrderData|null The order record
     * @deprecated Removed in 2.7
     */
    public function &reloadOrderRecord($orderRecordId)
    {
        $this->unsetOrderRecord($orderRecordId);
        $orderRecord = $this->getOrderRecord($orderRecordId);
        return $orderRecord;
    }

    /**
     * @param int|string|null $orderRecordId null for the session's
     * @return ConfigboxOrderData|null The order record
     * @deprecated Removed in 2.7
     */
    public function getOrder($orderRecordId = null)
    {

        if ($orderRecordId === null) {
            $orderRecordId = $this->getId();
        }
        KLog::logLegacyCall('Old getOrder method called. Use getOrderRecord($id) instead. $id is not optional anymore.');
        return $this->getOrderRecord($orderRecordId);

    }

    /**
     * Provide the cart id and you get the IDs of order records that use this cart ID.
     * @param int $cartId
     * @return array<int|string> Order record IDs
     */
    public function getOrderRecordIdByCartId($cartId)
    {
        $query = 'SELECT `id` FROM `#__cbx_classic_order_records` WHERE `cart_id` = '.intval($cartId);
        $db = KenedoPlatform::getDb();
        $db->setQuery($query);
        /** @var array<int|string> $ids */
        $ids = $db->loadResultList();
        return $ids;
    }

    /**
     * @param int|string|null $orderId
     * @return ConfigboxOrderData|null
     */
    public function getOrderRecord($orderId)
    {

        if (!$orderId) {
            return null;
        }

        if (empty($this->orderRecords[$orderId])) {

            $query = 'SELECT * FROM `#__cbx_classic_order_records` WHERE `id` = '.(int)$orderId;
            $db = KenedoPlatform::getDb();
            $db->setQuery($query);
            /** @var ConfigboxOrderData|null $record */
            $record = $db->loadObject();

            if (!$record) {
                return null;
            }

            // Add the order address
            /** @var ConfigboxUserData $orderAddress Without a record it is an empty one, never null */
            $orderAddress = ConfigboxUserHelper::getOrderAddress($record->id);
            $record->orderAddress = $orderAddress;
            // Add group data
            /** @var ConfigboxGroupData $groupData */
            $groupData = $this->getOrderGroupData($record->id, $orderAddress->group_id);
            $record->groupData = $groupData;
            // How the order is taxed, as recorded when its address was stored (ConfigboxTaxTreatment), and the flag for VAT free
            /** @var stdClass $taxTreatment */
            $taxTreatment = ConfigboxTaxTreatment::forOrder($record->id);
            $record->taxTreatment = $taxTreatment;
            $record->isVatFree = $taxTreatment->exempt;
            // Tax on a position's whole quantity - or, for an order made before 3.8.358, on one piece
            $taxPerLine = ConfigboxOrderTaxRounding::isPerLine($record);
            // Add currencies and used currency
            $record->currencies = $this->getOrderCurrencies($orderId);

            $currencyId = ConfigboxCurrencyHelper::getCurrency()->id;

            $record->currency = & $record->currencies[$currencyId];

            // Init unreduced product totals
            $record->baseTotalUnreducedNet 	= 0;
            $record->baseTotalUnreducedTax 	= 0;
            $record->baseTotalUnreducedGross = 0;

            $record->baseTotalUnreducedRecurringNet 	= 0;
            $record->baseTotalUnreducedRecurringTax		= 0;
            $record->baseTotalUnreducedRecurringGross 	= 0;

            // Init weight
            $record->weight = 0;

            // Init order positions
            $record->positions = [];

            // Init dispatch times
            $dispatchTimes = [];

            // Get position data
            $query = 'SELECT * FROM `#__cbx_classic_order_positions` WHERE `order_id` = '.(int)$record->id;
            $db->setQuery($query);
            /** @var ConfigboxOrderPositionData[] $positions */
            $positions = $db->loadObjectList();

            foreach ($positions as $position) {

                // Tax rate for the position (getOrderRecordTaxRate returns 0 for an empty/absent tax class).
                $position->taxRate 			= ($record->isVatFree) ? 0 : $this->getOrderRecordTaxRate($record->id, $position->taxclass_id, $record->orderAddress, false);
                $position->taxRateRecurring = ($record->isVatFree || empty($position->taxclass_recurring_id)) ? 0 : $this->getOrderRecordTaxRate($record->id, $position->taxclass_recurring_id, $record->orderAddress, false);

                // Tax code (it is a concatenation of all codes set in country down to city tax rate overrides)
                $position->taxCode 			= $this->getOrderRecordTaxCode($orderId, $position->taxclass_id, $record->orderAddress, true);
                $position->taxCodeRecurring = $this->getOrderRecordTaxCode($orderId, $position->taxclass_recurring_id, $record->orderAddress, true);

                // Product base price - one-time price
                $position->baseProductBasePriceNet 			= $position->product_base_price_net;
                $position->baseProductBasePriceTax			= round((float) $position->baseProductBasePriceNet * (float) $position->taxRate / 100, 2);
                $position->baseProductBasePriceGross 		= (float) $position->baseProductBasePriceNet + $position->baseProductBasePriceTax;

                // Product base price - recurring price
                $position->baseProductBasePriceRecurringNet = $position->product_base_price_recurring_net;
                $position->baseProductBasePriceRecurringTax	= round((float) $position->baseProductBasePriceRecurringNet * (float) $position->taxRateRecurring / 100, 2);
                $position->baseProductBasePriceRecurringGross 	= (float) $position->baseProductBasePriceRecurringNet + $position->baseProductBasePriceRecurringTax;

                // Prime position's unreduced price with the product's base price - one-time
                $position->baseTotalUnreducedNet 	= $position->baseProductBasePriceNet * $position->quantity;
                $position->baseTotalUnreducedTax	= $position->baseProductBasePriceTax * $position->quantity;
                $position->baseTotalUnreducedGross 	= $position->baseProductBasePriceGross * $position->quantity;

                // Prime position's unreduced price with the product's base price - regular
                $position->baseTotalUnreducedRecurringNet 	= $position->baseProductBasePriceRecurringNet;
                $position->baseTotalUnreducedRecurringTax 	= $position->baseProductBasePriceRecurringTax;
                $position->baseTotalUnreducedRecurringGross = $position->baseProductBasePriceRecurringGross;

                // Now for the position's configuration
                $query = 'SELECT * FROM `#__cbx_classic_order_configurations` WHERE `position_id` = '.intval($position->id).' ORDER BY `id`';
                $db->setQuery($query);
                /** @var ConfigboxOrderPositionConfigurationData[] $configuration */
                $configuration = $db->loadObjectList();
                $position->configuration = $configuration;

                foreach ($position->configuration as $item) {

                    // Set the selection's regular price
                    $item->basePriceNet = $item->price_net;

                    // Check for overrides
                    $overrides = $this->readPriceOverrides($item->price_overrides);

                    // Loop through and change price if order's group matches an override
                    foreach ($overrides as $override) {
                        if ($override['group_id'] == $orderAddress->group_id) {
                            $item->basePriceNet = $override['price'];
                        }
                    }

                    // Add tax and gross amount
                    $item->basePriceTax = round((float) $item->basePriceNet * (float) $position->taxRate / 100, 2);
                    $item->basePriceGross = (float) $item->basePriceNet + $item->basePriceTax;

                    // Set the selection's recurring price
                    $item->basePriceRecurringNet = $item->price_recurring_net;

                    // Check for overrides
                    $overrides = $this->readPriceOverrides($item->price_recurring_overrides);

                    // Loop through and change price if order's group matches an override
                    foreach ($overrides as $override) {
                        if ($override['group_id'] == $orderAddress->group_id) {
                            $item->basePriceRecurringNet = $override['price'];
                        }
                    }

                    // Add tax and gross amount
                    $item->basePriceRecurringTax = round((float) $item->basePriceRecurringNet * (float) $position->taxRateRecurring / 100, 2);
                    $item->basePriceRecurringGross = (float) $item->basePriceRecurringNet + $item->basePriceRecurringTax;

                    // Unset the prices from the DB to avoid confusion with the ones we made earlier
                    $this->dropFields($item, ['price_net', 'price_recurring_net']);

                    $item->questionTitle 					= ConfigboxCacheHelper::getOrderTranslation((int) $record->id, 'configbox_strings', 4, (int) $item->question_id);
                    $item->questionDescription 				= ConfigboxCacheHelper::getOrderTranslation((int) $record->id, 'configbox_strings', 14, (int) $item->question_id);
                    $item->question_custom_translatable_1 	= ConfigboxCacheHelper::getOrderTranslation((int) $record->id, 'configbox_strings', 50, (int) $item->question_id);
                    $item->question_custom_translatable_2 	= ConfigboxCacheHelper::getOrderTranslation((int) $record->id, 'configbox_strings', 51, (int) $item->question_id);

                    if ($item->answer_id) {
                        $item->optionTitle 			= ConfigboxCacheHelper::getOrderTranslation((int) $record->id, 'configbox_strings', 5, (int) $item->answer_id); // Answer Title
                        $item->optionDescription 	= ConfigboxCacheHelper::getOrderTranslation((int) $record->id, 'configbox_strings', 15, (int) $item->answer_id); // Answer Description
                        $item->optionContract	 	= ConfigboxCacheHelper::getOrderTranslation((int) $record->id, 'configbox_strings', 28, (int) $item->answer_id); // Answer Contract
                        $item->option_custom_5	 	= ConfigboxCacheHelper::getOrderTranslation((int) $record->id, 'configbox_strings', 60, (int) $item->answer_id); // Answer Custom 5
                        $item->option_custom_6	 	= ConfigboxCacheHelper::getOrderTranslation((int) $record->id, 'configbox_strings', 61, (int) $item->answer_id); // Answer Custom 6
                    } else {
                        $item->optionTitle 			= '';
                        $item->optionDescription 	= '';
                        $item->optionContract	 	= '';
                        $item->option_custom_5	 	= '';
                        $item->option_custom_6	 	= '';
                    }

                    $position->baseTotalUnreducedNet 	+= $item->basePriceNet * $position->quantity;
                    $position->baseTotalUnreducedTax	+= $item->basePriceTax * $position->quantity;
                    $position->baseTotalUnreducedGross 	+= $item->basePriceGross * $position->quantity;

                    $position->baseTotalUnreducedRecurringNet 	= $item->basePriceRecurringNet * $position->quantity;
                    $position->baseTotalUnreducedRecurringTax 	= $item->basePriceRecurringTax * $position->quantity;
                    $position->baseTotalUnreducedRecurringGross = $item->basePriceRecurringGross * $position->quantity;

                    ConfigboxCurrencyHelper::appendCurrencyPrices($item, $record->currency->multiplicator);

                }

                if ($taxPerLine) {
                    $this->setPositionTotalsPerLine($position);
                }

                // Now add unreduced position price to record - one-time price
                $record->baseTotalUnreducedNet 		+= round((float) $position->baseTotalUnreducedNet, 2);
                $record->baseTotalUnreducedTax 		+= round((float) $position->baseTotalUnreducedTax, 2);
                $record->baseTotalUnreducedGross 	+= round((float) $position->baseTotalUnreducedGross, 2);

                // Now add unreduced position price to record - recurring price
                $record->baseTotalUnreducedRecurringNet 	 += round((float) $position->baseTotalUnreducedRecurringNet, 2);
                $record->baseTotalUnreducedRecurringTax 	 += round((float) $position->baseTotalUnreducedRecurringTax, 2);
                $record->baseTotalUnreducedRecurringGross 	 += round((float) $position->baseTotalUnreducedRecurringGross, 2);

                // Add up the order weight: a position's is that of one piece
                $record->weight += (float) $position->weight * max(1, (int) $position->quantity);

                // Unset values that are processed above
                $this->dropFields($position, ['product_base_price_net', 'product_base_price_recurring_net', 'price_net', 'price_recurring_net']);

                // 1-4 is already there from the query
                $position->product_custom_5 = ConfigboxCacheHelper::getOrderTranslation((int) $orderId, 'configbox_strings', 52, (int) $position->product_id);
                $position->product_custom_6 = ConfigboxCacheHelper::getOrderTranslation((int) $orderId, 'configbox_strings', 53, (int) $position->product_id);

                // Append the currency prices
                ConfigboxCurrencyHelper::appendCurrencyPrices($position, $record->currency->multiplicator);

                // Check if there is a title override
                $productTitleOverride = ConfigboxCacheHelper::getOrderTranslation((int) $record->id, 'configbox_strings', 79, (int) $position->id);
                // If so, use it as the position's product title, otherwise go for the regular title
                if ($productTitleOverride) {
                    $position->productTitle = $productTitleOverride;
                } else {
                    $position->productTitle 		= ConfigboxCacheHelper::getOrderTranslation((int) $record->id, 'configbox_strings', 1, (int) $position->product_id);
                }

                $position->productDescription 	= ConfigboxCacheHelper::getOrderTranslation((int) $record->id, 'configbox_strings', 11, (int) $position->product_id);
                $position->interval 			= ConfigboxCacheHelper::getOrderTranslation((int) $record->id, 'configbox_strings', 25, (int) $position->product_id);
                $position->priceLabel		 	= ConfigboxCacheHelper::getOrderTranslation((int) $record->id, 'configbox_strings', 26, (int) $position->product_id);
                $position->priceLabelRecurring 	= ConfigboxCacheHelper::getOrderTranslation((int) $record->id, 'configbox_strings', 31, (int) $position->product_id);

                // Set price labels in case any are empty
                if ($position->priceLabelRecurring == '') {
                    $position->priceLabelRecurring = KText::_('Recurring Price');
                }
                if ($position->priceLabel == '') {
                    $position->priceLabel = KText::_('Price');
                }

                // Flag the position if it uses recurring pricing
                $position->usesRecurring = ($position->baseTotalUnreducedRecurringNet != 0);

                // Collect the dispatch time
                $dispatchTimes[] = $position->dispatch_time;

                // Set position's tax rate
                $position->taxRate 			= ($record->isVatFree) ? 0 : $this->getOrderRecordTaxRate($record->id, $position->taxclass_id, $record->orderAddress, false);
                $position->taxRateRecurring = ($record->isVatFree || empty($position->taxclass_recurring_id)) ? 0 : $this->getOrderRecordTaxRate($record->id, $position->taxclass_recurring_id, $record->orderAddress, false);

                // Finally add the position to the record
                $record->positions[] = $position;

            }

            // Set the dispatch time (highest of all position's dispatch times)
            $record->dispatchTime = (count($dispatchTimes)) ? max($dispatchTimes) : 0;

            KenedoObserver::triggerEvent('onConfigBoxLoadOrderRecordBeforeDiscounts', [&$record]);

            // Prime the discounts on products
            $record->baseTotalDiscountNet = 0;
            $record->baseTotalDiscountTax = 0;
            $record->baseTotalDiscountGross = 0;

            $record->baseTotalDiscountRecurringNet = 0;
            $record->baseTotalDiscountRecurringTax = 0;
            $record->baseTotalDiscountRecurringGross = 0;

            // Get the volume discount
            $record->discount 			= $this->getOrderRecordDiscount($record->id, $orderAddress->group_id, $record->baseTotalUnreducedNet, $record->currency);
            $record->discountRecurring 	= $this->getOrderRecordDiscountRecurring($record->id, $orderAddress->group_id, $record->baseTotalUnreducedRecurringNet, $record->currency);

            // Add reduced prices and discount to positions (discounts are negative numbers)
            $shares = $taxPerLine ? $this->getDiscountShares($record, $record->discount, false) : [];
            $sharesRecurring = $taxPerLine ? $this->getDiscountShares($record, $record->discountRecurring, true) : [];

            foreach ($record->positions as $positionKey => $position) {

                $position->baseTotalDiscountNet = 0;

                // Add net discount - regular
                if ($taxPerLine) {
                    $position->baseTotalDiscountNet = $shares[$positionKey]['net'];
                } elseif ($record->discount->type == 'amount') {
                    // For 'amount', see how much percent the position makes to the whole order, then add the right amount of discount to it
                    if ($position->baseTotalUnreducedNet != 0) {
                        $percentageOfTotal = $position->baseTotalUnreducedNet / $record->baseTotalUnreducedNet * 100;
                        $position->baseTotalDiscountNet = $record->discount->amount / 100 * $percentageOfTotal;
                    }
                } else {
                    $position->baseTotalDiscountNet = round($position->baseTotalUnreducedNet / 100 * $record->discount->percentage, 4);
                }

                // Add discount tax and gross - regular
                $position->baseTotalDiscountTax = $taxPerLine ? $shares[$positionKey]['tax'] : round((float) $position->baseTotalDiscountNet * (float) $position->taxRate / 100, 2);
                $position->baseTotalDiscountGross = $position->baseTotalDiscountNet + $position->baseTotalDiscountTax;

                // Add reduced prices - regular
                $position->baseTotalReducedNet = $position->baseTotalUnreducedNet + $position->baseTotalDiscountNet;
                $position->baseTotalReducedTax = $position->baseTotalUnreducedTax + $position->baseTotalDiscountTax;
                $position->baseTotalReducedGross = $position->baseTotalUnreducedGross + $position->baseTotalDiscountGross;

                // Add the discount to the order record total discount
                $record->baseTotalDiscountNet += $position->baseTotalDiscountNet;
                $record->baseTotalDiscountTax += $position->baseTotalDiscountTax;
                $record->baseTotalDiscountGross += $position->baseTotalDiscountGross;

                $position->baseTotalDiscountRecurringNet = 0;

                // Add net discount - recurring
                if ($taxPerLine) {
                    $position->baseTotalDiscountRecurringNet = $sharesRecurring[$positionKey]['net'];
                } elseif ($record->discountRecurring->type == 'amount') {

                    if ($record->baseTotalUnreducedRecurringNet != 0) {
                        $percentageOfTotal = $position->baseTotalUnreducedRecurringNet / $record->baseTotalUnreducedRecurringNet * 100;
                        $position->baseTotalDiscountRecurringNet = $record->discountRecurring->amount / $percentageOfTotal * 100;
                    } else {
                        $position->baseTotalDiscountRecurringNet = 0;
                    }

                } else {
                    $position->baseTotalDiscountRecurringNet = round($position->baseTotalUnreducedRecurringNet * $record->discountRecurring->percentage / 100, 4);
                }

                // Add discount tax and gross - recurring
                $position->baseTotalDiscountRecurringTax = $taxPerLine ? $sharesRecurring[$positionKey]['tax'] : round((float) $position->baseTotalDiscountRecurringNet * (float) $position->taxRateRecurring / 100, 2);
                $position->baseTotalDiscountRecurringGross = $position->baseTotalDiscountRecurringNet + $position->baseTotalDiscountRecurringTax;

                // Add reduced prices - recurring
                $position->baseTotalReducedRecurringNet = $position->baseTotalUnreducedRecurringNet + $position->baseTotalDiscountRecurringNet;
                $position->baseTotalReducedRecurringTax = $position->baseTotalUnreducedRecurringTax + $position->baseTotalDiscountRecurringTax;
                $position->baseTotalReducedRecurringGross = $position->baseTotalUnreducedRecurringGross + $position->baseTotalDiscountRecurringGross;

                // Add the discount to the order record total discount
                $record->baseTotalDiscountRecurringNet += $position->baseTotalDiscountRecurringNet;
                $record->baseTotalDiscountRecurringTax += $position->baseTotalDiscountRecurringTax;
                $record->baseTotalDiscountRecurringGross += $position->baseTotalDiscountRecurringGross;

                // Put in the current currency prices
                ConfigboxCurrencyHelper::appendCurrencyPrices($position, $record->currency->multiplicator);

            }

            $record->baseTotalNet 	= $record->baseTotalUnreducedNet 	+ $record->baseTotalDiscountNet;
            $record->baseTotalTax 	= $record->baseTotalUnreducedTax 	+ $record->baseTotalDiscountTax;
            $record->baseTotalGross 	= $record->baseTotalUnreducedGross 	+ $record->baseTotalDiscountGross;

            $record->baseTotalRecurringNet 	= $record->baseTotalUnreducedRecurringNet 	+ $record->baseTotalDiscountRecurringNet;
            $record->baseTotalRecurringTax 	= $record->baseTotalUnreducedRecurringTax 	+ $record->baseTotalDiscountRecurringTax;
            $record->baseTotalRecurringGross = $record->baseTotalUnreducedRecurringGross	+ $record->baseTotalDiscountRecurringGross;

            // PRELIMINARY COUPON DISCOUNT THINGY - START
            $record->baseCouponDiscountNet = $record->coupon_discount_net;
            $this->dropFields($record, ['coupon_discount_net']);

            $record->couponData = $this->getOrderRecordCouponData($record);

            if ($record->couponData->baseCouponDiscountNet != 0) {
                $record->baseTotalNet 	= $record->baseTotalNet 	+ $record->couponData->baseCouponDiscountNet;
                $record->baseTotalTax 	= $record->baseTotalTax 	+ $record->couponData->baseCouponDiscountTax;
                $record->baseTotalGross = $record->baseTotalGross 	+ $record->couponData->baseCouponDiscountGross;
            }

            // PRELIMINARY COUPON DISCOUNT THINGY - END

            $record->delivery 	= $this->getOrderRecordDeliveryOption($record);

            $record->usesDiscount 	= ($record->baseTotalDiscountNet != 0 or $record->baseTotalDiscountRecurringNet != 0);
            $record->usesRecurring 	= ($record->baseTotalRecurringNet != 0);

            // Payable amount is what we use for payment and all
            $record->basePayableAmount = $record->baseTotalGross;

            // Add the delivery price to payable
            if ($record->delivery) {
                $record->basePayableAmount += $record->delivery->basePriceGross;
            }

            // Add the payment method price to payable
            $record->payment 	= $this->getOrderRecordPaymentOption($record);
            if ($record->payment) {
                $record->basePayableAmount += $record->payment->basePriceGross;
            }

            // There can be a rounding issue summing up merch/shipping/payment total, so we take rounded amounts extra here

            // Append the currency prices
            ConfigboxCurrencyHelper::appendCurrencyPrices($record, $record->currency->multiplicator);

            // Payable amount is what we use for payment and all
            $record->payableAmount = $record->totalGross;

            // Add the delivery price to payable
            if ($record->delivery) {
                $record->payableAmount += $record->delivery->priceGross;
            }

            // Add the payment method price to payable
            $record->payment 	= $this->getOrderRecordPaymentOption($record);
            if ($record->payment) {
                $record->payableAmount += $record->payment->priceGross;
            }

            // Add the tax summary
            $record->taxSummary = $this->getOrderRecordTaxSummary($record);

            $this->addPriceLabels($record);

            // Run the whole record through listeners
            KenedoObserver::triggerEvent('onConfigBoxAfterLoadOrderRecord', [&$record]);

            $this->orderRecords[$orderId] = $record;

        }

        return $this->orderRecords[$orderId];
    }

    /**
     * @param string|null $json The prices a line keeps for customer groups
     * @return array<array{group_id: int|string, price: float|int|string}>
     */
    protected function readPriceOverrides($json)
    {
        /** @var array<array{group_id: int|string, price: float|int|string}>|scalar|null $overrides */
        $overrides = json_decode((string) $json, true);

        return is_array($overrides) ? $overrides : [];
    }

    /**
     * @param string|null $json The calculations that make the prices of customer groups
     * @return array<array{group_id: int|string, calculation_id: int|string|null}>
     */
    protected function readCalculationOverrides($json)
    {
        /** @var array<array{group_id: int|string, calculation_id: int|string|null}>|scalar|null $overrides */
        $overrides = json_decode((string) $json, true);

        return is_array($overrides) ? $overrides : [];
    }

    /**
     * Takes fields off a record, so that nobody mistakes them for the prices made from them.
     *
     * @param object $record
     * @param string[] $names
     * @return void
     */
    protected function dropFields($record, array $names)
    {
        foreach ($names as $name) {
            unset($record->$name);
        }
    }

    /**
     * A position's totals before discounts with the tax on its whole quantity, as the cart has them
     * (ConfigboxModelCartposition::getPositionDetails()) - one-time and recurring.
     *
     * @param ConfigboxOrderPositionData $position with its base prices, tax rates and configuration
     * @return void
     */
    protected function setPositionTotalsPerLine($position)
    {

        $net = (float) $position->baseProductBasePriceNet;
        $recurringNet = (float) $position->baseProductBasePriceRecurringNet;

        foreach ($position->configuration as $item) {
            $net += (float) $item->basePriceNet;
            $recurringNet += (float) $item->basePriceRecurringNet;
        }

        $position->baseTotalUnreducedNet = $net * $position->quantity;
        $position->baseTotalUnreducedTax = ConfigboxDiscountSplit::lineTax($position->baseTotalUnreducedNet, $position->taxRate);
        $position->baseTotalUnreducedGross = $position->baseTotalUnreducedNet + $position->baseTotalUnreducedTax;

        $position->baseTotalUnreducedRecurringNet = $recurringNet * $position->quantity;
        $position->baseTotalUnreducedRecurringTax = ConfigboxDiscountSplit::lineTax($position->baseTotalUnreducedRecurringNet, $position->taxRateRecurring);
        $position->baseTotalUnreducedRecurringGross = $position->baseTotalUnreducedRecurringNet + $position->baseTotalUnreducedRecurringTax;
    }

    /**
     * Each position's share of the order's discount, as the cart shares it out
     * (ConfigboxModelCart::getDiscountShares()).
     *
     * @param ConfigboxOrderData $record
     * @param ConfigboxDiscountData $discount
     * @param bool $recurring
     * @return array<int|string, array{net: float, tax: float}> By position key
     */
    protected function getDiscountShares($record, $discount, $recurring)
    {

        $infix = $recurring ? 'Recurring' : '';
        $total = 0.0;
        $lines = [];

        foreach ($record->positions as $positionKey => $position) {
            $net = (float) $position->{'baseTotalUnreduced'.$infix.'Net'};
            $lines[$positionKey] = ['net' => $net, 'tax' => (float) $position->{'baseTotalUnreduced'.$infix.'Tax'}, 'rate' => $position->{'taxRate'.$infix}];
            if ($discount->type != 'amount') {
                $total += $net / 100 * (float) $discount->percentage;
            }
        }

        /** @var array<int|string, array{net: float, tax: float}> $shares */
        $shares = ConfigboxDiscountSplit::overLines(($discount->type == 'amount') ? (float) $discount->amount : $total, $lines);

        return $shares;
    }

    /**
     * Appends price labels to the order record (scans the position labels and tries to find a specific one)
     * @param ConfigboxOrderData $orderRecord
     * @return void
     */
    public function addPriceLabels($orderRecord)
    {
        // Prepare price labels (to see if we can use product specific labels)
        $labels = [
            'regular' => [],
            'recurring' => [],
        ];

        // Collect all unique price labels
        foreach ($orderRecord->positions as $position) {
            $labels['recurring'][$position->priceLabelRecurring] = $position->priceLabelRecurring;
            $labels['regular'][$position->priceLabel] = $position->priceLabel;
        }

        // Set price labels for regular and recurring on the record
        $orderRecord->labelRegular = (count($labels['regular']) == 1) ? array_pop($labels['regular']) : KText::_('Price');
        $orderRecord->labelRecurring = (count($labels['recurring']) == 1) ? array_pop($labels['recurring']) : KText::_('Recurring Price');

    }

    /**
     * @param int|string|null $orderId
     * @param int|string|null $groupId
     * @return ConfigboxGroupData|null The group as it was when the order was made
     */
    public function &getOrderGroupData($orderId, $groupId)
    {

        if ($groupId === null || $orderId === null) {
            $none = null;
            return $none;
        }

        if (empty($this->orderGroupDataCache[$orderId][$groupId])) {
            $db = KenedoPlatform::getDb();
            $query = 'SELECT * FROM `#__cbx_classic_order_user_groups` WHERE `order_id` = '.intval($orderId).' AND `group_id` = '.intval($groupId);
            $db->setQuery($query);
            /** @var ConfigboxGroupData|null $data */
            $data = $db->loadObject();

            if ($data) {
                $data->title_discount_1 = ConfigboxCacheHelper::getOrderTranslation((int) $orderId, 'configbox_strings', 80, (int) $groupId);
                $data->title_discount_2 = ConfigboxCacheHelper::getOrderTranslation((int) $orderId, 'configbox_strings', 81, (int) $groupId);
                $data->title_discount_3 = ConfigboxCacheHelper::getOrderTranslation((int) $orderId, 'configbox_strings', 82, (int) $groupId);
                $data->title_discount_4 = ConfigboxCacheHelper::getOrderTranslation((int) $orderId, 'configbox_strings', 83, (int) $groupId);
                $data->title_discount_5 = ConfigboxCacheHelper::getOrderTranslation((int) $orderId, 'configbox_strings', 84, (int) $groupId);

                $data->title_discount_recurring_1 = ConfigboxCacheHelper::getOrderTranslation((int) $orderId, 'configbox_strings', 85, (int) $groupId);
                $data->title_discount_recurring_2 = ConfigboxCacheHelper::getOrderTranslation((int) $orderId, 'configbox_strings', 86, (int) $groupId);
                $data->title_discount_recurring_3 = ConfigboxCacheHelper::getOrderTranslation((int) $orderId, 'configbox_strings', 87, (int) $groupId);
                $data->title_discount_recurring_4 = ConfigboxCacheHelper::getOrderTranslation((int) $orderId, 'configbox_strings', 88, (int) $groupId);
                $data->title_discount_recurring_5 = ConfigboxCacheHelper::getOrderTranslation((int) $orderId, 'configbox_strings', 89, (int) $groupId);
            }

            $this->orderGroupDataCache[$orderId][$groupId] = $data;
        }

        return $this->orderGroupDataCache[$orderId][$groupId];

    }

    /**
     * @param int|string $orderId
     * @return ConfigboxCurrencyData[] The currencies as they were when the order was made, by id
     */
    public function &getOrderCurrencies($orderId)
    {

        if (!isset($this->orderCurrencies[$orderId])) {
            $db = KenedoPlatform::getDb();
            $query = 'SELECT * FROM `#__cbx_classic_order_currencies` WHERE `order_id` = '.(int)$orderId;
            $db->setQuery($query);
            /** @var ConfigboxCurrencyData[] $currencies */
            $currencies = $db->loadObjectList('id');
            $this->orderCurrencies[$orderId] = $currencies;
        }
        return $this->orderCurrencies[$orderId];

    }

    /**
     * @param ConfigboxOrderData $record
     * @return array<int|string, array<string, float|int>> Tax rate => `regular` and `recurring` tax
     */
    public function getOrderRecordTaxSummary($record)
    {

        /** @var array<int|string, array<string, float|int>> $taxes */
        $taxes = [];

        if ($record->delivery && $record->delivery->taxRate != 0) {
            $taxRate = strval($record->delivery->taxRate);
            if (!isset($taxes[ $taxRate ]['regular'])) {
                $taxes[ $taxRate ]['regular'] = 0;
            }
            $taxes[ $taxRate ]['regular'] += $record->delivery->priceTax;
        }
        if ($record->payment && $record->payment->taxRate != 0) {
            $taxRate = strval($record->payment->taxRate);
            if (!isset($taxes[ $taxRate ]['regular'])) {
                $taxes[ $taxRate ]['regular'] = 0;
            }
            $taxes[ $taxRate ]['regular'] += $record->payment->priceTax;
        }

        if ($record->couponData->baseCouponDiscountNet != 0) {
            if ($record->couponData->taxRate != 0) {
                $taxRate = strval($record->couponData->taxRate);
                if (!isset($taxes[ $taxRate ]['regular'])) {
                    $taxes[ $taxRate ]['regular'] = 0;
                }
                $taxes[ $taxRate ]['regular'] += $record->couponData->couponDiscountTax;
            }
        }

        foreach ($record->positions as $position) {

            if ($position->totalReducedRecurringTax != 0) {
                $taxRate = strval($position->taxRateRecurring);
                if (!isset($taxes[ $taxRate ]['recurring'])) {
                    $taxes[ $taxRate ]['recurring'] = 0;
                }
                $taxes[ $taxRate ]['recurring'] += $position->totalReducedRecurringTax;
            }

            if ($position->totalReducedTax != 0) {
                $taxRate = strval($position->taxRate);
                if (!isset($taxes[ $taxRate ]['regular'])) {
                    $taxes[ $taxRate ]['regular'] = 0;
                }
                $taxes[ $taxRate ]['regular'] += $position->totalReducedTax;
            }

        }

        // Make sure all tax groups are filled out
        foreach ($taxes as &$tax) {
            if (!isset($tax['regular'])) {
                $tax['regular'] = 0;
            }
            if (!isset($tax['recurring'])) {
                $tax['recurring'] = 0;
            }
        }

        return $taxes;
    }

    /**
     * @param ConfigboxOrderData $orderRecord
     * @return ConfigboxDeliveryMethodData[]
     */
    public function getOrderRecordDeliveryOptions($orderRecord)
    {

        $query = '
			SELECT d.*
			FROM `#__cbx_classic_order_shipping_methods` AS d
			LEFT JOIN `#__cbx_xref_country_zone` AS xref ON xref.zone_id = d.zone_id
			WHERE d.order_id = '.intval($orderRecord->id).' AND xref.country_id = '.intval($orderRecord->orderAddress->shipping_country_id);

        if ($orderRecord->weight != 0) {
            $query .= ' AND d.minweight <= '.floatval($orderRecord->weight).' AND d.maxweight >= '.floatval($orderRecord->weight);
        }

        $db = KenedoPlatform::getDb();
        $db->setQuery($query);
        /** @var ConfigboxDeliveryMethodData[] $items */
        $items = $db->loadObjectList('id');

        foreach ($items as $item) {

            $item->taxRate = $this->getOrderRecordTaxRate($orderRecord->id, $item->taxclass_id, $orderRecord->orderAddress);
            $item->basePriceNet 	= $item->price;
            $item->basePriceTax 	= round((float) $item->basePriceNet * (float) $item->taxRate / 100, 2);
            $item->basePriceGross 	= (float) $item->basePriceNet + $item->basePriceTax;
            $item->title	 		= ConfigboxCacheHelper::getOrderTranslation((int) $orderRecord->id, 'configbox_strings', 45, (int) $item->id);
            $this->dropFields($item, ['price']);

            /** @noinspection PhpDeprecationInspection */
            $item->rateTitle = & $item->title;

            if (function_exists('manipulateDeliveryOptionOrderRecord')) {
                manipulateDeliveryOptionOrderRecord($item, $orderRecord);
            }

            ConfigboxCurrencyHelper::appendCurrencyPrices($item, $orderRecord->currency->multiplicator);

        }

        // Remove deactivated options (can be deactivated in override function)
        foreach ($items as $key => $option) {
            if (!empty($option->deactivated)) {
                unset($items[$key]);
            }
        }

        return Cbx::get(PriceThenOrdering::class)->sort($items);
    }

    /**
     * @param ConfigboxOrderData $orderRecord
     * @return NULL|ConfigboxDeliveryMethodData
     */
    public function getOrderRecordDeliveryOption($orderRecord)
    {

        if (!$orderRecord->delivery_id) {
            return null;
        }

        $query = 'SELECT * FROM `#__cbx_classic_order_shipping_methods` WHERE `order_id` = '.(int)$orderRecord->id.' AND `id` = '.(int)$orderRecord->delivery_id;
        $db = KenedoPlatform::getDb();
        $db->setQuery($query);
        /** @var ConfigboxDeliveryMethodData|null $item */
        $item = $db->loadObject();

        if (!$item) {
            return null;
        }

        $item->taxRate 			= $this->getOrderRecordTaxRate($orderRecord->id, $item->taxclass_id, $orderRecord->orderAddress);
        $item->basePriceNet 	= $item->price;
        $item->basePriceTax 	= round((float) $item->basePriceNet * (float) $item->taxRate / 100, 2);
        $item->basePriceGross 	= (float) $item->basePriceNet + $item->basePriceTax;
        $item->title 		= ConfigboxCacheHelper::getOrderTranslation((int) $orderRecord->id, 'configbox_strings', 45, (int) $item->id);

        /** @noinspection PhpDeprecationInspection */
        $item->rateTitle = $item->title;

        if (function_exists('manipulateDeliveryOptionOrderRecord')) {
            manipulateDeliveryOptionOrderRecord($item, $orderRecord);
        }

        // Ignore the delivery option if it was made unpublished
        if (!empty($item->deactivated)) {
            $return = null;
            return $return;
        }

        ConfigboxCurrencyHelper::appendCurrencyPrices($item, $orderRecord->currency->multiplicator);
        $this->dropFields($item, ['price']);

        return $item;

    }

    /**
     * @param int|string $orderId
     * @param int|string|null $deliveryId 0 takes the choice away
     * @return bool
     * @throws KenedoException When the method is not open to the order
     */
    public function storeOrderRecordDeliveryOption($orderId, $deliveryId)
    {

        /** @var ConfigboxOrderData $orderRecord */
        $orderRecord = $this->getOrderRecord($orderId);

        if ($deliveryId != 0 && $this->isValidDeliveryOption($orderRecord, $deliveryId) == false) {
            throw $this->refuse('delivery_id', KText::_('Delivery option not found'));
        } else {
            $query = 'UPDATE `#__cbx_classic_order_records` SET `delivery_id` = '.intval($deliveryId).' WHERE `id` = '.intval($orderId);
            $db = KenedoPlatform::getDb();
            $db->setQuery($query);
            $succ = $db->query();
            if (!$succ) {
                KLog::log('Could not set delivery id "'.$deliveryId.'" for order "'.$orderId.'", because of an sql error: "'.$db->getErrorMsg().'"', 'error', KText::_('Could not change delivery option.'));
                return false;
            } else {
                $this->unsetOrderRecord($orderId);
                return true;
            }
        }
    }

    /**
     * @param ConfigboxOrderData $orderRecord
     * @param int|string $deliveryId
     * @return bool
     */
    public function isValidDeliveryOption($orderRecord, $deliveryId)
    {
        $availableOptions = $this->getOrderRecordDeliveryOptions($orderRecord);
        $found = false;
        foreach ($availableOptions as $option) {
            if ($option->id == $deliveryId) {
                $found = true;
            }
        }
        return $found;
    }

    /**
     * @param ConfigboxOrderData $orderRecord
     * @return list<stdClass> See ConfigboxPaymentmethodData
     * @throws Exception
     */
    public function getOrderRecordPaymentOptions($orderRecord)
    {

        $amount = $orderRecord->basePayableAmount;
        if (!empty($orderRecord->payment)) {
            $amount = $amount - $orderRecord->payment->basePriceGross;
        }

        $model = KenedoModel::getModel(ConfigboxModelPayment::class);
        return $model->getPaymentOptions($orderRecord->orderAddress, $amount);

    }

    /**
     * @param ConfigboxOrderData $orderRecord
     * @return ConfigboxPaymentmethodData|null
     */
    public function &getOrderRecordPaymentOption($orderRecord)
    {

        if (!$orderRecord->payment_id) {
            $return = null;
            return $return;
        }

        $query = 'SELECT * FROM `#__cbx_classic_order_payment_methods` WHERE `order_id` = '.(int)$orderRecord->id.' AND `id` = '.(int)$orderRecord->payment_id;
        $db = KenedoPlatform::getDb();
        $db->setQuery($query);
        /** @var ConfigboxPaymentmethodData|null $item */
        $item = $db->loadObject();

        if ($item == null) {
            $return = null;
            return $return;
        }

        $item->taxRate 			= $this->getOrderRecordTaxRate($orderRecord->id, $item->taxclass_id, $orderRecord->orderAddress);
        $item->basePriceNet 	= $this->calculatePaymentOptionPrice($item, $orderRecord->basePayableAmount);
        $item->basePriceTax 	= round((float) $item->basePriceNet * (float) $item->taxRate / 100, 2);
        $item->basePriceGross 	= (float) $item->basePriceNet + $item->basePriceTax;

        // The frozen settings, without credentials (stripped at freeze time, and by migration 3.8.200 for older
        // orders - stripped again here in case). Connectors get secrets from ConfigboxPaymentSecrets::getSettingsForOrder().
        $item->params = new KStorage(ConfigboxProviderSettings::parseBlob(ConfigboxPaymentSecrets::stripForOrder((string) $item->connector_name, '', (string) $item->params)));

        // Load the payment class language file
        $tag = KenedoPlatform::p()->getLanguageTag();

        $pspFolder = ConfigboxPspHelper::getPspConnectorFolder($item->connector_name);

        $file = $pspFolder .'/language/'. $tag .'/'. $tag .'.ini';
        if (is_file($file)) {
            KText::load($file, $orderRecord->orderAddress->language_tag);
        }

        $item->title 		= ConfigboxCacheHelper::getOrderTranslation((int) $orderRecord->id, 'configbox_strings', 46, (int) $item->id);
        $item->description 	= ConfigboxCacheHelper::getOrderTranslation((int) $orderRecord->id, 'configbox_strings', 47, (int) $item->id);

        ConfigboxCurrencyHelper::appendCurrencyPrices($item, $orderRecord->currency->multiplicator);
        $this->dropFields($item, ['price']);
        return $item;

    }

    /**
     * @param int|string $orderId
     * @param int|string|null $paymentId 0 takes the choice away
     * @return bool
     * @throws KenedoException When the method is not open to the order
     */
    public function storeOrderRecordPaymentOption($orderId, $paymentId)
    {

        /** @var ConfigboxOrderData $orderRecord */
        $orderRecord = $this->getOrderRecord($orderId);

        if ($paymentId) {
            $found = $this->isValidPaymentOption($orderRecord, $paymentId);
        } else {
            $found = true;
        }
        if ($found == false) {
            throw $this->refuse('payment_id', KText::_('Payment option not found'));
        } else {
            $query = 'UPDATE `#__cbx_classic_order_records` SET `payment_id` = '.intval($paymentId).' WHERE `id` = '.intval($orderId);
            $db = KenedoPlatform::getDb();
            $db->setQuery($query);
            $succ = $db->query();
            if (!$succ) {
                KLog::log('Could not set payment id "'.$paymentId.'" for order "'.$orderId.'", because of an sql error: "'.$db->getErrorMsg().'"', 'error', KText::_('Could not change payment option.'));
                return false;
            } else {
                $this->unsetOrderRecord($orderId);
                return true;
            }
        }
    }

    /**
     * @param ConfigboxOrderData $orderRecord
     * @param int|string $paymentId
     * @return bool
     */
    public function isValidPaymentOption($orderRecord, $paymentId)
    {

        $availableOptions = $this->getOrderRecordPaymentOptions($orderRecord);
        $found = false;
        foreach ($availableOptions as $option) {
            if ($option->id == $paymentId) {
                $found = true;
            }
        }
        return $found;

    }

    /**
     * @param stdClass|ConfigboxPaymentmethodData $data With price, percentage, price_min and price_max
     * @param float|int|string $orderPrice What the percentage is taken of
     * @return float|int|string
     */
    public function calculatePaymentOptionPrice($data, $orderPrice)
    {

        // Add percentage of the order price
        $paymentPrice = round((float) $data->price + (float) $orderPrice * (float) $data->percentage / 100, 3);

        // Cap by min and max price
        if ($data->price_min != 0 && $paymentPrice < $data->price_min) {
            $paymentPrice = $data->price_min;
        }
        if ($data->price_max != 0 && $paymentPrice > $data->price_max) {
            $paymentPrice = $data->price_max;
        }

        return $paymentPrice;
    }

    /**
     * @param int|string $orderId
     * @param int|string $groupId
     * @param float|int|string $basePriceNet
     * @param ConfigboxCurrencyData $currency
     * @return ConfigboxDiscountData
     */
    public function getOrderRecordDiscount($orderId, $groupId, $basePriceNet, $currency)
    {

        /** @var ConfigboxDiscountData|null $discount */
        $discount = $this->askStore('overrideGetOrderRecordDiscount', $orderId, $groupId, $basePriceNet, $currency);

        if ($discount) {
            if ($discount->type == 'amount') {
                ConfigboxCurrencyHelper::appendCurrencyPrices($discount, $currency->multiplicator);
            }
            return $discount;
        }

        $query = 'SELECT * FROM `#__cbx_classic_order_user_groups` WHERE `order_id` = '.(int)$orderId.' AND `group_id` = '.(int)$groupId;
        $db = KenedoPlatform::getDb();
        $db->setQuery($query);
        /** @var ConfigboxGroupData $customerGroup */
        $customerGroup = $db->loadObject();

        $levelToTranslation = [1 => 80,2 => 81,3 => 82,4 => 83,5 => 84];
        for ($i = 1; $i <= 5; $i++) {
            $customerGroup->{'title_discount_'.$i} = ConfigboxCacheHelper::getOrderTranslation((int) $orderId, 'configbox_strings', $levelToTranslation[$i], (int) $groupId);
        }

        /** @var ConfigboxDiscountData $discount */
        $discount = ConfigboxCustomerGroupHelper::getDiscount($customerGroup, (float) $basePriceNet);

        return $discount;

    }

    /**
     * @param int|string $orderId
     * @param int|string $groupId
     * @param float|int|string $basePriceNet
     * @param ConfigboxCurrencyData $currency
     * @return ConfigboxDiscountData
     */
    public function getOrderRecordDiscountRecurring($orderId, $groupId, $basePriceNet, $currency)
    {

        /** @var ConfigboxDiscountData|null $discount */
        $discount = $this->askStore('overrideGetOrderRecordDiscountRecurring', $orderId, $groupId, $basePriceNet, $currency);

        if ($discount) {
            if ($discount->type == 'amount') {
                ConfigboxCurrencyHelper::appendCurrencyPrices($discount, $currency->multiplicator);
            }
            return $discount;
        }

        $query = 'SELECT * FROM `#__cbx_classic_order_user_groups` WHERE `order_id` = '.(int)$orderId.' AND `group_id` = '.(int)$groupId;
        $db = KenedoPlatform::getDb();
        $db->setQuery($query);
        $platformGroup = $db->loadObject();

        if (!$platformGroup) {
            $defaultGroupId = CbSettings::getInstance()->get('default_customer_group_id');
            $platformGroup = ConfigboxUserHelper::getGroupData($defaultGroupId);
        }

        /** @var ConfigboxGroupData $platformGroup */
        $levelToTranslation = [1 => 85,2 => 86,3 => 87,4 => 88,5 => 89];
        for ($i = 1; $i <= 5; $i++) {
            $platformGroup->{'title_discount_recurring_'.$i} = ConfigboxCacheHelper::getOrderTranslation((int) $orderId, 'configbox_strings', $levelToTranslation[$i], (int) $groupId);
        }

        /** @var ConfigboxDiscountData $discount */
        $discount = ConfigboxCustomerGroupHelper::getDiscountRecurring($platformGroup, (float) $basePriceNet);

        return $discount;

    }

    /**
     * @param string $function One of the functions a store can have in its customization
     * @param mixed ...$arguments
     * @return mixed What it answers, null when the store has none
     */
    protected function askStore($function, ...$arguments)
    {
        return is_callable($function) ? StoreCall::call($function, ...$arguments) : null;
    }

    /**
     * @param ConfigboxOrderData $orderRecord
     * @return stdClass See ConfigboxCouponData
     */
    public function getOrderRecordCouponData($orderRecord)
    {

        if (function_exists('overrideGetOrderRecordCouponData')) {
            /** @var stdClass $couponData */
            $couponData = overrideGetOrderRecordCouponData($orderRecord);
        } else {
            $couponData = new stdClass();
            $couponData->baseCouponDiscountNet = 0;
            $couponData->baseCouponDiscountTax = 0;
            $couponData->baseCouponDiscountGross = 0;
            $couponData->taxRate = 0;
        }

        ConfigboxCurrencyHelper::appendCurrencyPrices($couponData, $orderRecord->currency->multiplicator);

        return $couponData;

    }

    /**
     * @param int|string $orderId
     * @param int|string|null $taxClassId
     * @param ConfigboxUserData $orderAddress
     * @param bool $checkVatFree
     * @return float|int|string|false|null
     */
    public function &getOrderRecordTaxRate($orderId, $taxClassId, $orderAddress, $checkVatFree = true)
    {

        if (function_exists('getOverrideTaxRate')) {
            /** @var float|int|string|null $rate */
            $rate = getOverrideTaxRate($orderAddress);
            return $rate;
        }

        $countryId 	= (int)$orderAddress->shipping_country_id;
        $stateId 	= (int)$orderAddress->shipping_state_id;
        $countyId 	= (int)$orderAddress->shipping_county_id;
        $cityId 	= (int)$orderAddress->shipping_city_id;
        $taxClassId = (int)$taxClassId;

        // No tax class assigned (taxclass_id is 'required'=>0 on products) means no tax — return 0 rather
        // than treating it as a missing rate and raising a fatal 500. This mirrors the live pricing path
        // (ConfigboxPrices::getTaxRateForPlace() returns 0 for an empty class) and fixes checkout of an
        // untaxed product, which otherwise died in both the tax-rate and tax-code lookups. A local
        // variable is used because this method returns by reference.
        if ($taxClassId === 0) {
            $this->taxRateCache[$orderId][$countryId][$stateId][$countyId][$cityId][$taxClassId] = ['tax_rate' => 0, 'tax_code' => ''];
            $zeroRate = 0;
            return $zeroRate;
        }

        if (!isset($this->taxRateCache[$orderId][$countryId][$stateId][$countyId][$cityId][$taxClassId])) {

            // If this is VAT free, tax rate is zero in any case
            if ($checkVatFree && ConfigboxUserHelper::isVatFree($orderAddress, (int) $orderId)) {
                $this->taxRateCache[$orderId][$countryId][$stateId][$countyId][$cityId][$taxClassId] = ['tax_rate' => 0, 'tax_code' => ''];
            } else {

                // Taxed where the order was taxed (One-Stop Shop, ConfigboxOss): the store's own country for a sale
                // below the threshold - that country's rate, without the delivery's state or city. A tax the
                // customer is exempt from stays out (ConfigboxTaxExemption).
                $placeCountryId = $countryId;
                $placeStateId = $stateId;
                $placeCountyId = $countyId;
                $placeCityId = $cityId;
                $skip = [];
                if ($orderId) {
                    /** @var stdClass $treatment */
                    $treatment = ConfigboxTaxTreatment::forOrder((int) $orderId);
                    $taxedIn = (string) $treatment->taxationCountryCode;
                    if ($taxedIn !== '' && $taxedIn !== (string) $treatment->deliveryCountryCode && $taxedIn !== 'XI') {
                        $taxedInId = (int) ConfigboxCountryHelper::getCountryIdByCountry2Code($taxedIn);
                        if ($taxedInId) {
                            $placeCountryId = $taxedInId;
                            $placeStateId = $placeCountyId = $placeCityId = 0;
                        }
                    }
                    $skip = !empty($treatment->exemptTaxes) ? (array) $treatment->exemptTaxes : [];
                }

                $rate = $this->findOrderRateForPlace((int) $orderId, $taxClassId, $placeCountryId, $placeStateId, $placeCountyId, $placeCityId, $skip);

                if ($rate === null) {
                    KLog::log('Could not find tax rate for tax class id: '.$taxClassId, 'error', KText::_('Could not find tax rate for tax class id: "'.$taxClassId.'"'));
                    $noRate = false;
                    return $noRate;
                }

                $this->taxRateCache[$orderId][$countryId][$stateId][$countyId][$cityId][$taxClassId] = $rate;

            }
        }

        return $this->taxRateCache[$orderId][$countryId][$stateId][$countyId][$cityId][$taxClassId]['tax_rate'];

    }

    /**
     * The rate and the tax code an order's frozen rates (#__cbx_classic_order_tax_class_rates) give for a place.
     *
     * The most specific place with a rate of its own wins - city, county, state, country, then the class's
     * default rate - as in ConfigboxPrices::findRateForPlace(), so an order is taxed as its cart was. The code is
     * the most specific one entered; a place may carry a code without a rate (its rate is then NULL).
     *
     * Orders placed before migration 3.8.330 (`most_specific_wins` = 0) keep the rule they were placed with:
     * the state's row before the country's, plus the county's and the city's rate, the codes strung together.
     *
     * @param int $orderId
     * @param int $taxClassId
     * @param int $countryId
     * @param int $stateId
     * @param int $countyId
     * @param int $cityId
     * @param array<array-key, mixed> $skip The taxes the customer is exempt from
     * @return array{tax_rate: float|int|string|null, tax_code: string}|null null when the order has no such tax class
     */
    protected function findOrderRateForPlace($orderId, $taxClassId, $countryId, $stateId, $countyId, $cityId, $skip = [])
    {

        $db = KenedoPlatform::getDb();
        $db->setPreparedQuery('SELECT * FROM `#__cbx_classic_order_tax_class_rates` WHERE `order_id` = :orderId AND `tax_class_id` = :taxClassId', ['orderId' => (int) $orderId, 'taxClassId' => (int) $taxClassId]);
        $rows = $db->loadAssocList();

        if (!$rows) {
            return null;
        }

        $wanted = ['city_id' => (int) $cityId, 'county_id' => (int) $countyId, 'state_id' => (int) $stateId, 'country_id' => (int) $countryId];

        // The rows of this very place, the most specific first
        $places = [];
        foreach ($wanted as $column => $id) {
            foreach ($rows as $row) {
                if ($id !== 0 && (int) $row[$column] === $id) {
                    $places[$column] = $row;
                }
            }
        }

        // A rate made of two taxes (3.8.404): the rate charged is both (ConfigboxTaxRates::combine())
        $withSecond = function ($rate, $row, $prefix) use ($skip) {
            if ($rate === null || !array_key_exists($prefix.'tax2_rate', $row)) {
                return $rate;
            }
            $entry = ['tax_rate' => $rate, 'tax_name' => $row[$prefix.'tax_name'], 'tax2_name' => $row[$prefix.'tax2_name'],
                'tax2_rate' => $row[$prefix.'tax2_rate'], 'tax2_compound' => $row[$prefix.'tax2_compound']];
            $components = ConfigboxTaxRates::componentsOf($entry, $skip);
            return (count($components) > 1 || $skip) ? ConfigboxTaxRates::combine($components) : $rate;
        };

        $result = ['tax_rate' => $withSecond($rows[0]['default_tax_rate'], $rows[0], 'default_'), 'tax_code' => ''];

        if (!empty($rows[0]['most_specific_wins'])) {

            foreach ($places as $row) {
                if ($row['tax_rate'] !== null) {
                    $result['tax_rate'] = $withSecond($row['tax_rate'], $row, '');
                    break;
                }
            }

            foreach ($places as $row) {
                if ((string) $row['tax_code'] !== '') {
                    $result['tax_code'] = (string) $row['tax_code'];
                    break;
                }
            }

            return $result;

        }

        $base = isset($places['state_id']) ? $places['state_id'] : (isset($places['country_id']) ? $places['country_id'] : null);
        if ($base) {
            $result = ['tax_rate' => $base['tax_rate'], 'tax_code' => (string) $base['tax_code']];
        }

        foreach (['county_id', 'city_id'] as $column) {
            if (isset($places[$column])) {
                $result['tax_rate'] += (float) $places[$column]['tax_rate'];
                $result['tax_code'] .= (string) $places[$column]['tax_code'];
            }
        }

        return $result;

    }

    /**
     * Copies the store's tax rates to an order. Its totals are worked out from this copy on every view, so
     * a later change of a rate does not touch it.
     *
     * @param int $orderId
     * @return void
     */
    public function freezeTaxRates($orderId)
    {

        $db = KenedoPlatform::getDb();

        // The tax's name and a second tax (3.8.404) travel with the rates
        $second = ConfigboxUpdateHelper::tableFieldExists('#__cbx_classic_order_tax_class_rates', 'default_tax2_rate');
        $columns = $second ? ', `tax_name`, `tax2_name`, `tax2_rate`, `tax2_compound`, `default_tax_name`, `default_tax2_name`, `default_tax2_rate`, `default_tax2_compound`' : '';
        $values = $second ? ', tcr.`tax_name`, tcr.`tax2_name`, tcr.`tax2_rate`, IFNULL(tcr.`tax2_compound`, 0), tc.`tax_name`, tc.`tax2_name`, tc.`tax2_rate`, IFNULL(tc.`tax2_compound`, 0)' : '';

        $db->setPreparedQuery('
			INSERT INTO `#__cbx_classic_order_tax_class_rates`
			(`order_id`, `tax_class_id`, `city_id`, `county_id`, `state_id`, `country_id`, `tax_rate`, `default_tax_rate`, `tax_code`, `most_specific_wins`'.$columns.")
			SELECT :orderId, tc.`id`, IFNULL(tcr.`city_id`, 0), IFNULL(tcr.`county_id`, 0), IFNULL(tcr.`state_id`, 0), IFNULL(tcr.`country_id`, 0), tcr.`tax_rate`, tc.`default_tax_rate`, IFNULL(tcr.`tax_code`, ''), 1".$values.'
			FROM `#__cbx_tax_classes` AS tc
			LEFT JOIN `#__cbx_tax_class_rates` AS tcr ON tc.`id` = tcr.`tax_class_id`', ['orderId' => (int) $orderId]);
        $db->query();

        $this->freezeEuTableRates($orderId);

    }

    /**
     * The EU VAT rate table's rates (ConfigboxEuVatRates) as the order's own country rows: for each tax class with
     * an EU rate category, every member state without a rate of its own gets the table's rate of today - so the
     * order keeps it when the table changes.
     *
     * @param int $orderId
     * @return void
     */
    protected function freezeEuTableRates($orderId)
    {

        if (!ConfigboxUpdateHelper::tableFieldExists('#__cbx_tax_classes', 'eu_rate_category') || !ConfigboxUpdateHelper::tableExists('#__cbx_eu_vat_rate')) {
            return;
        }

        $db = KenedoPlatform::getDb();
        $db->setQuery("SELECT `id`, `eu_rate_category`, `default_tax_rate` FROM `#__cbx_tax_classes` WHERE `eu_rate_category` IS NOT NULL AND `eu_rate_category` <> ''");
        $classes = (array) $db->loadObjectList();
        if (!$classes) {
            return;
        }

        foreach ($classes as $class) {

            $db->setPreparedQuery(
                'SELECT `country_id`, `tax_rate` FROM `#__cbx_classic_order_tax_class_rates` WHERE `order_id` = :orderId AND `tax_class_id` = :classId AND `country_id` <> 0',
                ['orderId' => (int) $orderId, 'classId' => (int) $class->id]
            );
            $own = [];
            foreach ((array) $db->loadObjectList() as $row) {
                if ($row->tax_rate !== null) {
                    $own[(int) $row->country_id] = true;
                }
            }

            foreach (ConfigboxEuVatRates::COUNTRIES as $code) {
                $countryId = (int) ConfigboxCountryHelper::getCountryIdByCountry2Code($code === 'GR' ? 'GR' : $code);
                if (!$countryId || isset($own[$countryId])) {
                    continue;
                }
                $rate = ConfigboxEuVatRates::rateFor($code, (string) $class->eu_rate_category);
                if ($rate === null) {
                    continue;
                }
                $db->setPreparedQuery(
                    "INSERT INTO `#__cbx_classic_order_tax_class_rates` (`order_id`, `tax_class_id`, `city_id`, `county_id`, `state_id`, `country_id`, `tax_rate`, `default_tax_rate`, `tax_code`, `most_specific_wins`)
					VALUES (:orderId, :classId, 0, 0, 0, :countryId, :rate, :defaultRate, '', 1)",
                    ['orderId' => (int) $orderId, 'classId' => (int) $class->id, 'countryId' => $countryId, 'rate' => (float) $rate, 'defaultRate' => $class->default_tax_rate]
                );
                $db->query();
            }
        }
    }

    /**
     * @param int|string $orderId
     * @param int|string|null $taxClassId
     * @param ConfigboxUserData $orderAddress
     * @param bool $checkVatFree
     * @return string
     */
    public function getOrderRecordTaxCode($orderId, $taxClassId, $orderAddress, $checkVatFree = true)
    {

        $countryId 	= (int)$orderAddress->shipping_country_id;
        $stateId 	= (int)$orderAddress->shipping_state_id;
        $countyId 	= (int)$orderAddress->shipping_county_id;
        $cityId 	= (int)$orderAddress->shipping_city_id;
        $taxClassId = (int)$taxClassId;

        $this->getOrderRecordTaxRate($orderId, $taxClassId, $orderAddress, $checkVatFree);

        if (isset($this->taxRateCache[$orderId][$countryId][$stateId][$countyId][$cityId][$taxClassId]['tax_code'])) {
            return $this->taxRateCache[$orderId][$countryId][$stateId][$countyId][$cityId][$taxClassId]['tax_code'];
        } else {
            return '';
        }

    }

    /**
     * @param int|string|null $orderId null for the session's
     * @return ConfigboxUserData|null
     */
    public function getOrderAddress($orderId = null)
    {

        if ($orderId === null) {
            $orderId = $this->getId();
        }

        $orderAddress = ConfigboxUserHelper::getOrderAddress((int) $orderId);

        return $orderAddress;

    }

    /**
     * @param int|string|null $orderId null for the session's
     * @return bool
     */
    public function isVatFree($orderId = null)
    {

        if ($orderId === null) {
            $orderId = $this->getId();
        }

        $orderAddress = ConfigboxUserHelper::getOrderAddress((int) $orderId, false, false);
        if (!$orderAddress) {
            return false;
        }
        $isVatFree = ConfigboxUserHelper::isVatFree($orderAddress, (int) $orderId);

        return $isVatFree;

    }

    /**
     * @param int|string $status
     * @param int|string $orderId
     * @return bool
     * @throws KenedoSystemException When nothing takes the change, or something refuses it
     */
    public function setStatus($status, $orderId)
    {

        KLog::log('Issuing status change of order "'.$orderId. '" to "'.$status.'"', 'debug');

        /** @var array<mixed> $responses */
        $responses = KenedoObserver::triggerEvent('onConfigBoxSetStatus', [$orderId,$status]);

        // No plugin listening, or one that refused: either way the shop is misconfigured or broken and
        // the customer standing at checkout can do nothing about it, so the detail stays in the log.
        if (count($responses) == 0) {
            throw KenedoSystemException::logged('Could not update order status of order "'.$orderId.'" to "'.$status.'". No status update plugins are installed.');
        }

        foreach ($responses as $response) {
            if ($response === false) {
                throw KenedoSystemException::logged('Could not update order status of order "'.$orderId.'" to "'.$status.'". A status update plugin returned false.');
            }
        }

        // Cancelled or refunded: the tax returns correct it from now on (ConfigboxTaxReport)
        if (in_array((int) $status, ConfigboxTaxReport::reversalStatuses(), true)) {
            ConfigboxTaxReport::markReversed('classic', (int) $orderId);
        }

        return true;
    }

    /**
     * @param int|string|null $selected
     * @return string
     */
    public function getStatusDropDown($selected = null)
    {
        $statusCodes = $this->getOrderStatuses();
        $options = [];
        foreach ($statusCodes as $id => $status) {
            $options[$id] = $status->title;
        }

        return KenedoHtml::getSelectField('status', $options, ($selected === null) ? null : (string) $selected, null, false, 'make-me-chosen');
    }

    /**
     *
     * Creates all DB and file data for an order record and returns the ID
     *
     * @param ConfigboxCartData $cartDetails Cart details as it comes out of ConfigboxModelCart::getCartDetails()
     * @param int $status (optional) The status you want to set initially (will use the cartDetails status of omitted)
     * @return int|boolean id of the created order record, false on error
     */
    public function createOrderRecord($cartDetails, $status = null)
    {

        if (!is_object($cartDetails)) {
            KLog::log('Invalid cartDetails parameter passed. Parameter was "'.var_export($cartDetails, true).'".', 'error', KText::_('System error: Could not create checkout order because input data is invalid.'));
            return false;
        }

        $db = KenedoPlatform::getDb();

        try {
            $db->startTransaction();

            // See ConfigboxOrderData
            $orderRecord = new stdClass();

            // Set those 3 to NULL for now, will be updated in the end (for referential integrity, referenced rows need to be written first)
            $orderRecord->user_id 		= null;
            $orderRecord->delivery_id 	= null;
            $orderRecord->payment_id 	= null;
            $orderRecord->cart_id		= $cartDetails->id;
            $orderRecord->store_id 		= ConfigboxStoreHelper::getStoreId();
            $orderRecord->created_on 	= KenedoTimeHelper::getFormattedOnly('NOW', 'datetime');
            $orderRecord->paid 			= '0';
            $orderRecord->paid_on 		= null;
            $orderRecord->status 		= ($status !== null) ? $status : $cartDetails->status;
            $orderRecord->tax_rounding 	= ConfigboxOrderTaxRounding::forNewRecord($cartDetails, $orderRecord->status);
            $orderRecord->comment		= null;

            $orderRecord->custom_1 		= empty($cartDetails->custom_1) ? '' : $cartDetails->custom_1;
            $orderRecord->custom_2	 	= empty($cartDetails->custom_2) ? '' : $cartDetails->custom_2;
            $orderRecord->custom_3	 	= empty($cartDetails->custom_3) ? '' : $cartDetails->custom_3;
            $orderRecord->custom_4 		= empty($cartDetails->custom_4) ? '' : $cartDetails->custom_4;
            $orderRecord->custom_5 		= empty($cartDetails->custom_5) ? '' : $cartDetails->custom_5;
            $orderRecord->custom_6	 	= empty($cartDetails->custom_6) ? '' : $cartDetails->custom_6;
            $orderRecord->custom_7	 	= empty($cartDetails->custom_7) ? '' : $cartDetails->custom_7;
            $orderRecord->custom_8 		= empty($cartDetails->custom_8) ? '' : $cartDetails->custom_8;
            $orderRecord->custom_9 		= empty($cartDetails->custom_9) ? '' : $cartDetails->custom_9;
            $orderRecord->custom_10		= empty($cartDetails->custom_10) ? '' : $cartDetails->custom_10;

            $orderRecord->coupon_discount_net 	= empty($cartDetails->baseCouponDiscountNet) ? 0 : $cartDetails->baseCouponDiscountNet;

            $succ = $db->insertObject('#__cbx_classic_order_records', $orderRecord, 'id');

            // Just a double safety measure, insertObject would have thrown an exception already, this is just in case the method changes.
            if ($succ == false) {
                throw new Exception('Error on inserting order record. See error log file for more info');
            }

            /* COPY OVER THE USER GROUP INFORMATION - START */
            $query = 'SELECT * FROM `#__cbx_groups`';
            $db->setQuery($query);
            $groups = $db->loadObjectList();

            $values = [];
            foreach ($groups as $group) {

                ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 80, $group->id);
                ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 81, $group->id);
                ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 82, $group->id);
                ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 83, $group->id);
                ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 84, $group->id);

                ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 85, $group->id);
                ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 86, $group->id);
                ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 87, $group->id);
                ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 88, $group->id);
                ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 89, $group->id);

                $values[] = "(
					'".intval($orderRecord->id)."', 
					'".intval($group->id)."', 
					'".floatval($group->discount_start_1)."', 		'".floatval($group->discount_start_2)."', 		'".floatval($group->discount_start_3)."', 		'".floatval($group->discount_start_4)."', 		'".floatval($group->discount_start_5)."', 
					'".floatval($group->discount_factor_1)."', 		'".floatval($group->discount_factor_2)."', 		'".floatval($group->discount_factor_3)."', 		'".floatval($group->discount_factor_4)."', 		'".floatval($group->discount_factor_5)."',
					'".floatval($group->discount_amount_1)."', 		'".floatval($group->discount_amount_2)."', 		'".floatval($group->discount_amount_3)."', 		'".floatval($group->discount_amount_4)."', 		'".floatval($group->discount_amount_5)."',
					'".$db->getEscaped($group->discount_type_1)."', '".$db->getEscaped($group->discount_type_2)."', '".$db->getEscaped($group->discount_type_3)."', '".$db->getEscaped($group->discount_type_4)."', '".$db->getEscaped($group->discount_type_5)."',
					
					'".floatval($group->discount_recurring_start_1)."', 		'".floatval($group->discount_recurring_start_2)."', 		'".floatval($group->discount_recurring_start_3)."', 		'".floatval($group->discount_recurring_start_4)."', 		'".floatval($group->discount_recurring_start_5)."', 
					'".floatval($group->discount_recurring_factor_1)."', 		'".floatval($group->discount_recurring_factor_2)."', 		'".floatval($group->discount_recurring_factor_3)."', 		'".floatval($group->discount_recurring_factor_4)."', 		'".floatval($group->discount_recurring_factor_5)."',
					'".floatval($group->discount_recurring_amount_1)."', 		'".floatval($group->discount_recurring_amount_2)."', 		'".floatval($group->discount_recurring_amount_3)."', 		'".floatval($group->discount_recurring_amount_4)."', 		'".floatval($group->discount_recurring_amount_5)."',
					'".$db->getEscaped($group->discount_recurring_type_1)."', 	'".$db->getEscaped($group->discount_recurring_type_2)."', 	'".$db->getEscaped($group->discount_recurring_type_3)."', 	'".$db->getEscaped($group->discount_recurring_type_4)."', 	'".$db->getEscaped($group->discount_recurring_type_5)."',
					
					'".$db->getEscaped($group->title)."',
					
					'".$db->getEscaped($group->custom_1)."',
					'".$db->getEscaped($group->custom_2)."',
					'".$db->getEscaped($group->custom_3)."',
					'".$db->getEscaped($group->custom_4)."',
					
					'".$db->getEscaped($group->enable_checkout_order)."',
					'".$db->getEscaped($group->enable_see_pricing)."',
					'".$db->getEscaped($group->enable_save_order)."',
					'".$db->getEscaped($group->enable_request_quotation)."',
					
					'".$db->getEscaped($group->b2b_mode)."',
					'".intval($group->joomla_user_group_id)."',
					'".$db->getEscaped($group->quotation_download)."',
					'".$db->getEscaped($group->quotation_email)."'
			
				)";
            }

            if (count($values)) {

                $query = '
				INSERT INTO `#__cbx_classic_order_user_groups`
				(	`order_id`, 
					`group_id`, 
					`discount_start_1`, 	`discount_start_2`, 	`discount_start_3`, 	`discount_start_4`, 	`discount_start_5`, 
					`discount_factor_1`, 	`discount_factor_2`, 	`discount_factor_3`,	`discount_factor_4`, 	`discount_factor_5`, 
					`discount_amount_1`, 	`discount_amount_2`, 	`discount_amount_3`, 	`discount_amount_4`, 	`discount_amount_5`, 
					`discount_type_1`, 		`discount_type_2`, 		`discount_type_3`, 		`discount_type_4`, 		`discount_type_5`,
					
					`discount_recurring_start_1`, 	`discount_recurring_start_2`, 	`discount_recurring_start_3`, 	`discount_recurring_start_4`, 	`discount_recurring_start_5`, 
					`discount_recurring_factor_1`, 	`discount_recurring_factor_2`, 	`discount_recurring_factor_3`,	`discount_recurring_factor_4`, 	`discount_recurring_factor_5`, 
					`discount_recurring_amount_1`, 	`discount_recurring_amount_2`, 	`discount_recurring_amount_3`, 	`discount_recurring_amount_4`, 	`discount_recurring_amount_5`, 
					`discount_recurring_type_1`, 	`discount_recurring_type_2`, 	`discount_recurring_type_3`, 	`discount_recurring_type_4`, 	`discount_recurring_type_5`,
					
					`title`,
				
					`custom_1`,
					`custom_2`,
					`custom_3`,
					`custom_4`,
					
					`enable_checkout_order`,
					`enable_see_pricing`,
					`enable_save_order`,
					`enable_request_quotation`,
					
					`b2b_mode`,
					`joomla_user_group_id`,
					`quotation_download`,
					`quotation_email`
				
				)
				VALUES '.implode(",\n", $values);
                $db->setQuery($query);
                $db->query();

            }
            /* COPY OVER THE USER GROUP INFORMATION - END */

            /* STORE THE ORDER ADDRESS - START */
            $userData = ConfigboxUserHelper::getUser($cartDetails->user_id, true, true);

            // This method also adds copies of country/state/county/city/salutation data
            $success = ConfigboxUserHelper::setOrderAddress($orderRecord->id, $userData, false);

            if ($success == false) {
                throw new Exception('Error inserting order address record. See error log file for more info');
            }
            /* STORE THE ORDER ADDRESS - END */

            /* COPY OVER POSITION DATA AND CONNECTED DATA - START */

            foreach ($cartDetails->positions as $cartPosition) {

                /* INSERT POSITION - START */
                // See ConfigboxOrderPositionData
                $position = new stdClass();
                $position->order_id 		= $orderRecord->id;
                $position->product_id 		= $cartPosition->productData->id;
                $position->product_sku 		= $cartPosition->productData->sku;
                $position->product_image 	= '';
                $position->quantity 		= $cartPosition->quantity;
                $position->weight 			= $cartPosition->weight;
                $position->dispatch_time 	= $cartPosition->productData->dispatch_time;

                $position->product_base_price_overrides = $cartPosition->productData->baseprice_overrides;
                $position->product_base_price_recurring_overrides = $cartPosition->productData->baseprice_recurring_overrides;

                $position->taxclass_id 				= $cartPosition->productData->taxclass_id;
                $position->taxclass_recurring_id 	= $cartPosition->productData->taxclass_recurring_id;

                $position->product_base_price_net 			= $cartPosition->productData->basePriceNet;
                $position->product_base_price_recurring_net = $cartPosition->productData->basePriceRecurringNet;

                $position->price_net 			= $cartPosition->baseTotalUnreducedNet;
                $position->price_recurring_net 	= $cartPosition->baseTotalUnreducedRecurringNet;

                if (isset($cartPosition->productData->product_custom_1)) {
                    $position->product_custom_1 = $cartPosition->productData->product_custom_1;
                    $position->product_custom_2 = $cartPosition->productData->product_custom_2;
                    $position->product_custom_3 = $cartPosition->productData->product_custom_3;
                    $position->product_custom_4 = $cartPosition->productData->product_custom_4;
                } else {
                    $position->product_custom_1 = '';
                    $position->product_custom_2 = '';
                    $position->product_custom_3 = '';
                    $position->product_custom_4 = '';
                }

                // Copy over translatable product data
                ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 1, $cartPosition->productData->id); // Product Title
                ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 11, $cartPosition->productData->id); // Product Description
                ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 25, $cartPosition->productData->id); // Interval
                ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 26, $cartPosition->productData->id); // Price Label
                ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 31, $cartPosition->productData->id); // Price Recurring Label
                ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 52, $cartPosition->productData->id); // Product Custom 5
                ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 53, $cartPosition->productData->id); // Product Custom 6

                // The configuration code, frozen with the position, or why there is none
                foreach (ConfigboxConfigurationCodes::getDocumentColumns($cartPosition) as $column => $value) {
                    $position->$column = $value;
                }

                // Insert the position
                $db->insertObject('#__cbx_classic_order_positions', $position, 'id');

                /* CREATE AND SET THE PRODUCT IMAGE - START */
                $fileName = '';
                try {
                    $fileName = $this->createPositionImage($orderRecord->id, $position->id, $cartPosition);
                } catch (Exception $e) {
                    KLog::log('Position image creation failed, see other error log messages for details.', 'error');
                }

                if ($fileName) {
                    $position->product_image = $fileName;
                    $success = $db->updateObject('#__cbx_classic_order_positions', $position, 'id');
                    if ($success == false) {
                        throw new Exception('Error on updating product image URL in order position record. See log for more info');
                    }
                }

                /* CREATE AND SET THE PRODUCT IMAGE - END */

                /* INSERT POSITION - END */

                /* DEAL WITH CUSTOM PRODUCT TITLES - START */

                if ($position->id) {

                    // See if we got questions. If not, we can skip all that
                    if (count($cartPosition->selections)) {

                        // Get the languages
                        $languages = KenedoLanguageHelper::getActiveLanguages();

                        // Go through question..
                        foreach ($cartPosition->selections as $selection) {
                            // ..get question data..
                            $q = ConfigboxQuestion::getQuestion($selection->questionId);
                            // .. see if we got one that has the right setting
                            if ($q->asproducttitle) {

                                // Prepare the translations that are to be copied
                                $translations = [];

                                // Loop through the languages
                                foreach ($languages as $language) {

                                    // Questions with answers take the option's title
                                    if (count($q->answers)) {
                                        $text = ConfigboxCacheHelper::getTranslation('#__cbx_strings', 5, $selection->selection, $language->tag);
                                    }
                                    // Others the output value (get rid of HTML tags)
                                    else {
                                        $text = strip_tags((string) $selection->outputValue);
                                    }
                                    // Add it to the translations array
                                    $translations[$language->tag] = $text;

                                }

                                // Finally add the translations to the order's translations
                                ConfigboxCacheHelper::addTranslationsToOrder($orderRecord->id, 'configbox_strings', 79, $position->id, $translations);

                                // Skip searching through more questions
                                break;

                            }
                            unset($q);

                        }

                        unset($languages, $selection);

                    }

                }
                /* DEAL WITH CUSTOM PRODUCT TITLES - END */

                if (count($cartPosition->selections)) {

                    foreach ($cartPosition->selections as $selection) {

                        // See ConfigboxOrderPositionConfigurationData
                        $configuration = new stdClass();
                        $configuration->position_id 		= $position->id;
                        $configuration->price_net 			= $selection->basePriceNet;
                        $configuration->price_recurring_net = $selection->basePriceRecurringNet;
                        $configuration->question_id 		= $selection->questionId;
                        $configuration->question_type 		= $selection->type;
                        $configuration->value 				= $selection->selection;
                        $configuration->output_value 		= $selection->outputValue;
                        $configuration->question_code 		= '';
                        $configuration->weight 				= $selection->weight;

                        // Mind that if we got calculation overrides, then we make a calculation for each of them and
                        // store the results in the static price overrides. This is so that we keep on having no
                        // connection to product data (and save us from making copies of all calculation data and
                        // making a parallel system of calculating)

                        // Prepare the array for price overrides
                        $priceOverrides = [];

                        // Prepare an array with static overrides (make the keys group ids to make things easier later)
                        if ($selection->priceOverrides != '[]') {

                            $staticOverrides = $this->readPriceOverrides($selection->priceOverrides);

                            foreach ($staticOverrides as $staticOverride) {
                                $priceOverrides[$staticOverride['group_id']] = [
                                    'group_id' => $staticOverride['group_id'],
                                    'price' => $staticOverride['price'],
                                ];
                            }

                        }

                        // Now see if there are calculation overrides
                        if ($selection->priceCalculationOverrides != '[]') {
                            $overrides = $this->readCalculationOverrides($selection->priceCalculationOverrides);
                            // For each calculation override, calculate the result and store it in the static price override field
                            foreach ($overrides as $override) {
                                if ($override['calculation_id'] != null) {
                                    $selections = ConfigboxConfiguration::getInstance($position->id)->getSelections(false);
                                    $priceOverrides[$override['group_id']]['group_id'] = $override['group_id'];
                                    $priceOverrides[$override['group_id']]['price'] = ConfigboxCalculation::calculate($override['calculation_id'], $selection->questionId, $selection->selection, $selections);
                                }
                            }
                        }

                        // Finally, store all that stuff as JSOn again
                        $configuration->price_overrides				= json_encode($priceOverrides);

                        // Prepare the array for recurring price overrides
                        $priceOverrides = [];

                        // Prepare an array with static overrides (make the keys group ids to make things easier later)
                        if ($selection->priceRecurringOverrides != '[]') {

                            $staticOverrides = $this->readPriceOverrides($selection->priceRecurringOverrides);

                            foreach ($staticOverrides as $staticOverride) {
                                $priceOverrides[$staticOverride['group_id']] = [
                                    'group_id' => $staticOverride['group_id'],
                                    'price' => $staticOverride['price'],
                                ];
                            }

                        }

                        // Now see if there are calculation overrides
                        if ($selection->priceRecurringCalculationOverrides != '[]') {
                            $overrides = $this->readCalculationOverrides($selection->priceRecurringCalculationOverrides);
                            // For each calculation override, calculate the result and store it in the static price override field
                            foreach ($overrides as $override) {
                                if ($override['calculation_id'] != null) {
                                    $selections = ConfigboxConfiguration::getInstance($position->id)->getSelections(false);
                                    $priceOverrides[$override['group_id']]['price'] = ConfigboxCalculation::calculate($override['calculation_id'], $selection->questionId, $selection->selection, $selections);
                                }
                            }
                        }

                        // Finally, store all that stuff as JSOn again
                        $configuration->price_recurring_overrides 	= json_encode($priceOverrides);

                        ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 4, $configuration->question_id); // Question Title
                        ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 14, $configuration->question_id); // Question Description
                        ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 50, $configuration->question_id); // Question Translatable 1
                        ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 51, $configuration->question_id); // Question Translatable 2

                        $question = ConfigboxQuestion::getQuestion($selection->questionId);

                        // Asked once, OUTSIDE the branch below, because the question type is what knows how a
                        // selection turns into a SKU. For the built-in types that is still the picked answer's
                        // sku column, so the frozen value does not change; a custom type that derives a SKU from
                        // a free-entry selection now gets it onto the order line too, which reading
                        // `$answer->sku` in the if-branch could never do. Cast, don't branch: the column is
                        // varchar(255) NOT NULL DEFAULT '', and (string) NULL is exactly the '' both branches
                        // used to write.
                        $configuration->option_sku = (string) $question->getSku($selection->selection);

                        if (count($question->answers) && isset($question->answers[$selection->selection])) {

                            $answer = $question->answers[$selection->selection];

                            $configuration->answer_id = $selection->selection;
                            $configuration->option_image = $answer->option_image;

                            $configuration->option_custom_1 = $answer->option_custom_1;
                            $configuration->option_custom_2 = $answer->option_custom_2;
                            $configuration->option_custom_3 = $answer->option_custom_3;
                            $configuration->option_custom_4 = $answer->option_custom_4;

                            $configuration->assignment_custom_1 = $answer->assignment_custom_1;
                            $configuration->assignment_custom_2 = $answer->assignment_custom_2;
                            $configuration->assignment_custom_3 = $answer->assignment_custom_3;
                            $configuration->assignment_custom_4 = $answer->assignment_custom_4;

                            // Answer title/description/custom strings are keyed by the answer id
                            ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 5, $configuration->answer_id); // Answer Title
                            ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 15, $configuration->answer_id); // Answer Description
                            ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 28, $configuration->answer_id); // Answer Contract

                            // Copy translatable custom answer fields over
                            ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 60, $configuration->answer_id); // Answer Custom 5
                            ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 61, $configuration->answer_id); // Answer Custom 6

                        } else {
                            $configuration->answer_id = 0;
                            $configuration->option_image = '';

                            $configuration->option_custom_1 = '';
                            $configuration->option_custom_2 = '';
                            $configuration->option_custom_3 = '';
                            $configuration->option_custom_4 = '';

                            $configuration->assignment_custom_1 = '';
                            $configuration->assignment_custom_2 = '';
                            $configuration->assignment_custom_3 = '';
                            $configuration->assignment_custom_4 = '';
                        }

                        $configuration->question_custom_1 = $question->question_custom_1;
                        $configuration->question_custom_2 = $question->question_custom_2;
                        $configuration->question_custom_3 = $question->question_custom_3;
                        $configuration->question_custom_4 = $question->question_custom_4;

                        $configuration->show_in_overviews = intval($selection->showInOverviews);

                        $success = $db->insertObject('#__cbx_classic_order_configurations', $configuration, 'id');

                        if ($success == false) {
                            throw new Exception('Error on inserting order position configuration record. See log for more info');
                        }

                    }
                    /* INSERT EACH QUESTION - END */

                }

                // The materials of this position, frozen as the definition stands now - for a product
                // whose list is ready. Never throws: a materials problem is a marked line, not a lost
                // order. @see ConfigboxBomHelper::freezeForLegacyPosition
                // Not without the bill of materials add-on (ConfigboxBomHelper::isAvailable()).
                if (ConfigboxBomHelper::isAvailable()) {
                    ConfigboxBomHelper::freezeForLegacyPosition($orderRecord->id, $position->id, $cartPosition);
                }

            }

            /* COPY OVER POSITION DATA AND CONNECTED DATA - END */

            /* COPY OVER THE CURRENCY RATE INFORMATION - START */

            $query = "SELECT * FROM `#__cbx_currencies` WHERE `published` = '1' ORDER BY `ordering`";
            $db->setQuery($query);
            $currencies = $db->loadObjectList();

            $values = [];
            foreach ($currencies as $item) {
                ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 6, $item->id);
                $values[] = "('".intval($orderRecord->id)."', '".intval($item->id)."', '".intval($item->base)."', '".floatval($item->multiplicator)."', '".$db->getEscaped($item->symbol)."', '".$db->getEscaped($item->code)."', '".intval($item->default)."', '".intval($item->ordering)."', '".intval($item->published)."' )";
            }

            if (count($values)) {
                $query = '
				INSERT INTO `#__cbx_classic_order_currencies`
				(`order_id`, `id`, `base`, `multiplicator`, `symbol`, `code`, `default`, `ordering`, `published`)
				VALUES '.implode(",\n", $values);
                $db->setQuery($query);
                $db->query();
            }
            /* COPY OVER THE CURRENCY RATE INFORMATION - END */

            /* COPY OVER THE TAX RATE INFORMATION - START */
            $this->freezeTaxRates($orderRecord->id);
            /* COPY OVER THE TAX RATE INFORMATION - END */

            /* COPY OVER THE DELIVERY RECORDS - START */
            $query = "SELECT * FROM `#__cbx_shipping_methods` WHERE `published` = '1'";
            $db->setQuery($query);
            $shippingRates = $db->loadObjectList();

            $values = [];

            foreach ($shippingRates as $item) {
                ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 44, $item->shipper_id);
                ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 45, $item->id);
                $values[] = "('".intval($orderRecord->id)."', '".intval($item->id)."', '".intval($item->shipper_id)."', '".intval($item->zone_id)."', '".floatval($item->minweight)."', '".floatval($item->maxweight)."', '".intval($item->deliverytime)."', '".floatval($item->price)."', '".intval($item->taxclass_id)."', '".$db->getEscaped($item->external_id)."', '".intval($item->ordering)."' )";
            }

            if (count($values)) {
                $query = '
				INSERT INTO `#__cbx_classic_order_shipping_methods`
				(`order_id`, `id`, `shipper_id`, `zone_id`, `minweight`, `maxweight`, `deliverytime`, `price`, `taxclass_id`, `external_id`, `ordering`)
				VALUES '.implode(",\n", $values);
                $db->setQuery($query);
                $db->query();
            }
            /* COPY OVER THE DELIVERY RECORDS - END */

            /* COPY OVER THE PAYMENT RECORDS - START */
            $query = "SELECT * FROM `#__cbx_payment_methods` WHERE `published` = '1'";
            $db->setQuery($query);
            $paymentOptions = $db->loadObjectList();

            $values = [];
            foreach ($paymentOptions as $item) {
                ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 46, $item->id);
                ConfigboxCacheHelper::copyTranslationToOrder($orderRecord->id, '#__configbox_strings', 47, $item->id);
                // The order keeps the method's settings as they were (mode, merchant id), never its credentials:
                // connectors read those from the live method at payment time (ConfigboxPaymentSecrets).
                $frozenParams = ConfigboxPaymentSecrets::stripForOrder((string) $item->connector_name, (string) ($item->provider ?? ''), (string) $item->params);
                $values[] = "('".intval($orderRecord->id)."', '".intval($item->id)."', '".$db->getEscaped($item->connector_name)."', '".floatval($item->price)."', '".intval($item->taxclass_id)."', '".$db->getEscaped($frozenParams)."', '".intval($item->ordering)."', '".floatval($item->percentage)."', '".floatval($item->price_min)."', '".floatval($item->price_max)."' )";
            }

            if (count($values)) {
                $query = '
				INSERT INTO `#__cbx_classic_order_payment_methods`
				(`order_id`, `id`, `connector_name`, `price`, `taxclass_id`, `params`, `ordering`, `percentage`, `price_min`, `price_max`)
				VALUES '.implode(",\n", $values);
                $db->setQuery($query);
                $db->query();
            }
            /* COPY OVER THE PAYMENT RECORDS - END */

            // Store user, delivery and payment method id to order record
            $query = '
			UPDATE `#__cbx_classic_order_records` SET 
				`user_id` 		= '.intval($cartDetails->user_id).',
				`delivery_id` 	= '.(!empty($cartDetails->delivery->id) ? intval($cartDetails->delivery->id) : 'NULL').',
				`payment_id` 	= '.(!empty($cartDetails->payment->id) ? intval($cartDetails->payment->id) : 'NULL').'
			WHERE `id` = '.intval($orderRecord->id);

            $db->setQuery($query);
            $db->query();

        } catch (KenedoException $e) {
            $db->rollbackTransaction();
            throw $e;
        } catch (Exception $e) {
            $db->rollbackTransaction();
            throw KenedoSystemException::fromException($e, 'Creating the order record for the cart');
        }

        $db->commitTransaction();
        return $orderRecord->id;
    }

    /**
     * Writes (or overwrites) the position image and returns the file name (no full path).
     * @param int $orderRecordId
     * @param int $orderPositionId
     * @param ConfigboxCartPositionData $cartPosition
     * @return string $fileName File name (no full path)
     * @throws Exception
     */
    protected function createPositionImage($orderRecordId, $orderPositionId, $cartPosition)
    {

        $dirPositionImages = KenedoPlatform::p()->getDirDataCustomer().'/public/position_images';

        // Create the position images folder if necessary
        if (is_dir($dirPositionImages) == false) {
            $success = mkdir($dirPositionImages, 0755, true);
            if ($success == false) {
                KLog::log('Error copying product image. Could not create folder "'.$dirPositionImages.'". Make sure the containing folder is writable.', 'error');
                throw new Exception('Cannot create order, because the system cannot create the missing position image folder. See ConfigBox error log file for details.');
            }
        }

        // None made: the product image below
        if (ConfigboxVisualization::isGenerated($cartPosition->productData)) {
            $generated = ConfigboxProductImageHelper::createGeneratedImage($cartPosition->id, $dirPositionImages.'/'.$orderRecordId.'-'.$orderPositionId);
            if ($generated !== '') {
                return basename($generated);
            }
        }

        switch ($cartPosition->productData->visualization_type) {

            case 'none':
                // Any other value has no picture of its own either: 'shapediver' from a product package made
                // before 3.8.372, a retired choice of the store's, an empty value
            default:

                $sourcePath = (string) $cartPosition->productData->prod_image_path;
                $ext = KenedoFileHelper::getExtension($sourcePath);
                $destFileName = $orderRecordId.'-'.$orderPositionId.'.'.$ext;
                $destPath = $dirPositionImages.'/'.$destFileName;
                $success = copy($sourcePath, $destPath);

                if ($success == false) {
                    KLog::log('Error copying product image to order position image folder ("'.$sourcePath.'" to "'.$destPath.'".', 'error');
                    throw new Exception('Could not copy product image for use as position image. See ConfigBox error log file for details.');
                }
                return $destFileName;

            case 'composite':

                $ext = 'png';
                $destFileName = $orderRecordId.'-'.$orderPositionId.'.'.$ext;
                $destPath = $dirPositionImages.'/'.$destFileName;

                $success = ConfigboxProductImageHelper::createMergedVisualizationImage($cartPosition, $destPath);

                // Use the product image as fallback if no image could be created
                if ($success === false) {
                    $sourcePath = (string) $cartPosition->productData->prod_image_path;
                    $success = copy($sourcePath, $destPath);

                    if ($success == false) {
                        KLog::log('Error copying product image to order position image folder ("'.$sourcePath.'" to "'.$destPath.'".', 'error');
                        throw new Exception('Could not copy product image for use as position image. See ConfigBox error log file for details.');
                    }
                }
                return $destFileName;

        }

    }

    /**
     * Stores the Google Analytics Client ID (for transaction tracking in GA Enhanced Ecommerce and payment
     * tracking in regular Ecommerce). Used on checkout page.
     *
     * The consent answer is stored with it (tracking_consent): 1 = the visitor granted statistics in the store's
     * cookie banner, NULL = not asked (the store does not wait for consent). ObserverGoogleAnalytics sends the
     * purchase only with 1 while the store waits for consent.
     *
     * @param int $orderId
     * @param string $clientId
     * @param int|null $consent
     * @return void
     * @throws Exception In case the UPDATE query fails
     */
    public function storeGaClientId($orderId, $clientId, $consent = null)
    {

        $db = KenedoPlatform::getDb();
        $query = "UPDATE `#__cbx_classic_order_records` SET `ga_client_id` = '".$db->getEscaped($clientId)."'";
        if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_classic_order_records', 'tracking_consent')) {
            $query .= ', `tracking_consent` = '.(($consent === null) ? 'NULL' : (int) $consent);
        }
        $query .= ' WHERE `id` = '.intval($orderId);
        $db->setQuery($query);
        $db->query();

    }

}

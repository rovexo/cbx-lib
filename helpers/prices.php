<?php
class ConfigboxPrices {
	
	protected static $taxRateCache = NULL;

	protected static $taxClasses = NULL;

	/**
	 * Memoizes the return value for ConfigboxPrices::showNetPrices
	 *
	 * @var boolean|NULL
	 */
	protected static $showNetPrices = array();

	/**
	 * Memoizes the return value for ConfigboxPrices::pricesEnteredNet
	 *
	 * @var boolean|NULL
	 */
	protected static $pricesEnteredNet = NULL;

	/**
	 * Tells if prices in the system are entered as net prices
	 *
	 * @return bool
	 */
	public static function pricesEnteredNet() {

		if (self::$pricesEnteredNet === NULL) {

			if (KenedoPlatform::getName() == 'magento2') {
                $objectManager = \Magento\Framework\App\ObjectManager::getInstance();
                $scopeConfig = $objectManager->get('Magento\Framework\App\Config\ScopeConfigInterface');
                self::$pricesEnteredNet = ($scopeConfig->getValue('tax/calculation/price_includes_tax', \Magento\Store\Model\ScopeInterface::SCOPE_STORE)) ? false : true;
            }
			else {
				self::$pricesEnteredNet = true;
			}

		}

		return self::$pricesEnteredNet;

	}

	/**
	 * The one rule for net or gross display, given a customer group's tax display mode: a B2B group sees
	 * net prices, a B2C group gross ones - and B2B sees gross too when the store setting
	 * "Show gross prices to B2B customers too" (b2b_show_gross) is on.
	 *
	 * Takes the mode rather than a user so that views holding a group record (the cart's current group, an
	 * order's frozen one) decide the same way showNetPrices() does.
	 *
	 * A buyer who says they buy as a private person (ConfigboxBuyerType) sees gross prices even in a B2B group: the
	 * group still decides the price list and the discounts, only the display switches.
	 *
	 * @param int|string|bool $b2bMode   The group's b2b_mode
	 * @param string|null     $buyerType private | company | '' (not chosen) - ConfigboxBuyerType; null: not considered
	 * @return bool true for net, false for gross
	 */
	public static function groupShowsNet($b2bMode, $buyerType = null) {
		if (!$b2bMode) {
			return false;
		}
		if ($buyerType === ConfigboxBuyerType::TYPE_PRIVATE) {
			return false;
		}
		return !CbSettings::getInstance()->get('b2b_show_gross');
	}

	/**
	 * Forgets the memo of showNetPrices() - when the buyer type of the request changed (ConfigboxBuyerType::setCurrent()).
	 */
	public static function forgetShowNetPrices() {
		self::$showNetPrices = array();
	}

	/**
	 * Tells if prices shall be shown net (wherever the system does not show net/tax/gross): the customer
	 * group's B2B/B2C mode and the buyer type (ConfigboxBuyerType), through groupShowsNet().
	 *
	 * @param int|null $userId User ID (or NULL to have it auto-determined)
	 * @return bool
	 */
	public static function showNetPrices($userId = NULL) {

		if ($userId === NULL) {
			$userId = ConfigboxUserHelper::getUserId();
		}

		if (!isset(self::$showNetPrices[$userId])) {

			if (KenedoPlatform::getName() == 'magento2') {
				$objectManager = \Magento\Framework\App\ObjectManager::getInstance();
				$scopeConfig = $objectManager->get('Magento\Framework\App\Config\ScopeConfigInterface');
				$taxDisplayType = $scopeConfig->getValue('tax/display/type', \Magento\Store\Model\ScopeInterface::SCOPE_STORE);
				$showNet = ($taxDisplayType == 1);
				self::$showNetPrices[$userId] = $showNet;
			}
			else {
				// The buyer type of the person (the page's live choice for the current one): a private person sees gross
				$buyerType = ((int) $userId === (int) ConfigboxUserHelper::getUserId()) ? ConfigboxBuyerType::getCurrent() : ConfigboxBuyerType::forCbUser((int) $userId);
				self::$showNetPrices[$userId] = self::groupShowsNet(ConfigboxPermissionHelper::canGetB2BMode($userId), $buyerType);
			}

		}

		return self::$showNetPrices[$userId];
	}

	/**
	 * @param int $taxClassId See Backend -> Settings -> Tax Classes
	 *
	 * @return float $taxRate
	 */
	public static function getTaxRate($taxClassId) {

		// Magento: the rate Magento itself computed for the product page being shown (Observer\CbPrice,
		// controllers/m2configurator.php) - getTaxes() answers it. Anywhere else - an AI agent over MCP, the admin,
		// the console - no page set one, and returning that null priced everything at 0 % tax: a quote frozen from an
		// agent's configuration carried no tax at all. There ConfigBox's own tax class rate applies, as on
		// the other platforms.
		// A list of 1,000 products asks this for each of them, and the treatment behind it costs a millisecond or
		// two: the answer is kept for this request, for this tax class and this customer record as it is now (any
		// change to the record - address, VAT ID, group - is another key, and so is a change of the One-Stop Shop
		// setting). What else it reads drops it where it changes: a new VIES answer, the threshold counted again, a
		// changed tax rate or exemption (forgetTaxRates()).
		return self::getTaxes($taxClassId)->rate;
	}

	/**
	 * The taxes the current customer pays in a tax class: the combined rate getTaxRate() answers, and the taxes it is
	 * made of (ConfigboxTaxRates - GST + PST ...; none where no tax is due or on Magento's own rate).
	 *
	 * @param int $taxClassId
	 * @return object {rate: float, components: array[]}
	 */
	public static function getTaxes($taxClassId) {

		if (KenedoPlatform::getName() == 'magento2') {
			$sessionRate = KSession::get('cbtaxrate');
			if ($sessionRate !== null && $sessionRate !== '') {
				return (object) array('rate' => $sessionRate, 'components' => array());
			}
		}

		$user = ConfigboxUserHelper::getUser();

		// A list of 1,000 products asks this for each of them, and the treatment behind it costs a millisecond or
		// two: the answer is kept for this request, for this tax class and this customer record as it is now (any
		// change to the record - address, VAT ID, group - is another key, and so is a change of the One-Stop Shop
		// setting). What else it reads drops it where it changes: a new VIES answer, the threshold counted again, a
		// changed tax rate or exemption (forgetTaxRates()).
		$memoKey = (int) $taxClassId.'|'.(string) CbSettings::getInstance()->get('oss_mode').'|'.md5((string) json_encode($user));
		if (!array_key_exists($memoKey, self::$taxRateMemo)) {
			self::$taxRateMemo[$memoKey] = self::decideTaxes($taxClassId, $user);
		}

		return clone self::$taxRateMemo[$memoKey];
	}

	/**
	 * The tax of a line (a position's net, price times quantity) in a tax class for the current customer: rounded once
	 * to the cent - a rate of several taxes each tax on its own (ConfigboxTaxRates::taxOn()).
	 *
	 * @param float      $net
	 * @param int        $taxClassId
	 * @param float|null $rate the rate the line is taxed at, if not the class's for the customer
	 * @return float
	 */
	public static function getLineTax($net, $taxClassId, $rate = null) {
		$taxes = self::getTaxes($taxClassId);
		return ConfigboxTaxRates::taxOn($net, ($rate === null) ? $taxes->rate : $rate, $taxes->components, ConfigboxDiscountSplit::MINOR_UNIT_DECIMALS);
	}

	/** @var array memo of getTaxes() for this request (tax class and customer record => {rate, components}) */
	protected static $taxRateMemo = array();

	/**
	 * Forget what getTaxRate() remembered (ConfigboxTaxRates::forget() and ConfigboxTaxExemption::forget() call it,
	 * after a rate or an exemption changed in this request).
	 */
	public static function forgetTaxRates() {
		self::$taxRateMemo = array();
	}

	/**
	 * @param int    $taxClassId
	 * @param object $user ConfigboxUserHelper::getUser()
	 * @return float
	 */
	protected static function decideTaxRate($taxClassId, $user) {
		return self::decideTaxes($taxClassId, $user)->rate;
	}

	/**
	 * @param int    $taxClassId
	 * @param object $user ConfigboxUserHelper::getUser()
	 * @return object {rate, components}
	 */
	protected static function decideTaxes($taxClassId, $user) {

		$none = (object) array('rate' => 0, 'components' => array());
		$treatment = ConfigboxTaxTreatment::forCustomer($user);

		// A tax-exempt customer (ConfigboxTaxExemption) pays none, in a store in the EU or outside it
		if ($treatment->kind === ConfigboxTaxTreatment::CUSTOMER_EXEMPT) {
			return $none;
		}

		// A store outside the EU keeps the price rule it always had (getTaxRateForPlace() with the VAT ID).
		if (!ConfigboxTaxTreatment::storeAppliesEuRules()) {
			if (ConfigboxTaxTreatment::forPlace((int) $user->shipping_country_id, (string) $user->vat_number)->exempt) {
				return $none;
			}
			// NB: this passed $user->county (the county NAME, always intval 0) for ages - the county_id is what the lookup needs
			// (the price rule decided above; the treatment only brings a partial exemption)
			$priceTreatment = clone $treatment;
			$priceTreatment->exempt = false;
			$taxes = self::taxesForTreatment($taxClassId, $priceTreatment, $user->shipping_country_id, $user->shipping_state_id, $user->shipping_county_id, $user->shipping_city_id);
			return (object) array('rate' => $taxes->rate, 'components' => $taxes->components);
		}

		// VAT-free or not is ConfigboxTaxTreatment's call, on the whole customer record (billing country and
		// postcode included). The place lookup then follows the treatment: the delivery country's rate, or the
		// store's own country's for a consumer abroad while the One-Stop Shop does not apply (ConfigboxOss).
		if ($treatment->exempt) {
			return $none;
		}
		$taxes = self::taxesForTreatment($taxClassId, $treatment, $user->shipping_country_id, $user->shipping_state_id, $user->shipping_county_id, $user->shipping_city_id);
		return (object) array('rate' => $taxes->rate, 'components' => $taxes->components);
	}

	/**
	 * The taxes a tax class charges a customer with this treatment at their place of delivery (ConfigboxTaxRates):
	 * none when the treatment is VAT-free; the rate of the country the treatment is taxed in (taxationCountryCode -
	 * the store's own for a consumer abroad while the One-Stop Shop does not apply), down to the delivery state,
	 * county and city where that is the delivery country; without the taxes a partial exemption spares.
	 *
	 * @param int    $taxClassId
	 * @param object $treatment ConfigboxTaxTreatment's answer
	 * @param int    $countryId delivery place
	 * @param int    $stateId
	 * @param int    $countyId
	 * @param int    $cityId
	 * @param string $date      for the EU rate table, today if empty
	 * @return object {rate, components, source, countryCode} - rate 0 and no components when none is due
	 */
	public static function taxesForTreatment($taxClassId, $treatment, $countryId, $stateId = 0, $countyId = 0, $cityId = 0, $date = '') {

		$none = (object) array('rate' => 0.0, 'components' => array(), 'source' => 'exempt', 'countryCode' => '');

		if (!$taxClassId || ($treatment && $treatment->exempt)) {
			return $none;
		}

		$countryId = (int) $countryId;
		$stateId = (int) $stateId;
		$countyId = (int) $countyId;
		$cityId = (int) $cityId;

		$taxationCode = ($treatment && !empty($treatment->taxationCountryCode)) ? (string) $treatment->taxationCountryCode : '';
		$deliveryCode = ($treatment && !empty($treatment->deliveryCountryCode)) ? (string) $treatment->deliveryCountryCode : '';

		// Taxed in another country than the goods go to: that country's own rate, no state of it known
		if ($taxationCode !== '' && $taxationCode !== $deliveryCode && $taxationCode !== 'XI') {
			$countryId = (int) ConfigboxCountryHelper::getCountryIdByCountry2Code($taxationCode);
			$stateId = $countyId = $cityId = 0;
		}

		$options = array('date' => $date, 'skip' => ($treatment && !empty($treatment->exemptTaxes)) ? $treatment->exemptTaxes : array());
		$taxes = ConfigboxTaxRates::resolve((int) $taxClassId, $countryId, $stateId, $countyId, $cityId, $options);

		return $taxes ?: $none;
	}

	/**
	 * @param int $taxClassId
	 * @param int $countryId
	 * @param int $stateId
	 * @param int $countyId
	 * @param int $cityId
	 * @param string $vatIn
	 *
	 * @return float
	 */
	public static function getTaxRateForPlace($taxClassId, $countryId, $stateId, $countyId, $cityId, $vatIn) {

		// Avoid any complications from weak typing
		$taxClassId = intval($taxClassId);
		$countryId = intval($countryId);
		$stateId = intval($stateId);
		$countyId = intval($countyId);
		$cityId = intval($cityId);

		// VAT-free (export, intra-Community supply ...) - see ConfigboxTaxTreatment for the rules
		$treatment = ConfigboxTaxTreatment::forPlace($countryId, $vatIn);
		if ($treatment->exempt) {
			return 0;
		}

		// The rate of the country the treatment is taxed in (ConfigboxOss), with the second tax (ConfigboxTaxRates)
		return (float) self::taxesForTreatment($taxClassId, $treatment, $countryId, $stateId, $countyId, $cityId)->rate;

	}

	/**
	 * The rate set for a tax class at a place, before anybody asks whether the customer pays tax at all.
	 *
	 * The most specific place with a rate of its own wins: city, county, state, country, then the class's
	 * default rate (admin guide, commerce/set-up-taxes.md). Rates are never added - a US store enters the
	 * combined rate (state + county + city) on the most specific place. 0 is a rate: a tax-free city in a
	 * taxed state. A place whose field is empty has no rate and is passed over.
	 *
	 * Every live price asks here: products and the cart (getTaxRateForPlace()), Commerce quotes and orders
	 * (Commerce2FreezeService), delivery and payment fees (ConfigboxUserHelper::getTaxRate()). A classic
	 * order reads its own frozen rates by the same rule (ConfigboxModelOrderrecord::getOrderRecordTaxRate()).
	 *
	 * @param int $taxClassId
	 * @param int $countryId
	 * @param int $stateId
	 * @param int $countyId
	 * @param int $cityId
	 *
	 * @return float|null NULL when there is no such tax class
	 */
	public static function findRateForPlace($taxClassId, $countryId, $stateId, $countyId, $cityId) {

		// The taxes there, a second tax included - the combined rate is what is charged (ConfigboxTaxRates)
		$taxes = ConfigboxTaxRates::resolve((int) $taxClassId, (int) $countryId, (int) $stateId, (int) $countyId, (int) $cityId);

		return $taxes ? (float) $taxes->rate : null;

	}

	/**
	 * @param float   $price            Price of the item as entered in the backend (may be gross or net, depends on setting)
	 * @param boolean $getNet           If the price should come out net or gross
	 * @param int     $itemId           ID of either the product or element to look up the tax class ID
	 * @param int  $taxClassId See ConfigboxPrices::populateCache
	 *
	 * @return float
	 * @throws Exception
	 */
	protected static function getNormalizedPrice($price, $getNet, $itemId, $taxClassId) {

		// Gross prices kept the same across the EU (ConfigboxOss, setting oss_keep_gross): a consumer abroad, taxed at
		// their country's rate, gets the net that makes the gross a consumer at home pays
		if (self::pricesEnteredNet() == true && $taxClassId) {
			$factor = self::grossKeepFactor($taxClassId);
			if ($factor != 1.0) {
				$price = round($price * $factor, 4);
			}
		}

		if (self::pricesEnteredNet() == true && $getNet == true) {
			return $price;
		}
		elseif (self::pricesEnteredNet() == false && $getNet == false) {
			return $price;
		}
		elseif(self::pricesEnteredNet() == true && $getNet == false) {
			$taxRate = self::getTaxRate($taxClassId);
			$taxAmount = round($price / 100 * $taxRate, 2);
			return $price + $taxAmount;
		}
		elseif(self::pricesEnteredNet() == false && $getNet == true) {
			$taxRate = self::getTaxRate($taxClassId);
			// Tax amount is not rounded, because that will get us the right net from which you will
			// be able to get the right rounded tax amount and with that the matching and original gross amount.
			$taxAmount = $price / (100 + $taxRate) * $taxRate;
			$netAmount = round($price - $taxAmount, 3);
			return $netAmount;
		}
		else {
			throw new Exception('Wrong setting in pricing', 500);
		}
	
	}

	/**
	 * @param int  $productId      ID of the product
	 * @param null|boolean $getNet True for net, false for gross, NULL to auto-determine (will depend on customer group
	 *                             setting B2B mode.
	 * @param bool $inBaseCurrency If the price should be in base currency or in current currency
	 *
	 * @return float Product base price
	 */
	public static function getProductPrice($productId, $getNet = NULL, $inBaseCurrency = true) {

		if (!$productId) {
			return 0;
		}

		// Magento adds its own product price to what ConfigBox calculates, so on its pages ConfigBox's
		// figure must leave it out. Where ConfigBox states the final price itself, see getHostProductPrice().
		if (KenedoPlatform::getName() == 'magento2') {
		    return 0;
        }

		if ($getNet === NULL) {
			$getNet = ConfigboxPrices::showNetPrices();
		}

		$cacheData = ConfigboxCacheHelper::getPricingForProduct($productId);
		$taxClassId = $cacheData['taxClassIdByProduct'][$productId];


		$price = $cacheData['priceByProduct'][$productId];

		// Check for overrides
		$overrides = (array) $cacheData['priceOverridesByProduct'][$productId];
		if (count($overrides)) {
			$groupId = ConfigboxUserHelper::getGroupId();
			foreach ($overrides as $override) {
				if ($override['group_id'] == $groupId) {
					$price = $override['price'];
				}
			}
		}


		if ($inBaseCurrency == false) {
			$price *= ConfigboxCurrencyHelper::getCurrency()->multiplicator;
		}

		return self::getNormalizedPrice($price, $getNet, $productId, $taxClassId);
		
	}

	/**
	 * The price of the product itself where the HOST shop keeps it (Magento: the catalog price of the
	 * product the ConfigBox product is sold as, for the current customer). getProductPrice() leaves it out
	 * there, because the host adds it on its own pages. Every figure ConfigBox states without the host - a
	 * quote or order line, what an agent or an API client is told - has to include it.
	 *
	 * Optional platform method getHostProductPriceNet(); without one the product price is ConfigBox's own
	 * and there is nothing to add.
	 *
	 * @param int $productId
	 * @param int $quantity The host may have quantity prices
	 * @return float[] net, gross: one piece in base currency; both 0.0 when the host has no price of its own
	 */
	public static function getHostProductPrice($productId, $quantity = 1) {

		$platform = KenedoPlatform::p();

		if (!$productId || !method_exists($platform, 'getHostProductPriceNet')) {
			return array('net' => 0.0, 'gross' => 0.0);
		}

		$net = round((float) $platform->getHostProductPriceNet((int) $productId, max(1, (int) $quantity)), 4);

		return array('net' => $net, 'gross' => ($net != 0.0) ? (float) self::getPositionPriceGross($net, (int) $productId) : 0.0);
	}

	/** @var array[] cart position id => net, discount: setHostLines() */
	protected static $hostLines = array();

	/**
	 * What the host shop charges for the positions made from its own cart. withHostProductPrice() then uses
	 * these instead of adding the product price to ConfigBox's figure - cart rules and the like are only in
	 * the host's cart - and the cart takes each position's share of the customer group's discount from here
	 * instead of working it out again. For this request.
	 *
	 * @param array[] $lines cart position id => net (for the position's quantity, in base currency, the host's
	 *                       own discounts taken off) and discount (the customer group's, net, positive)
	 * @return void
	 */
	public static function setHostLines(array $lines) {
		self::$hostLines = $lines + self::$hostLines;
	}

	/**
	 * A cart position with the host's product price in its totals (getHostProductPrice()). A copy: the
	 * position itself is what the host's cart is priced from. Where the host keeps no product price, and
	 * for a copy that has it already, the same object comes back.
	 *
	 * The positions of ConfigboxModelCart::getCartDetails() have been through here, before the customer
	 * group's discount was worked out. Only for a position from anywhere else is there something to do.
	 *
	 * @param object $position From ConfigboxModelCart::getCartDetails()
	 * @return object
	 */
	public static function withHostProductPrice($position) {

		if (!empty($position->hasHostProductPrice) || !isset($position->baseTotalUnreducedNet)) {
			return $position;
		}

		if (isset($position->id, self::$hostLines[(int) $position->id])) {

			$line = self::$hostLines[(int) $position->id];
			$net = round((float) $line['net'], 4);
			$gross = (float) self::getPositionPriceGross($net, (int) $position->prod_id);

			$copy = clone $position;
			$copy->hasHostProductPrice = true;
			$copy->hostDiscountNet = -(float) $line['discount'];
			$copy->baseTotalUnreducedNet = $net;
			$copy->baseTotalUnreducedTax = $gross - $net;
			$copy->baseTotalUnreducedGross = $gross;

			return $copy;
		}

		$quantity = max(1, (int) $position->quantity);
		$price = self::getHostProductPrice((int) $position->prod_id, $quantity);

		if ($price['net'] == 0.0) {
			return $position;
		}

		// The tax of the line, not of one piece times the quantity: rounded once.
		$net = round($price['net'] * $quantity, 4);
		$gross = (float) self::getPositionPriceGross($net, (int) $position->prod_id);

		$copy = clone $position;
		$copy->hasHostProductPrice = true;

		foreach (array('baseTotalUnreduced', 'baseTotalReduced') as $total) {
			foreach (array('Net' => $net, 'Tax' => $gross - $net, 'Gross' => $gross) as $part => $amount) {
				if (isset($copy->{$total.$part})) {
					$copy->{$total.$part} += $amount;
				}
			}
		}

		return $copy;
	}

	/**
	 * @param int  $productId      ID of the product
	 * @param null|boolean $getNet True for net, false for gross, NULL to auto-determine (will depend on customer group
	 *                             setting B2B mode.
	 * @param bool $inBaseCurrency If the price should be in base currency or in current currency
	 *
	 * @return float Product recurring base price
	 */
	public static function getProductPriceRecurring($productId, $getNet = NULL, $inBaseCurrency = true) {

		if (!$productId) {
			return 0;
		}
		
		if ($getNet === NULL) {
			$getNet = ConfigboxPrices::showNetPrices();
		}

		$cacheData = ConfigboxCacheHelper::getPricingForProduct($productId);
		
		$price = $cacheData['priceRecurringByProduct'][$productId];

		// Check for overrides
		$overrides = (array) $cacheData['priceRecurringOverridesByProduct'][$productId];
		if (count($overrides)) {
			$groupId = ConfigboxUserHelper::getGroupId();
			foreach ($overrides as $override) {
				if ($override['group_id'] == $groupId) {
					$price = $override['price'];
				}
			}
		}

		if ($inBaseCurrency == false) {
			$price *= ConfigboxCurrencyHelper::getCurrency()->multiplicator;
		}

		$taxClassId = $cacheData['taxClassIdByProductRecurring'][$productId];
		
		return self::getNormalizedPrice($price, $getNet, $productId, $taxClassId);
		
	}

	/**
	 * @param float $baseTotalNet
	 * @param int $productId
	 * @param bool $inBaseCurrency
	 * @return float Gross position total
	 */
	public static function getPositionPriceGross($baseTotalNet, $productId, $inBaseCurrency = true) {

		if (!$inBaseCurrency) {
			$baseTotalNet *= ConfigboxCurrencyHelper::getCurrency()->multiplicator;
		}

		$cacheData = ConfigboxCacheHelper::getPricingForProduct($productId);
		$taxClassId = $cacheData['taxClassIdByProduct'][$productId];

		// Rounded once for the line - a rate of several taxes (GST + PST) each tax on its own (ConfigboxTaxRates::taxOn())
		$taxAmount = self::getLineTax($baseTotalNet, $taxClassId, self::getTaxRate($taxClassId));
		$grossOrderPrice = $baseTotalNet + $taxAmount;
		return $grossOrderPrice;

	}

	/**
	 * @param float $baseTotalNet
	 * @param int $productId
	 * @param bool $inBaseCurrency
	 * @return float Gross position total recurring
	 */
	public static function getPositionPriceRecurringGross($baseTotalNet, $productId, $inBaseCurrency = true) {

		if (!$inBaseCurrency) {
			$baseTotalNet *= ConfigboxCurrencyHelper::getCurrency()->multiplicator;
		}

		$cacheData = ConfigboxCacheHelper::getPricingForProduct($productId);
		$taxClassId = $cacheData['taxClassIdByProductRecurring'][$productId];

		$grossOrderPrice = $baseTotalNet + self::getLineTax($baseTotalNet, $taxClassId, self::getTaxRate($taxClassId));
		return $grossOrderPrice;

	}

	/**
	 * @param int  $productId      ID of the product
	 * @param null|boolean $getNet True for net, false for gross, NULL to auto-determine (will depend on customer group
	 *                             setting B2B mode.
	 * @param bool $inBaseCurrency If the price should be in base currency or in current currency
	 *
	 * @return float Product base was price
	 */
	public static function getProductWasPrice($productId, $getNet = NULL, $inBaseCurrency = true) {
	
		if ($getNet === NULL) {
			$getNet = ConfigboxPrices::showNetPrices();
		}

		$cacheData = ConfigboxCacheHelper::getPricingForProduct($productId);
	
		$price = $cacheData['wasPriceByProduct'][$productId];
	
		if (!$inBaseCurrency) {
			$price *= ConfigboxCurrencyHelper::getCurrency()->multiplicator;
		}

		$taxClassId = $cacheData['taxClassIdByProduct'][$productId];

		return self::getNormalizedPrice($price, $getNet, $productId, $taxClassId);
	
	}

	/**
	 * @param int  $productId      ID of the product
	 * @param null|boolean $getNet True for net, false for gross, NULL to auto-determine (will depend on customer group
	 *                             setting B2B mode.
	 * @param bool $inBaseCurrency If the price should be in base currency or in current currency
	 *
	 * @return float Product recurring base was price
	 */
	public static function getProductWasPriceRecurring($productId, $getNet = NULL, $inBaseCurrency = true) {
	
		if ($getNet === NULL) {
			$getNet = ConfigboxPrices::showNetPrices();
		}

		$cacheData = ConfigboxCacheHelper::getPricingForProduct($productId);
	
		$price = $cacheData['wasPriceRecurringByProduct'][$productId];
	
		if (!$inBaseCurrency) {
			$price *= ConfigboxCurrencyHelper::getCurrency()->multiplicator;
		}

		$taxClassId = $cacheData['taxClassIdByProductRecurring'][$productId];
	
		return self::getNormalizedPrice($price, $getNet, $productId, $taxClassId);
	
	}

	/**
	 * @param int  $questionId     ID of the question
	 * @param null|boolean $getNet True for net, false for gross, NULL to auto-determine (will depend on customer group
	 *                             setting B2B mode.
	 * @param bool $inBaseCurrency If the price should be in base currency or in current currency
	 *
	 * @param string[] $selections The selections to price, keyed by question id (the shape of
	 *                             ConfigboxConfiguration::getSelections()). Required: a caller says
	 *                             which set it prices, so a rule on a preview, a formula, or a read for
	 *                             another cart position never gets the session's set by accident. For
	 *                             the live configuration pass ConfigboxConfiguration::getInstance()->getSelections()
	 *                             - or use ConfigboxQuestion::getPrice() / ConfigboxAnswer::getPrice(),
	 *                             which do that for you.
	 *
	 * @return float Question price in the given (or the current) configuration
	 */
	public static function getQuestionPrice($questionId, array $selections, $getNet = NULL, $inBaseCurrency = true) {

		if ($getNet === NULL) {
			$getNet = ConfigboxPrices::showNetPrices();
		}

		$productId = ConfigboxAssignmentsHelper::getProductIdForQuestion($questionId);

		$cacheData = ConfigboxCacheHelper::getPricingForProduct($productId);

		if (isset($cacheData['calcModelByQuestion'][$questionId])) {
			$price = ConfigboxCalculation::calculate( $cacheData['calcModelByQuestion'][$questionId], $questionId, NULL, $selections);

			if (!$inBaseCurrency) {
				$price *= ConfigboxCurrencyHelper::getCurrency()->multiplicator;
			}

			$taxClassId = $cacheData['taxClassIdByQuestion'][$questionId];

			return self::getNormalizedPrice($price, $getNet, $questionId, $taxClassId);

		}
		else {

			// The question's own selection in the set
			$selection = isset($selections[$questionId]) ? $selections[$questionId] : NULL;
			// If there is one..
			if ($selection) {
				//.. get the question..
				$question = ConfigboxQuestion::getQuestion($questionId);
				//.. see if it has predefined answers and the selection seems to refer to it
				if (count($question->answers) && !empty($question->answers[$selection])) {
					// .. if so, get pricing for that answer
					return self::getAnswerPrice($selection, $questionId, $selections, $getNet, $inBaseCurrency);
				}

			}

			return 0;

		}

	}

	/**
	 * @param int  $questionId     ID of the question
	 * @param null|boolean $getNet True for net, false for gross, NULL to auto-determine (will depend on customer group
	 *                             setting B2B mode.
	 * @param bool $inBaseCurrency If the price should be in base currency or in current currency
	 *
	 * @param string[] $selections The selections to price, keyed by question id (the shape of
	 *                             ConfigboxConfiguration::getSelections()). Required: a caller says
	 *                             which set it prices, so a rule on a preview, a formula, or a read for
	 *                             another cart position never gets the session's set by accident. For
	 *                             the live configuration pass ConfigboxConfiguration::getInstance()->getSelections()
	 *                             - or use ConfigboxQuestion::getPrice() / ConfigboxAnswer::getPrice(),
	 *                             which do that for you.
	 *
	 * @return float Question recurring price in the given (or the current) configuration
	 */
	public static function getQuestionPriceRecurring($questionId, array $selections, $getNet = NULL, $inBaseCurrency = true) {

		if ($getNet === NULL) {
			$getNet = ConfigboxPrices::showNetPrices();
		}

		$productId = ConfigboxAssignmentsHelper::getProductIdForQuestion($questionId);

		$cacheData = ConfigboxCacheHelper::getPricingForProduct($productId);

		if (isset($cacheData['calcModelRecurringByQuestion'][$questionId])) {
			$price = ConfigboxCalculation::calculate( $cacheData['calcModelRecurringByQuestion'][$questionId] , $questionId, NULL, $selections);
			if (!$inBaseCurrency) {
				$price *= ConfigboxCurrencyHelper::getCurrency()->multiplicator;
			}
			$taxClassId = $cacheData['taxClassIdByQuestionRecurring'][$questionId];
			return self::getNormalizedPrice($price, $getNet, $questionId, $taxClassId);

		}
		else {

			// The question's own selection in the set
			$selection = isset($selections[$questionId]) ? $selections[$questionId] : NULL;
			// If there is one..
			if ($selection) {
				//.. get the question..
				$question = ConfigboxQuestion::getQuestion($questionId);
				//.. see if it has predefined answers and the selection seems to refer to it
				if (count($question->answers) && !empty($question->answers[$selection])) {
					// .. if so, get pricing for that answer
					return self::getAnswerPriceRecurring($selection, $questionId, $selections, $getNet, $inBaseCurrency);
				}

			}

			return 0;

		}

	}

	/**
	 * @param int  $answerId       ID of the answer
	 * @param int  $questionId     ID of the element (redundant but speeds things up a bit)
	 * @param null|boolean $getNet True for net, false for gross, NULL to auto-determine (will depend on customer group
	 *                             setting B2B mode.
	 * @param bool $inBaseCurrency If the price should be in base currency or in current currency
	 *
	 * @param string[] $selections The selections to price, keyed by question id (the shape of
	 *                             ConfigboxConfiguration::getSelections()). Required: a caller says
	 *                             which set it prices, so a rule on a preview, a formula, or a read for
	 *                             another cart position never gets the session's set by accident. For
	 *                             the live configuration pass ConfigboxConfiguration::getInstance()->getSelections()
	 *                             - or use ConfigboxQuestion::getPrice() / ConfigboxAnswer::getPrice(),
	 *                             which do that for you.
	 *
	 * @return float Answer price in the given (or the current) configuration
	 */
	public static function getAnswerPrice($answerId, $questionId, array $selections, $getNet = NULL, $inBaseCurrency = true) {

		// In case nothing specific was requested, check if we want net prices out
		if ($getNet === NULL) {
			$getNet = ConfigboxPrices::showNetPrices();
		}

		// Prepare some stuff
		$productId = ConfigboxAssignmentsHelper::getProductIdForAnswer($answerId);
		$cacheData = ConfigboxCacheHelper::getPricingForProduct($productId);

		// First check if we got a price calculation for the answer
		$calculationId = NULL;

		// See if there is a calculation id set
		if (isset($cacheData['calcModelByAnswer'][$answerId])) {
			$calculationId = $cacheData['calcModelByAnswer'][$answerId]['calcmodel'];
		}

		// Then check if there are overrides - mind that a calculation override can say 0 (or NULL) and it means
		// that no calculation should be used for this group.
		if (isset($cacheData['priceCalculationOverridesByAnswer'][$answerId])) {
			$overrides = $cacheData['priceCalculationOverridesByAnswer'][$answerId];
			$groupId = ConfigboxUserHelper::getGroupId();
			foreach ($overrides as $override) {
				if ($override['group_id'] == $groupId) {
					$calculationId = $override['calculation_id'];
				}
			}
		}

		// Now we know about calculations - if there is one, do the calculation..
		if ($calculationId) {

			$regardingQuestionId = isset($cacheData['calcModelByAnswer'][$answerId]['regardingQuestion']) ? $cacheData['calcModelByAnswer'][$answerId]['regardingQuestion'] : $questionId;
			$price = ConfigboxCalculation::calculate($calculationId, $regardingQuestionId, $answerId, $selections);

		}
		// ..otherwise check for a static price (and group price overrides)
		else {

			$price = isset($cacheData['priceByAnswer'][$answerId]) ? $cacheData['priceByAnswer'][$answerId] : 0;

			// Check for overrides
			$overrides = isset($cacheData['priceOverridesByAnswer'][$answerId]) ? $cacheData['priceOverridesByAnswer'][$answerId] : array();
			if (!empty($overrides)) {
				$groupId = ConfigboxUserHelper::getGroupId();
				foreach ($overrides as $override) {
					if ($override['group_id'] == $groupId) {
						$price = $override['price'];
					}
				}
			}

		}

		// Convert to the 'current' currency if requested
		if ($inBaseCurrency == false) {
			$price *= ConfigboxCurrencyHelper::getCurrency()->multiplicator;
		}

		// Get the tax class ID used in that product
		$taxClassId = $cacheData['taxClassIdByQuestion'][$questionId];

		// Get the price out correctly
		return self::getNormalizedPrice($price, $getNet, $questionId, $taxClassId);

	}

	/**
	 * @param int  $answerId       ID of the answer
	 * @param int  $questionId     ID of the element (redundant but speeds things up a bit)
	 * @param null|boolean $getNet True for net, false for gross, NULL to auto-determine (will depend on customer group
	 *                             setting B2B mode.
	 * @param bool $inBaseCurrency If the price should be in base currency or in current currency
	 *
	 * @param string[] $selections The selections to price, keyed by question id (the shape of
	 *                             ConfigboxConfiguration::getSelections()). Required: a caller says
	 *                             which set it prices, so a rule on a preview, a formula, or a read for
	 *                             another cart position never gets the session's set by accident. For
	 *                             the live configuration pass ConfigboxConfiguration::getInstance()->getSelections()
	 *                             - or use ConfigboxQuestion::getPrice() / ConfigboxAnswer::getPrice(),
	 *                             which do that for you.
	 *
	 * @return float Answer recurring price in the given (or the current) configuration
	 */
	public static function getAnswerPriceRecurring($answerId, $questionId, array $selections, $getNet = NULL, $inBaseCurrency = true) {

		// In case nothing specific was requested, check if we want net prices out
		if ($getNet === NULL) {
			$getNet = ConfigboxPrices::showNetPrices();
		}

		// Prepare some stuff
		$productId = ConfigboxAssignmentsHelper::getProductIdForAnswer($answerId);
		$cacheData = ConfigboxCacheHelper::getPricingForProduct($productId);

		// First check if we got a price calculation for the answer
		$calculationId = NULL;

		// See if there is a calculation id set
		if (isset($cacheData['calcModelRecurringByAnswer'][$answerId])) {
			$calculationId = $cacheData['calcModelRecurringByAnswer'][$answerId]['calcmodelRecurring'];
		}

		// Then check if there are overrides
		if (isset($cacheData['priceRecurringCalculationOverridesByAnswer'][$answerId])) {
			$overrides = $cacheData['priceRecurringCalculationOverridesByAnswer'][$answerId];
			$groupId = ConfigboxUserHelper::getGroupId();
			foreach ($overrides as $override) {
				if ($override['group_id'] == $groupId) {
					$calculationId = $override['calculation_id'];
				}
			}
		}

		// Now we know about calculations - if there is one, do the calculation..
		if ($calculationId) {

			$regardingQuestionId = isset($cacheData['calcModelRecurringByAnswer'][$answerId]['regardingQuestion']) ? $cacheData['calcModelRecurringByAnswer'][$answerId]['regardingQuestion'] : $questionId;
			$price = ConfigboxCalculation::calculate($calculationId, $regardingQuestionId, $answerId, $selections);

		}
		// ..otherwise check for a static price (and group price overrides)
		else {

			$price = isset($cacheData['priceRecurringByAnswer'][$answerId]) ? $cacheData['priceRecurringByAnswer'][$answerId] : 0;

			// Check for overrides
			$overrides = isset($cacheData['priceRecurringOverridesByAnswer'][$answerId]) ? $cacheData['priceRecurringOverridesByAnswer'][$answerId] : array();
			if (!empty($overrides)) {
				$groupId = ConfigboxUserHelper::getGroupId();
				foreach ($overrides as $override) {
					if ($override['group_id'] == $groupId) {
						$price = $override['price'];
					}
				}
			}

		}

		// Convert to the 'current' currency if requested
		if ($inBaseCurrency == false) {
			$price *= ConfigboxCurrencyHelper::getCurrency()->multiplicator;
		}

		// Get the tax class ID used in that product
		$taxClassId = $cacheData['taxClassIdByQuestionRecurring'][$questionId];

		// Get the price out correctly
		return self::getNormalizedPrice($price, $getNet, $questionId, $taxClassId);

	}

	/**
	 * @param int          $answerId       ID of the answer
	 * @param int          $questionId     ID of the question (redundant but speeds things up a bit)
	 * @param null|bool    $getNet         True for net, false for gross, NULL to auto-determine (will depend on
	 *                                     customer group setting B2B mode.
	 * @param bool         $inBaseCurrency If the price should be in base currency or in current currency
	 *
	 * @return float Option assignment was price in the current configuration
	 */
	public static function getAnswerWasPrice($answerId, $questionId, $getNet = NULL, $inBaseCurrency = true) {

		if ($getNet === NULL) {
			$getNet = ConfigboxPrices::showNetPrices();
		}

		$productId = ConfigboxAssignmentsHelper::getProductIdForAnswer($answerId);
		$cacheData = ConfigboxCacheHelper::getPricingForProduct($productId);

		$price = isset($cacheData['wasPriceByAnswer'][$answerId]) ? $cacheData['wasPriceByAnswer'][$answerId] : 0;

		if (!$inBaseCurrency) {
			$price *= ConfigboxCurrencyHelper::getCurrency()->multiplicator;
		}

		$taxClassId = $cacheData['taxClassIdByQuestion'][$questionId];

		return self::getNormalizedPrice($price, $getNet, $questionId, $taxClassId);

	}

	/**
	 * @param int          $answerId       ID of the option assignment
	 * @param int          $questionId     Element ID of the option assignment (redundant but speeds things up a bit)
	 * @param null|boolean $getNet         True for net, false for gross, NULL to auto-determine (will depend on
	 *                                     customer group setting B2B mode.
	 * @param bool         $inBaseCurrency If the price should be in base currency or in current currency
	 *
	 * @return float Option assignment recurring was price in the current configuration
	 */
	public static function getAnswerWasPriceRecurring($answerId, $questionId, $getNet = NULL, $inBaseCurrency = true) {

		if ($getNet === NULL) {
			$getNet = ConfigboxPrices::showNetPrices();
		}

		$productId = ConfigboxAssignmentsHelper::getProductIdForAnswer($answerId);
		$cacheData = ConfigboxCacheHelper::getPricingForProduct($productId);

		$price = isset($cacheData['wasPriceRecurringByAnswer'][$answerId]) ? $cacheData['wasPriceRecurringByAnswer'][$answerId] : 0;

		if (!$inBaseCurrency) {
			$price *= ConfigboxCurrencyHelper::getCurrency()->multiplicator;
		}

		$taxClassId = $cacheData['taxClassIdByQuestion'][$questionId];

		return self::getNormalizedPrice($price, $getNet, $questionId, $taxClassId);

	}

	/**
	 * @param int $questionId
	 * @param string[] $selections The selections to price, keyed by question id (the shape of
	 *                             ConfigboxConfiguration::getSelections()). Required: a caller says
	 *                             which set it prices, so a rule on a preview, a formula, or a read for
	 *                             another cart position never gets the session's set by accident. For
	 *                             the live configuration pass ConfigboxConfiguration::getInstance()->getSelections()
	 *                             - or use ConfigboxQuestion::getPrice() / ConfigboxAnswer::getPrice(),
	 *                             which do that for you.
	 *
	 * @return float
	 */
	public static function getQuestionWeight($questionId, array $selections) {

		$productId = ConfigboxAssignmentsHelper::getProductIdForQuestion($questionId);
		$cacheData = ConfigboxCacheHelper::getPricingForProduct($productId);

		if (isset($cacheData['calcModelWeightByQuestion'][$questionId])) {
			$weight = ConfigboxCalculation::calculate($cacheData['calcModelWeightByQuestion'][$questionId], $questionId, 0, $selections);
			return $weight;
		}
		else {

			// The question's own selection in the set
			$selection = isset($selections[$questionId]) ? $selections[$questionId] : NULL;
			// If there is one..
			if ($selection) {
				//.. get the question..
				$question = ConfigboxQuestion::getQuestion($questionId);
				//.. see if it has predefined answers and the selection seems to refer to it
				if (count($question->answers) && !empty($question->answers[$selection])) {
					// .. if so, get the weight of that answer
					return self::getAnswerWeight($selection, $selections);
				}

			}

			return 0;

		}

	}

	/**
	 * @deprecated ConfigBox 4: "element" was renamed to "question". Use getQuestionPrice(). Kept as an
	 *             alias so existing customization code keeps working. See docs/customization/migration-to-cb4/.
	 */
	public static function getElementPrice($questionId, $getNet = NULL, $inBaseCurrency = true, $selections = NULL) {
		// Legacy signature and live default kept on purpose: this alias exists so old client code runs.
		if ($selections === NULL) {
			$selections = ConfigboxConfiguration::getInstance()->getSelections();
		}
		return self::getQuestionPrice($questionId, $selections, $getNet, $inBaseCurrency);
	}

	/**
	 * @deprecated ConfigBox 4: use getQuestionPriceRecurring(). Legacy alias — see migration-to-cb4/.
	 */
	public static function getElementPriceRecurring($questionId, $getNet = NULL, $inBaseCurrency = true, $selections = NULL) {
		if ($selections === NULL) {
			$selections = ConfigboxConfiguration::getInstance()->getSelections();
		}
		return self::getQuestionPriceRecurring($questionId, $selections, $getNet, $inBaseCurrency);
	}

	/**
	 * @deprecated ConfigBox 4: use getQuestionWeight(). Legacy alias — see migration-to-cb4/.
	 */
	public static function getElementWeight($questionId, $selections = NULL) {
		if ($selections === NULL) {
			$selections = ConfigboxConfiguration::getInstance()->getSelections();
		}
		return self::getQuestionWeight($questionId, $selections);
	}

	/**
	 * @param int $answerId
	 * @param string[] $selections The selections to price, keyed by question id (the shape of
	 *                             ConfigboxConfiguration::getSelections()). Required: a caller says
	 *                             which set it prices, so a rule on a preview, a formula, or a read for
	 *                             another cart position never gets the session's set by accident. For
	 *                             the live configuration pass ConfigboxConfiguration::getInstance()->getSelections()
	 *                             - or use ConfigboxQuestion::getPrice() / ConfigboxAnswer::getPrice(),
	 *                             which do that for you.
	 *
	 * @return float
	 */
	public static function getAnswerWeight($answerId, array $selections) {

		$productId = ConfigboxAssignmentsHelper::getProductIdForAnswer($answerId);
		$cacheData = ConfigboxCacheHelper::getPricingForProduct($productId);

		if (isset($cacheData['calcModelWeightByAnswer'][$answerId])) {
			$calcModelId = $cacheData['calcModelWeightByAnswer'][$answerId]['calcmodelWeight'];
			$regardingQuestionId = $cacheData['calcModelWeightByAnswer'][$answerId]['regardingQuestion'];
			$weight = ConfigboxCalculation::calculate($calcModelId, $regardingQuestionId, $answerId, $selections);
		}
		else {
			$weight = isset($cacheData['weightByAnswer'][$answerId]) ? $cacheData['weightByAnswer'][$answerId] : 0;
		}

		return $weight;

	}

	/** @var float[] memo of grossKeepFactor() per tax class, for this request */
	protected static $grossKeepFactors = array();

	/**
	 * The factor of ConfigboxOss::grossKeepFactor() for the session's customer - 1 unless the setting is on and the
	 * customer is a consumer in another member state taxed at their country's rate.
	 *
	 * @param int $taxClassId
	 * @return float
	 */
	public static function grossKeepFactor($taxClassId) {
		if (!CbSettings::getInstance()->get('oss_keep_gross') || KenedoPlatform::getName() == 'magento2') {
			return 1.0;
		}
		if (!isset(self::$grossKeepFactors[(int) $taxClassId])) {
			$treatment = ConfigboxTaxTreatment::forCustomer(ConfigboxUserHelper::getUser());
			self::$grossKeepFactors[(int) $taxClassId] = ConfigboxOss::grossKeepFactor((int) $taxClassId, $treatment);
		}
		return self::$grossKeepFactors[(int) $taxClassId];
	}

	/**
	 * @param int $productId
	 *
	 * @return float
	 */
	public static function getProductTaxRate($productId) {
		$taxClassId = self::getProductTaxClassId($productId);
		$taxRate = self::getTaxRate($taxClassId);
		return $taxRate;
	}

	/**
	 * @param int $productId
	 *
	 * @return float
	 */
	public static function getProductTaxClassId($productId) {
		$cacheData = ConfigboxCacheHelper::getPricingForProduct($productId);
		return $cacheData['taxClassIdByProduct'][$productId];
	}

	/**
	 * @param int $productId
	 *
	 * @return float
	 */
	public static function getProductTaxRateRecurring($productId) {
		$taxClassId = self::getProductTaxClassIdRecurring($productId);
		$taxRate = self::getTaxRate($taxClassId);
		return $taxRate;
	}

	/**
	 * @param int $productId
	 *
	 * @return int
	 */
	public static function getProductTaxClassIdRecurring($productId) {
		$cacheData = ConfigboxCacheHelper::getPricingForProduct($productId);
		$taxClassId = $cacheData['taxClassIdByProductRecurring'][$productId];
		return $taxClassId;
	}

	/**
	 * Populates the cache
	 * @see ConfigboxPrices::$taxRateCache
	 */
	protected static function populateTaxRateCache() {

		$db = KenedoPlatform::getDb();
		$query = "SELECT `id`, `default_tax_rate` as `taxRate` FROM `#__configbox_tax_classes`";
		$db->setQuery($query);
		$taxRates = $db->loadAssocList();
		
		foreach ($taxRates as $taxRate) {
			KenedoObserver::triggerEvent('onConfigboxGetTaxRate', array(&$taxRate['taxRate'],$taxRate['id'],NULL));
			self::$taxRateCache[$taxRate['id']] = (float)$taxRate['taxRate'];
		}
	
	}

	/**
	 * All data of the tax classes table
	 * @return string[][]
	 */
	public static function getTaxClasses() {

		if (self::$taxClasses === NULL) {
			$query = "SELECT * FROM `#__configbox_tax_classes`";
			$db = KenedoPlatform::getDb();
			$db->setQuery($query);
			self::$taxClasses = $db->loadAssocList();
		}
		
		return self::$taxClasses;
	}
}
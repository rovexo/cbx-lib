<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\HostCommerce;
use Rovexo\CbxCore\Pricing\HostProductPrices;
use Rovexo\CbxCore\Pricing\PriceDisplay;
use Rovexo\CbxCore\Pricing\ProductPrices;
use Rovexo\CbxCore\Pricing\SelectionPrices;
use Rovexo\CbxCore\Pricing\Tax\CustomerTaxes;
use Rovexo\CbxCore\Pricing\Tax\PlaceTaxes;
use Rovexo\CbxCore\Pricing\Tax\TaxClasses;

/**
 * ConfigboxPrices - the name from before the namespaces. Every method forwards to one of seven services
 * (Rovexo\CbxCore\Pricing); new code asks for those:
 *
 *   PriceDisplay        net or gross: how prices are entered, and which of the two a customer is shown
 *   ProductPrices       a product's base price, recurring and reference prices, its tax rate and tax class, a cart
 *                       position's total with tax
 *   SelectionPrices     what a question and an answer cost and weigh in a set of selections
 *   HostProductPrices   the product price the host shop keeps (Magento's catalog price)
 *   Tax\CustomerTaxes   the taxes the customer of this request pays in a tax class, the tax of a line
 *   Tax\PlaceTaxes      the taxes of a tax class where the goods go, for a tax treatment or a place and a VAT ID
 *   Tax\TaxClasses      the store's tax classes
 *
 * What callers always passed (ids and amounts as text, NULL, 1 for yes) is cast here, and what goes out is what it
 * always was: taxes as the plain records {rate, components} and {rate, components, source, countryCode}, a product's
 * tax class as the database's text, NULL for the price of a product that is not there - and a price as the number
 * the store keeps wherever nothing was worked out on it (a float from the pricing cache, a customer group's price as
 * the form wrote it, the whole number 0 for none).
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxPrices {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	/**
	 * @return bool
	 * @see PriceDisplay::areEnteredNet()
	 */
	public static function pricesEnteredNet() {
		return Cbx::get(PriceDisplay::class)->areEnteredNet();
	}

	/**
	 * @param int|string|bool $b2bMode   The group's b2b_mode
	 * @param string|null     $buyerType private | company | '' (not chosen) - ConfigboxBuyerType; null: not considered
	 * @return bool true for net, false for gross
	 * @see PriceDisplay::groupShowsNet()
	 */
	public static function groupShowsNet($b2bMode, $buyerType = null) {
		return Cbx::get(PriceDisplay::class)->groupShowsNet((bool) $b2bMode, is_string($buyerType) ? $buyerType : NULL);
	}

	/** @see PriceDisplay::forget() */
	public static function forgetShowNetPrices() {
		Cbx::get(PriceDisplay::class)->forget();
	}

	/**
	 * @param int|null $userId User ID (or NULL to have it auto-determined)
	 * @return bool
	 * @see PriceDisplay::showsNet()
	 */
	public static function showNetPrices($userId = NULL) {
		return Cbx::get(PriceDisplay::class)->showsNet(($userId === NULL) ? NULL : (int) $userId);
	}

	/**
	 * @param int $taxClassId See Backend -> Settings -> Tax Classes
	 * @param int $productId the product the price belongs to, 0 where none is known
	 * @return float|int Percent; the whole number 0 for a customer who pays no tax
	 * @see CustomerTaxes::getRate()
	 */
	public static function getTaxRate($taxClassId, $productId = 0) {
		return Cbx::get(CustomerTaxes::class)->getRate((int) $taxClassId, (int) $productId);
	}

	/**
	 * @param int $taxClassId
	 * @param int $productId the product the price belongs to, 0 where none is known
	 * @return object {rate: float, components: array[]} - a record of the caller's own
	 * @see CustomerTaxes::getTaxes()
	 */
	public static function getTaxes($taxClassId, $productId = 0) {
		return Cbx::get(CustomerTaxes::class)->getTaxes((int) $taxClassId, (int) $productId)->toRecord();
	}

	/**
	 * @param float      $net
	 * @param int        $taxClassId
	 * @param float|null $rate the rate the line is taxed at, if not the class's for the customer
	 * @param int        $productId the product the line is of, 0 where none is known
	 * @return float
	 * @see CustomerTaxes::getLineTax()
	 */
	public static function getLineTax($net, $taxClassId, $rate = null, $productId = 0) {
		return Cbx::get(CustomerTaxes::class)->getLineTax((float) $net, (int) $taxClassId, ($rate === null) ? NULL : (float) $rate, (int) $productId);
	}

	/** @see CustomerTaxes::forget() */
	public static function forgetTaxRates() {
		Cbx::get(CustomerTaxes::class)->forget();
	}

	/**
	 * @param int    $taxClassId
	 * @param object $treatment ConfigboxTaxTreatment's answer
	 * @param int    $countryId delivery place
	 * @param int    $stateId
	 * @param int    $countyId
	 * @param int    $cityId
	 * @param string $date      for the EU rate table, today if empty
	 * @return object {rate, components, source, countryCode} - rate 0 and no components when none is due
	 * @see PlaceTaxes::forTreatment()
	 */
	public static function taxesForTreatment($taxClassId, $treatment, $countryId, $stateId = 0, $countyId = 0, $cityId = 0, $date = '') {
		return Cbx::get(PlaceTaxes::class)->forTreatment((int) $taxClassId, is_object($treatment) ? $treatment : NULL, (int) $countryId, (int) $stateId, (int) $countyId, (int) $cityId, (string) $date)->toRecord();
	}

	/**
	 * @return float|int Percent; the whole number 0 for a VAT-free delivery
	 * @see PlaceTaxes::getRateForPlace()
	 */
	public static function getTaxRateForPlace($taxClassId, $countryId, $stateId, $countyId, $cityId, $vatIn) {
		return Cbx::get(PlaceTaxes::class)->getRateForPlace((int) $taxClassId, (int) $countryId, (int) $stateId, (int) $countyId, (int) $cityId, (string) $vatIn);
	}

	/**
	 * @return float|null NULL when there is no such tax class
	 * @see PlaceTaxes::findRate()
	 */
	public static function findRateForPlace($taxClassId, $countryId, $stateId, $countyId, $cityId) {
		return Cbx::get(PlaceTaxes::class)->findRate((int) $taxClassId, (int) $countryId, (int) $stateId, (int) $countyId, (int) $cityId);
	}

	/**
	 * @param int          $productId      ID of the product
	 * @param null|boolean $getNet         True for net, false for gross, NULL to auto-determine (will depend on customer
	 *                                     group setting B2B mode.
	 * @param bool         $inBaseCurrency If the price should be in base currency or in current currency
	 * @return float|int|null Product base price
	 * @see ProductPrices::getPrice()
	 */
	public static function getProductPrice($productId, $getNet = NULL, $inBaseCurrency = true) {

		// No product asked for, and a host that adds its own product price: 0, before anything is looked up
		if (!$productId || Cbx::get(HostCommerce::class)->hostOwnsProductPages()) {
			return 0;
		}

		// What is no number (a text) is a product that is not there, not "no product", as before
		$id = ((int) $productId === 0) ? -1 : (int) $productId;

		$price = Cbx::get(ProductPrices::class)->getPrice($id, ($getNet === NULL) ? NULL : (bool) $getNet, (bool) $inBaseCurrency);

		// A product that is not there has no price to give out: NULL where nothing was worked out on it, as before
		return ($price === 0 && !Cbx::get(ProductPrices::class)->isKept($id)) ? NULL : $price;
	}

	/**
	 * @param int $productId
	 * @param int $quantity The host may have quantity prices
	 * @return float[] net, gross: one piece in base currency; both 0.0 when the host has no price of its own
	 * @see HostProductPrices::getPrice()
	 */
	public static function getHostProductPrice($productId, $quantity = 1) {
		return Cbx::get(HostProductPrices::class)->getPrice((int) $productId, (int) $quantity);
	}

	/**
	 * @param array[] $lines cart position id => net and discount
	 * @return void
	 * @see HostProductPrices::setLines()
	 */
	public static function setHostLines(array $lines) {
		Cbx::get(HostProductPrices::class)->setLines($lines);
	}

	/**
	 * @param object $position From ConfigboxModelCart::getCartDetails()
	 * @return object The position itself, or a copy with the host's product price in its totals
	 * @see HostProductPrices::addTo()
	 */
	public static function withHostProductPrice($position) {
		// What is no record came back as it was
		return is_object($position) ? Cbx::get(HostProductPrices::class)->addTo($position) : $position;
	}

	/**
	 * @return float|int|null Product recurring base price
	 * @see ProductPrices::getRecurringPrice()
	 */
	public static function getProductPriceRecurring($productId, $getNet = NULL, $inBaseCurrency = true) {

		// No product asked for: 0, before anything is looked up
		if (!$productId) {
			return 0;
		}

		// What is no number (a text) is a product that is not there, not "no product", as before
		$id = ((int) $productId === 0) ? -1 : (int) $productId;

		$price = Cbx::get(ProductPrices::class)->getRecurringPrice($id, ($getNet === NULL) ? NULL : (bool) $getNet, (bool) $inBaseCurrency);

		// A product that is not there has no price to give out: NULL where nothing was worked out on it, as before
		return ($price === 0 && !Cbx::get(ProductPrices::class)->isKept($id)) ? NULL : $price;
	}

	/**
	 * @param float $baseTotalNet
	 * @param int   $productId
	 * @param bool  $inBaseCurrency
	 * @return float Gross position total
	 * @see ProductPrices::getPositionGross()
	 */
	public static function getPositionPriceGross($baseTotalNet, $productId, $inBaseCurrency = true) {
		return Cbx::get(ProductPrices::class)->getPositionGross((float) $baseTotalNet, (int) $productId, (bool) $inBaseCurrency);
	}

	/**
	 * @return float Gross position total recurring
	 * @see ProductPrices::getPositionRecurringGross()
	 */
	public static function getPositionPriceRecurringGross($baseTotalNet, $productId, $inBaseCurrency = true) {
		return Cbx::get(ProductPrices::class)->getPositionRecurringGross((float) $baseTotalNet, (int) $productId, (bool) $inBaseCurrency);
	}

	/**
	 * @return float|int|null Product base was price
	 * @see ProductPrices::getWasPrice()
	 */
	public static function getProductWasPrice($productId, $getNet = NULL, $inBaseCurrency = true) {

		$price = Cbx::get(ProductPrices::class)->getWasPrice((int) $productId, ($getNet === NULL) ? NULL : (bool) $getNet, (bool) $inBaseCurrency);

		// A product that is not there has no price to give out: NULL where nothing was worked out on it, as before
		return ($price === 0 && !Cbx::get(ProductPrices::class)->isKept((int) $productId)) ? NULL : $price;
	}

	/**
	 * @return float|int|null Product recurring base was price
	 * @see ProductPrices::getRecurringWasPrice()
	 */
	public static function getProductWasPriceRecurring($productId, $getNet = NULL, $inBaseCurrency = true) {

		$price = Cbx::get(ProductPrices::class)->getRecurringWasPrice((int) $productId, ($getNet === NULL) ? NULL : (bool) $getNet, (bool) $inBaseCurrency);

		// A product that is not there has no price to give out: NULL where nothing was worked out on it, as before
		return ($price === 0 && !Cbx::get(ProductPrices::class)->isKept((int) $productId)) ? NULL : $price;
	}

	/**
	 * @param int          $questionId     ID of the question
	 * @param string[]     $selections     The selections to price, keyed by question id (the shape of
	 *                                     ConfigboxConfiguration::getSelections()). Required: a caller says which set it
	 *                                     prices. For the live configuration pass
	 *                                     ConfigboxConfiguration::getInstance()->getSelections() - or use
	 *                                     ConfigboxQuestion::getPrice() / ConfigboxAnswer::getPrice(), which do that.
	 * @param null|boolean $getNet         True for net, false for gross, NULL to auto-determine (will depend on customer
	 *                                     group setting B2B mode.
	 * @param bool         $inBaseCurrency If the price should be in base currency or in current currency
	 * @return float|int Question price in the given configuration
	 * @see SelectionPrices::getQuestionPrice()
	 */
	public static function getQuestionPrice($questionId, array $selections, $getNet = NULL, $inBaseCurrency = true) {
		return Cbx::get(SelectionPrices::class)->getQuestionPrice(is_string($questionId) ? $questionId : (int) $questionId, $selections, ($getNet === NULL) ? NULL : (bool) $getNet, (bool) $inBaseCurrency);
	}

	/**
	 * @return float|int Question recurring price in the given configuration
	 * @see SelectionPrices::getQuestionRecurringPrice()
	 */
	public static function getQuestionPriceRecurring($questionId, array $selections, $getNet = NULL, $inBaseCurrency = true) {
		return Cbx::get(SelectionPrices::class)->getQuestionRecurringPrice(is_string($questionId) ? $questionId : (int) $questionId, $selections, ($getNet === NULL) ? NULL : (bool) $getNet, (bool) $inBaseCurrency);
	}

	/**
	 * @param int          $answerId       ID of the answer
	 * @param int          $questionId     ID of the answer's question (redundant but speeds things up a bit)
	 * @param string[]     $selections     The selections to price, keyed by question id - see getQuestionPrice()
	 * @param null|boolean $getNet         True for net, false for gross, NULL to auto-determine
	 * @param bool         $inBaseCurrency If the price should be in base currency or in current currency
	 * @return float|int Answer price in the given configuration
	 * @see SelectionPrices::getAnswerPrice()
	 */
	public static function getAnswerPrice($answerId, $questionId, array $selections, $getNet = NULL, $inBaseCurrency = true) {
		return Cbx::get(SelectionPrices::class)->getAnswerPrice(is_string($answerId) ? $answerId : (int) $answerId, is_string($questionId) ? $questionId : (int) $questionId, $selections, ($getNet === NULL) ? NULL : (bool) $getNet, (bool) $inBaseCurrency);
	}

	/**
	 * @return float|int Answer recurring price in the given configuration
	 * @see SelectionPrices::getAnswerRecurringPrice()
	 */
	public static function getAnswerPriceRecurring($answerId, $questionId, array $selections, $getNet = NULL, $inBaseCurrency = true) {
		return Cbx::get(SelectionPrices::class)->getAnswerRecurringPrice(is_string($answerId) ? $answerId : (int) $answerId, is_string($questionId) ? $questionId : (int) $questionId, $selections, ($getNet === NULL) ? NULL : (bool) $getNet, (bool) $inBaseCurrency);
	}

	/**
	 * @return float|int The answer's was price
	 * @see SelectionPrices::getAnswerWasPrice()
	 */
	public static function getAnswerWasPrice($answerId, $questionId, $getNet = NULL, $inBaseCurrency = true) {
		return Cbx::get(SelectionPrices::class)->getAnswerWasPrice(is_string($answerId) ? $answerId : (int) $answerId, is_string($questionId) ? $questionId : (int) $questionId, ($getNet === NULL) ? NULL : (bool) $getNet, (bool) $inBaseCurrency);
	}

	/**
	 * @return float|int The answer's recurring was price
	 * @see SelectionPrices::getAnswerRecurringWasPrice()
	 */
	public static function getAnswerWasPriceRecurring($answerId, $questionId, $getNet = NULL, $inBaseCurrency = true) {
		return Cbx::get(SelectionPrices::class)->getAnswerRecurringWasPrice(is_string($answerId) ? $answerId : (int) $answerId, is_string($questionId) ? $questionId : (int) $questionId, ($getNet === NULL) ? NULL : (bool) $getNet, (bool) $inBaseCurrency);
	}

	/**
	 * @param int      $questionId
	 * @param string[] $selections The selections to weigh, keyed by question id - see getQuestionPrice()
	 * @return float|int
	 * @see SelectionPrices::getQuestionWeight()
	 */
	public static function getQuestionWeight($questionId, array $selections) {
		return Cbx::get(SelectionPrices::class)->getQuestionWeight(is_string($questionId) ? $questionId : (int) $questionId, $selections);
	}

	/**
	 * @deprecated ConfigBox 4: "element" was renamed to "question". Use getQuestionPrice(). Kept as an
	 *             alias so existing customization code keeps working. See docs/customization/migration-to-cb4/.
	 * @see SelectionPrices::getLiveQuestionPrice()
	 */
	public static function getElementPrice($questionId, $getNet = NULL, $inBaseCurrency = true, $selections = NULL) {
		// Legacy signature and live default kept on purpose: this alias exists so old client code runs.
		return Cbx::get(SelectionPrices::class)->getLiveQuestionPrice(is_string($questionId) ? $questionId : (int) $questionId, ($getNet === NULL) ? NULL : (bool) $getNet, (bool) $inBaseCurrency, $selections);
	}

	/**
	 * @deprecated ConfigBox 4: use getQuestionPriceRecurring(). Legacy alias — see migration-to-cb4/.
	 * @see SelectionPrices::getLiveQuestionRecurringPrice()
	 */
	public static function getElementPriceRecurring($questionId, $getNet = NULL, $inBaseCurrency = true, $selections = NULL) {
		return Cbx::get(SelectionPrices::class)->getLiveQuestionRecurringPrice(is_string($questionId) ? $questionId : (int) $questionId, ($getNet === NULL) ? NULL : (bool) $getNet, (bool) $inBaseCurrency, $selections);
	}

	/**
	 * @deprecated ConfigBox 4: use getQuestionWeight(). Legacy alias — see migration-to-cb4/.
	 * @see SelectionPrices::getLiveQuestionWeight()
	 */
	public static function getElementWeight($questionId, $selections = NULL) {
		return Cbx::get(SelectionPrices::class)->getLiveQuestionWeight(is_string($questionId) ? $questionId : (int) $questionId, $selections);
	}

	/**
	 * @param int      $answerId
	 * @param string[] $selections The selections to weigh, keyed by question id - see getQuestionPrice()
	 * @return float|int
	 * @see SelectionPrices::getAnswerWeight()
	 */
	public static function getAnswerWeight($answerId, array $selections) {
		return Cbx::get(SelectionPrices::class)->getAnswerWeight(is_string($answerId) ? $answerId : (int) $answerId, $selections);
	}

	/**
	 * @param int $taxClassId
	 * @return float
	 * @see CustomerTaxes::getGrossKeepFactor()
	 */
	public static function grossKeepFactor($taxClassId) {
		return Cbx::get(CustomerTaxes::class)->getGrossKeepFactor((int) $taxClassId);
	}

	/**
	 * @param int $productId
	 * @return float|int
	 * @see ProductPrices::getTaxRate()
	 */
	public static function getProductTaxRate($productId) {
		return Cbx::get(ProductPrices::class)->getTaxRate((int) $productId);
	}

	/**
	 * @param int $productId
	 * @return string|null The id as the database's text; NULL for a product that is not there
	 * @see ProductPrices::getTaxClassId()
	 */
	public static function getProductTaxClassId($productId) {
		$taxClassId = Cbx::get(ProductPrices::class)->getTaxClassId((int) $productId);
		return ($taxClassId === null) ? NULL : (string) $taxClassId;
	}

	/**
	 * @param int $productId
	 * @return float|int
	 * @see ProductPrices::getRecurringTaxRate()
	 */
	public static function getProductTaxRateRecurring($productId) {
		return Cbx::get(ProductPrices::class)->getRecurringTaxRate((int) $productId);
	}

	/**
	 * @param int $productId
	 * @return string|null The id as the database's text; NULL where the recurring price has no tax class
	 * @see ProductPrices::getRecurringTaxClassId()
	 */
	public static function getProductTaxClassIdRecurring($productId) {
		$taxClassId = Cbx::get(ProductPrices::class)->getRecurringTaxClassId((int) $productId);
		return ($taxClassId === null) ? NULL : (string) $taxClassId;
	}

	/**
	 * All data of the tax classes table
	 * @return string[][]
	 * @see TaxClasses::getAll()
	 */
	public static function getTaxClasses() {
		return Cbx::get(TaxClasses::class)->getAll();
	}

}

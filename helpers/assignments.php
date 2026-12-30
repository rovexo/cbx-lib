<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Catalog\Assignments\AnswerAssignments;
use Rovexo\CbxCore\Catalog\Assignments\AssignmentMemory;
use Rovexo\CbxCore\Catalog\Assignments\PageAssignments;
use Rovexo\CbxCore\Catalog\Assignments\ProductListAssignments;
use Rovexo\CbxCore\Catalog\Assignments\QuestionAssignments;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Configurator\Calculations\CalculationAssignments;
use Rovexo\CbxCore\Framework\Database\TableNames;
use Rovexo\CbxCore\Sales\Shipping\ShippingZoneAssignments;
use Rovexo\CbxCore\Store\Places\PlaceAssignments;

/**
 * ConfigboxAssignmentsHelper - the name from before the namespaces: who belongs to whom in the catalogue, by id.
 * Every method forwards to a service; new code asks for that.
 *
 * Rovexo\CbxCore\Catalog\Assignments:
 *   PageAssignments          a product's pages, a page's product (getIdsOfProduct(), getProductId())
 *   QuestionAssignments      a product's and a page's questions, a question's product and page (getIdsOfProduct(),
 *                            getIdsOfPage(), getProductId(), getPageId())
 *   AnswerAssignments        a question's, a page's and a product's answers, an answer's question, page and product
 *                            (getIdsOfQuestion(), getIdsOfPage(), getIdsOfProduct(), getQuestionId(), getPageId(),
 *                            getProductId())
 *   ProductListAssignments   a list's products, a product's lists (getProductIds(), getListIds())
 *   AssignmentMemory         makes all of them forget what they read (forget(), forgetForTable(), getSourceTables())
 * Rovexo\CbxCore\Configurator\Calculations:
 *   CalculationAssignments   a product's calculations, a calculation's product (getIdsOfProduct(), getProductId())
 * Rovexo\CbxCore\Sales\Shipping:
 *   ShippingZoneAssignments  a country's zones, a zone's countries and shipping methods, a shipping method's zone
 * Rovexo\CbxCore\Store\Places:
 *   PlaceAssignments         the county, state and country of a city, the state and country of a county
 *
 * What callers always passed in the place of an id (a text, NULL, a number with decimals, a list) is made a whole
 * number here, as before, and what comes back is what came back before: an id as a whole number or NULL, a list as
 * id => id.
 *
 * The services keep what they read for the request. The three protected statics that were this class's memory
 * ($memo, $loadedQuestionSlices, $loadedAnswerSlices) and its nine protected methods are gone with it.
 *
 * @see ConfigboxCacheHelper::getAssignments()  the whole catalogue in one cache entry, kept for customizations
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxAssignmentsHelper {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	// ================================================================================================
	// Forgetting what was read
	// ================================================================================================

	/**
	 * Forgets everything read so far. Called for you when a KenedoModel writes one of the tables of
	 * getSourceTables(); by hand only after changing one of them with a plain statement.
	 *
	 * @return void
	 * @see AssignmentMemory::forget()
	 */
	public static function forget() {
		Cbx::get(AssignmentMemory::class)->forget();
	}

	/**
	 * @return string[] The tables every relation here is read from
	 * @see AssignmentMemory::getSourceTables()
	 */
	public static function getSourceTables() {
		return Cbx::get(AssignmentMemory::class)->getSourceTables();
	}

	/**
	 * Forgets everything if the named table is one of getSourceTables(); does nothing otherwise.
	 *
	 * A table of the component may be named by its old name too ('#__cbx_questions'): a store's own model
	 * over such a table, and a store's own call from before the tables were renamed, name it so. The service
	 * compares the name as it is; this old class asks for both names of a renamed table.
	 *
	 * @param string $tableName as the model reports it, e.g. '#__cbx_questions'
	 * @return void
	 * @see AssignmentMemory::forgetForTable()
	 */
	public static function forgetForTable($tableName) {

		$tableName = (string) $tableName;
		Cbx::get(AssignmentMemory::class)->forgetForTable($tableName);

		$newName = Cbx::get(TableNames::class)->toNew($tableName);

		if ($newName !== $tableName) {
			Cbx::get(AssignmentMemory::class)->forgetForTable($newName);
		}

	}

	// ================================================================================================
	// Questions, pages, products
	// ================================================================================================

	/**
	 * @param int $questionId
	 * @return int|null The product a question belongs to, or NULL when the question is gone or orphaned
	 * @see QuestionAssignments::getProductId()
	 */
	public static function getProductIdForQuestion($questionId) {
		return Cbx::get(QuestionAssignments::class)->getProductId((int) $questionId);
	}

	/**
	 * @param int $questionId
	 * @return int|null The configurator page a question sits on, or NULL
	 * @see QuestionAssignments::getPageId()
	 */
	public static function getPageIdForQuestion($questionId) {
		return Cbx::get(QuestionAssignments::class)->getPageId((int) $questionId);
	}

	/**
	 * @param int $productId
	 * @return int[] Every question of a product, id => id, empty when the product has none
	 * @see QuestionAssignments::getIdsOfProduct()
	 */
	public static function getProductQuestionIds($productId) {
		return Cbx::get(QuestionAssignments::class)->getIdsOfProduct((int) $productId);
	}

	/**
	 * @param int $pageId
	 * @return int[] Every question on a page, id => id
	 * @see QuestionAssignments::getIdsOfPage()
	 */
	public static function getPageQuestionIds($pageId) {
		return Cbx::get(QuestionAssignments::class)->getIdsOfPage((int) $pageId);
	}

	/**
	 * @param int $pageId
	 * @return int|null The product a page belongs to, or NULL
	 * @see PageAssignments::getProductId()
	 */
	public static function getProductIdForPage($pageId) {
		return Cbx::get(PageAssignments::class)->getProductId((int) $pageId);
	}

	/**
	 * @param int $productId
	 * @return int[] Every page of a product, id => id, in configurator order
	 * @see PageAssignments::getIdsOfProduct()
	 */
	public static function getProductPageIds($productId) {
		return Cbx::get(PageAssignments::class)->getIdsOfProduct((int) $productId);
	}

	// ================================================================================================
	// Answers
	// ================================================================================================

	/**
	 * @param int $answerId
	 * @return int|null The product an answer belongs to, or NULL
	 * @see AnswerAssignments::getProductId()
	 */
	public static function getProductIdForAnswer($answerId) {
		return Cbx::get(AnswerAssignments::class)->getProductId((int) $answerId);
	}

	/**
	 * @param int $answerId
	 * @return int|null The question an answer belongs to, or NULL
	 * @see AnswerAssignments::getQuestionId()
	 */
	public static function getQuestionIdForAnswer($answerId) {
		return Cbx::get(AnswerAssignments::class)->getQuestionId((int) $answerId);
	}

	/**
	 * @param int $questionId
	 * @return int[] Every answer of a question, id => id, in display order
	 * @see AnswerAssignments::getIdsOfQuestion()
	 */
	public static function getQuestionAnswerIds($questionId) {
		return Cbx::get(AnswerAssignments::class)->getIdsOfQuestion((int) $questionId);
	}

	/**
	 * @param int $productId
	 * @return int[] Every answer of a product, id => id
	 * @see AnswerAssignments::getIdsOfProduct()
	 */
	public static function getProductAnswerIds($productId) {
		return Cbx::get(AnswerAssignments::class)->getIdsOfProduct((int) $productId);
	}

	/**
	 * @param int $answerId
	 * @return int|null The configurator page an answer sits on, or NULL
	 * @see AnswerAssignments::getPageId()
	 */
	public static function getPageIdForAnswer($answerId) {
		return Cbx::get(AnswerAssignments::class)->getPageId((int) $answerId);
	}

	/**
	 * @param int $pageId
	 * @return int[] Every answer on a page, id => id
	 * @see AnswerAssignments::getIdsOfPage()
	 */
	public static function getPageAnswerIds($pageId) {
		return Cbx::get(AnswerAssignments::class)->getIdsOfPage((int) $pageId);
	}

	// ================================================================================================
	// Calculations
	// ================================================================================================

	/**
	 * @param int $productId
	 * @return int[] Every calculation belonging to a product, id => id
	 * @see CalculationAssignments::getIdsOfProduct()
	 */
	public static function getProductCalculationIds($productId) {
		return Cbx::get(CalculationAssignments::class)->getIdsOfProduct((int) $productId);
	}

	/**
	 * @param int $calculationId
	 * @return int|null The product a calculation belongs to, or NULL when it is unassigned (a supported state)
	 * @see CalculationAssignments::getProductId()
	 */
	public static function getProductIdForCalculation($calculationId) {
		return Cbx::get(CalculationAssignments::class)->getProductId((int) $calculationId);
	}

	// ================================================================================================
	// Product lists
	// ================================================================================================

	/**
	 * @param int $listId
	 * @return int[] Every product in a product list, id => id
	 * @see ProductListAssignments::getProductIds()
	 */
	public static function getListProductIds($listId) {
		return Cbx::get(ProductListAssignments::class)->getProductIds((int) $listId);
	}

	/**
	 * @param int $productId
	 * @return int[] Every list a product appears in, id => id
	 * @see ProductListAssignments::getListIds()
	 */
	public static function getProductListIds($productId) {
		return Cbx::get(ProductListAssignments::class)->getListIds((int) $productId);
	}

	// ================================================================================================
	// Shipping zones
	// ================================================================================================

	/**
	 * @param int $countryId
	 * @return int[] The shipping zones a country is in, id => id
	 * @see ShippingZoneAssignments::getZoneIdsOfCountry()
	 */
	public static function getZoneIdsForCountryId($countryId) {
		return Cbx::get(ShippingZoneAssignments::class)->getZoneIdsOfCountry((int) $countryId);
	}

	/**
	 * @param int $zoneId
	 * @return int[] The published shipping methods of a zone, id => id, cheapest first
	 * @see ShippingZoneAssignments::getShippingMethodIds()
	 */
	public static function getZoneShippingMethodIds($zoneId) {
		return Cbx::get(ShippingZoneAssignments::class)->getShippingMethodIds((int) $zoneId);
	}

	/**
	 * A SCALAR, unlike the `shippingmethod_to_zone` map of ConfigboxCacheHelper::getAssignments(), which wraps the
	 * one value in an array.
	 *
	 * @param int $shippingMethodId
	 * @return int|null The zone a shipping method belongs to, or NULL when it is unpublished or has none
	 * @see ShippingZoneAssignments::getZoneIdOfShippingMethod()
	 */
	public static function getZoneIdForShippingMethod($shippingMethodId) {
		return Cbx::get(ShippingZoneAssignments::class)->getZoneIdOfShippingMethod((int) $shippingMethodId);
	}

	/**
	 * @param int $zoneId
	 * @return int[] The published countries in a zone, id => id
	 * @see ShippingZoneAssignments::getCountryIds()
	 */
	public static function getZoneCountryIds($zoneId) {
		return Cbx::get(ShippingZoneAssignments::class)->getCountryIds((int) $zoneId);
	}

	// ================================================================================================
	// Places
	// ================================================================================================

	/**
	 * @param int $cityId
	 * @return int|null The county a city belongs to, or NULL
	 * @see PlaceAssignments::getCountyIdOfCity()
	 */
	public static function getCountyIdForCity($cityId) {
		return Cbx::get(PlaceAssignments::class)->getCountyIdOfCity((int) $cityId);
	}

	/**
	 * @param int $cityId
	 * @return int|null The state a city is in, or NULL
	 * @see PlaceAssignments::getStateIdOfCity()
	 */
	public static function getStateIdForCity($cityId) {
		return Cbx::get(PlaceAssignments::class)->getStateIdOfCity((int) $cityId);
	}

	/**
	 * @param int $cityId
	 * @return int|null The country a city is in, or NULL
	 * @see PlaceAssignments::getCountryIdOfCity()
	 */
	public static function getCountryIdForCity($cityId) {
		return Cbx::get(PlaceAssignments::class)->getCountryIdOfCity((int) $cityId);
	}

	/**
	 * @param int $countyId
	 * @return int|null The state a county is in, or NULL
	 * @see PlaceAssignments::getStateIdOfCounty()
	 */
	public static function getStateIdForCounty($countyId) {
		return Cbx::get(PlaceAssignments::class)->getStateIdOfCounty((int) $countyId);
	}

	/**
	 * Its own relation, apart from getCountryIdForCity(): county ids and city ids overlap.
	 *
	 * @param int $countyId
	 * @return int|null The country a county is in, or NULL
	 * @see PlaceAssignments::getCountryIdOfCounty()
	 */
	public static function getCountryIdForCounty($countyId) {
		return Cbx::get(PlaceAssignments::class)->getCountryIdOfCounty((int) $countyId);
	}

}

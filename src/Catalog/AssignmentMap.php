<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog;

use ConfigboxDraftVisibility;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Cache\Cache;
use Rovexo\CbxCore\Framework\Cache\CacheEntries;
use Rovexo\CbxCore\Framework\Cache\Forgettable;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Who belongs to whom in the whole store, in one map and one cache entry (`assignments`): every product's
 * pages, questions, answers and calculations and the way back, the product lists, shipping zones and their
 * countries and methods, cities, counties and states.
 *
 * FOR THE ENGINE AND FOR STORES' CODE. The encoded engine and customizations read this map
 * (`$map['question_to_product'][$id]`). The component's own code asks the assignment services
 * (Catalog\Assignments, Configurator\Calculations\CalculationAssignments, Sales\Shipping\ShippingZoneAssignments,
 * Store\Places\PlaceAssignments), which read one product at a time: this map reads every record of the
 * catalogue - eight statements - and grows with it.
 *
 * The lists (a list is missing when it would be empty):
 *   product_to_calculation, calculation_to_product
 *   zone_to_shippingmethod, shippingmethod_to_zone, zone_to_country, country_to_zone
 *   city_to_county, city_to_state, city_to_country, county_to_state, county_to_country
 *   list_to_product, product_to_list
 *   question_to_product, question_to_page, product_to_question, page_to_question
 *   product_to_page, page_to_product
 *   answer_to_question, question_to_answer, answer_to_product, product_to_answer, answer_to_page, page_to_answer
 * and, as copies under the names from when a question was an element: element_to_product, product_to_element,
 * element_to_page, page_to_element, answer_to_element, element_to_answer.
 *
 * Only what the request sees is in the catalogue's lists (published records; the builder's drafts in a
 * request of the builder, under a key of its own).
 */
class AssignmentMap implements Forgettable
{
    /** @var array<string, array<int|string, mixed>>|null Null as long as nothing was read, and for a store without a single record */
    protected ?array $map = null;

    public function __construct(protected CacheEntries $entries, ProcessMemory $memory)
    {
        $memory->add($this);
    }

    /**
     * The map. By reference, as before: a caller that binds it by reference and changes it changes what later
     * callers get - the engine among them.
     *
     * @return array<string, array<int|string, mixed>>|null Null for a store without a single record of any
     *                                                      kind (asked for again by every call)
     */
    #[LegacyName('ConfigboxCacheHelper::getAssignments')]
    public function &get(): ?array
    {
        if (!isset($this->map)) {
            $this->map = $this->entries->remember('assignments', fn (): ?array => $this->build());
        }

        if (Cache::$building !== 0) {
            $this->entries->touch('assignments');
        }

        return $this->map;
    }

    /**
     * The map as the cache keeps it. Reads the tables; get() is the way to the map. Also what the cache's
     * check mode builds to compare the entry with.
     *
     * @return array<string, array<int|string, mixed>>|null
     */
    public function build(): ?array
    {
        $db = KenedoPlatform::getDb();
        $map = [];

        $db->setQuery('SELECT `id`, `product_id` FROM `#__cbx_calculations`');

        foreach ($db->loadAssocList() as $item) {
            $map['product_to_calculation'][(int) $item['product_id']][$item['id']] = $item['id'];
            $map['calculation_to_product'][(int) $item['id']] = $item['product_id'];
        }

        $db->setQuery("SELECT `id` AS `rate_id`, `zone_id` FROM `#__cbx_shipping_methods` WHERE `published` = '1' ORDER BY `price` ASC");

        foreach ($db->loadAssocList() as $item) {
            $map['zone_to_shippingmethod'][$item['zone_id']][$item['rate_id']] = $item['rate_id'];
            $map['shippingmethod_to_zone'][$item['rate_id']][$item['zone_id']] = $item['zone_id'];
        }

        $db->setQuery("
		SELECT a.`zone_id`, a.`country_id`
		FROM `#__cbx_xref_country_zone` AS a
		LEFT JOIN `#__cbx_countries` AS c ON a.country_id = c.id
		LEFT JOIN `#__cbx_zones` AS z ON a.zone_id = z.id
		WHERE c.`published` = '1'");

        foreach ($db->loadAssocList() as $item) {
            $map['zone_to_country'][$item['zone_id']][$item['country_id']] = $item['country_id'];
            $map['country_to_zone'][$item['country_id']][$item['zone_id']] = $item['zone_id'];
        }

        $db->setQuery('
		SELECT states.country_id, states.id AS state_id, counties.id AS county_id, cities.id AS city_id
		FROM `#__cbx_states` AS states
		LEFT JOIN `#__cbx_counties`   AS counties ON counties.state_id = states.id
		LEFT JOIN `#__cbx_cities`     AS cities   ON cities.county_id = counties.id
		');

        foreach ($db->loadAssocList() as $item) {
            if ($item['city_id']) {
                $map['city_to_county'][$item['city_id']] = $item['county_id'];
                $map['city_to_state'][$item['city_id']] = $item['state_id'];
                $map['city_to_country'][$item['city_id']] = $item['country_id'];
            }
            if ($item['county_id']) {
                $map['county_to_state'][$item['county_id']] = $item['state_id'];
                // A list of its own: cities and counties count their ids separately, so a county's country
                // under 'city_to_country' (where it once was) answered for the city of the same id
                $map['county_to_country'][$item['county_id']] = $item['country_id'];
            }
        }

        $db->setQuery('
		SELECT x.`list_id`, x.`product_id` 
		FROM `#__cbx_xref_list_product` AS x
		LEFT JOIN `#__cbx_lists` AS l ON l.id = x.list_id
		LEFT JOIN `#__cbx_products`  AS p ON p.id = x.product_id
		WHERE ' . ConfigboxDraftVisibility::sqlVisible('product', 'p') . ' AND ' . ConfigboxDraftVisibility::sqlVisible('product-list', 'l') . '
		ORDER BY x.`ordering`');

        foreach ($db->loadAssocList() as $item) {
            $map['list_to_product'][$item['list_id']][$item['product_id']] = $item['product_id'];
            $map['product_to_list'][$item['product_id']][$item['list_id']] = $item['list_id'];
        }

        $db->setQuery('
		SELECT q.id AS question_id, c.id AS page_id, c.product_id AS product_id
		FROM `#__cbx_questions` AS q
		LEFT JOIN `#__cbx_pages` AS c ON c.id = q.page_id
		LEFT JOIN `#__cbx_products` AS p ON p.id = c.product_id
		WHERE ' . ConfigboxDraftVisibility::sqlVisible('question', 'q') . ' AND ' . ConfigboxDraftVisibility::sqlVisible('page', 'c') . ' AND ' . ConfigboxDraftVisibility::sqlVisible('product', 'p') . '
		ORDER BY p.id, c.ordering, q.ordering');

        foreach ($db->loadAssocList() as $item) {
            $map['question_to_product'][$item['question_id']] = $item['product_id'];
            $map['question_to_page'][$item['question_id']] = $item['page_id'];
            $map['product_to_question'][$item['product_id']][$item['question_id']] = $item['question_id'];
            $map['page_to_question'][$item['page_id']][$item['question_id']] = $item['question_id'];
        }

        $db->setQuery('
		SELECT c.id AS page_id, c.product_id AS product_id
		FROM `#__cbx_pages` AS c
		WHERE ' . ConfigboxDraftVisibility::sqlVisible('page', 'c') . '
		ORDER BY c.ordering');

        foreach ($db->loadAssocList() as $item) {
            $map['product_to_page'][$item['product_id']][$item['page_id']] = $item['page_id'];
            $map['page_to_product'][$item['page_id']] = $item['product_id'];
        }

        $db->setQuery('
		SELECT answer.id AS answer_id, answer.question_id AS question_id, c.id AS page_id, c.product_id AS product_id
		FROM `#__cbx_answers` AS answer
		LEFT JOIN `#__cbx_questions` AS q ON q.id = answer.question_id
		LEFT JOIN `#__cbx_pages` AS c ON c.id = q.page_id
		LEFT JOIN `#__cbx_products` AS p ON p.id = c.product_id
		WHERE ' . ConfigboxDraftVisibility::sqlVisible('answer', 'answer') . ' AND ' . ConfigboxDraftVisibility::sqlVisible('question', 'q') . ' AND ' . ConfigboxDraftVisibility::sqlVisible('page', 'c') . ' AND ' . ConfigboxDraftVisibility::sqlVisible('product', 'p') . '
		ORDER BY p.id, c.ordering, q.ordering, answer.ordering');

        foreach ($db->loadAssocList() as $item) {
            $map['answer_to_question'][$item['answer_id']] = $item['question_id'];
            $map['question_to_answer'][$item['question_id']][$item['answer_id']] = $item['answer_id'];

            $map['answer_to_product'][$item['answer_id']] = $item['product_id'];
            $map['product_to_answer'][$item['product_id']][$item['answer_id']] = $item['answer_id'];

            $map['answer_to_page'][$item['answer_id']] = $item['page_id'];
            $map['page_to_answer'][$item['page_id']][$item['answer_id']] = $item['answer_id'];
        }

        // The names from when a question was an element, as copies (docs/customization/migration-to-cb4)
        $oldNames = [
            'question_to_product' => 'element_to_product',
            'product_to_question' => 'product_to_element',
            'question_to_page' => 'element_to_page',
            'page_to_question' => 'page_to_element',
            'answer_to_question' => 'answer_to_element',
            'question_to_answer' => 'element_to_answer',
        ];

        foreach ($oldNames as $name => $oldName) {
            if (isset($map[$name])) {
                $map[$oldName] = $map[$name];
            }
        }

        // A store without a single record: nothing to keep, as it always was
        $map = ($map === []) ? null : $map;

        // Written here as well, as the loader always did (see Framework\Texts\RecordTexts::build())
        $this->entries->set('assignments', $map);

        return $map;
    }

    /**
     * Drops the map. ProcessMemory::forget() calls it.
     */
    public function forget(): void
    {
        $this->map = null;
    }
}

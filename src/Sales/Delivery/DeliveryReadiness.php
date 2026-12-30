<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Delivery;

use KenedoObserver;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Texts\RecordTexts;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Places\CountryNames;

/**
 * The check "Ready to go?" in Settings, Shipping: what a store owner should know before buyers meet the Delivery
 * section - how many of the store's shipping methods are active and for how many countries, which of the countries
 * the store sells to have no method, and which products have no weight.
 *
 * - "Countries you sell to" are the store's active countries (Settings, Countries: published) - the ones a buyer
 *   can choose as the delivery country in the checkout.
 * - A method is active when it is published and its zone holds at least one of those countries.
 * - A product has no weight when it is published, its own weight is 0 and none of its answers or questions adds
 *   one. Its cart weighs 0, so only methods whose weight band starts at 0 are offered for it.
 *
 * The check looks at the store's shipping methods. What a store's own source of options adds (DeliverySources) it
 * does not know; such a store changes the lines in the event.
 *
 * Event (KenedoObserver): onCbxDeliveryReadiness(array &$lines, array $facts) - $lines is the list of
 * DeliveryCheckLine as it will be drawn, $facts is getFacts(). Add a line, change one, take one out.
 */
class DeliveryReadiness
{
    /** The string type of a product's title */
    protected const TEXT_PRODUCT_TITLE = 1;

    public function __construct(
        protected Database $database,
        protected DeliverySettings $settings,
        protected CountryNames $countryNames,
        protected RecordTexts $texts
    ) {
    }

    /**
     * What the check found, as numbers and lists.
     *
     * @return array{
     *     methods: int,
     *     zones: int,
     *     countries: int,
     *     soldTo: int,
     *     uncovered: list<array{id: int, name: string}>,
     *     weightless: list<array{id: int, title: string}>
     * } methods: active methods; zones: zones with an active method; countries: countries the store sells to that
     *   have a method; soldTo: countries the store sells to; uncovered: those of them without a method, by name;
     *   weightless: published products without a weight, by title
     */
    public function getFacts(): array
    {
        $sold = [];
        foreach ($this->database->getRows("SELECT `id`, `country_name`, `country_2_code` FROM `#__cbx_countries` WHERE `published` = '1'") as $country) {
            $sold[(int) $country['id']] = $this->countryNames->localize((string) $country['country_2_code'], (string) $country['country_name']);
        }

        $methods = [];
        $zones = [];
        $covered = [];
        $pairs = $this->database->getRows(
            'SELECT m.`id` AS `method_id`, m.`zone_id`, x.`country_id` FROM `#__cbx_shipping_methods` AS m'
            . ' JOIN `#__cbx_xref_country_zone` AS x ON x.`zone_id` = m.`zone_id`'
            . " WHERE m.`published` = '1'"
        );
        foreach ($pairs as $pair) {
            $countryId = (int) $pair['country_id'];
            if (!isset($sold[$countryId])) {
                continue;
            }
            $methods[(int) $pair['method_id']] = true;
            $zones[(int) $pair['zone_id']] = true;
            $covered[$countryId] = true;
        }

        $uncovered = [];
        foreach (\array_diff_key($sold, $covered) as $id => $name) {
            $uncovered[] = ['id' => $id, 'name' => $name];
        }
        \usort($uncovered, static fn (array $a, array $b): int => \strnatcasecmp($a['name'], $b['name']));

        $weightless = [];
        $productIds = $this->database->getColumn(
            "SELECT p.`id` FROM `#__cbx_products` AS p WHERE p.`published` = '1' AND COALESCE(p.`baseweight`, 0) = 0"
            . ' AND NOT EXISTS (SELECT 1 FROM `#__cbx_pages` AS g JOIN `#__cbx_questions` AS q ON q.`page_id` = g.`id`'
            . ' LEFT JOIN `#__cbx_answers` AS a ON a.`question_id` = q.`id`'
            . ' WHERE g.`product_id` = p.`id` AND (COALESCE(q.`calcmodel_weight`, 0) <> 0 OR COALESCE(a.`weight`, 0) <> 0 OR COALESCE(a.`calcmodel_weight`, 0) <> 0))'
            . ' ORDER BY p.`id`'
        );
        foreach ($productIds as $productId) {
            $id = (int) $productId;
            $title = $this->texts->get(self::TEXT_PRODUCT_TITLE, $id);
            $weightless[] = ['id' => $id, 'title' => ($title !== '') ? $title : '#' . $id];
        }
        \usort($weightless, static fn (array $a, array $b): int => \strnatcasecmp($a['title'], $b['title']));

        return [
            'methods' => \count($methods),
            'zones' => \count($zones),
            'countries' => \count($covered),
            'soldTo' => \count($sold),
            'uncovered' => $uncovered,
            'weightless' => $weightless,
        ];
    }

    /**
     * The lines of the check as they are drawn (the property template `deliverycheck`): the store's own after the
     * event.
     *
     * @return list<DeliveryCheckLine>
     */
    public function getLines(): array
    {
        $facts = $this->getFacts();
        $lines = [];

        // 1. "6 methods are active in 2 zones, covering 27 countries."
        if ($facts['methods'] === 0) {
            $lines[] = new DeliveryCheckLine('methods', DeliveryCheckLine::STATE_ATTENTION, KText::_('CBX_DELIVERY_CHECK_NO_METHODS', 'No method is active yet, so buyers find no delivery to choose.'));
        } else {
            $counts = [(string) $facts['methods'], (string) $facts['zones'], (string) $facts['countries']];
            // A sentence for several of each; a count of one would read wrong in it
            $text = \in_array('1', $counts, true)
                ? KText::_('CBX_DELIVERY_CHECK_ACTIVE_COUNTS', 'Active methods: %1$s · zones: %2$s · countries covered: %3$s')
                : KText::_('CBX_DELIVERY_CHECK_ACTIVE', '%1$s methods are active in %2$s zones, covering %3$s countries.');
            $lines[] = new DeliveryCheckLine('methods', DeliveryCheckLine::STATE_OK, \sprintf($text, ...$counts));
        }

        // 2. "Countries you sell to without a method (3)", the list behind it
        if ($facts['uncovered'] === []) {
            if ($facts['methods'] !== 0) {
                $lines[] = new DeliveryCheckLine('uncovered', DeliveryCheckLine::STATE_OK, KText::_('CBX_DELIVERY_CHECK_ALL_COVERED', 'Every country you sell to has a method.'));
            }
        } else {
            $line = new DeliveryCheckLine('uncovered', DeliveryCheckLine::STATE_ATTENTION, \sprintf(KText::_('CBX_DELIVERY_CHECK_UNCOVERED', 'Countries you sell to without a method (%s)'), (string) \count($facts['uncovered'])));
            foreach ($facts['uncovered'] as $country) {
                $line->addItem($country['name']);
            }
            $line->itemsSearch = KText::_('CBX_DELIVERY_CHECK_SEARCH_COUNTRIES', 'Search countries');
            $line->itemsNote = ($this->settings->getNoMethodRule() === DeliverySettings::NO_METHOD_LATER)
                ? KText::_('CBX_DELIVERY_CHECK_UNCOVERED_NOTE_LATER', 'Buyers there can order, and you tell them the delivery cost later.')
                : KText::_('CBX_DELIVERY_CHECK_UNCOVERED_NOTE', 'Buyers there see the no-method notice.');
            $line->itemsLinkText = KText::_('CBX_DELIVERY_CHECK_ADD_ZONE', 'Add a zone');
            $line->itemsLinkUrl = 'index.php?option=com_configbox&controller=adminzones&task=edit&id=0';
            $lines[] = $line;
        }

        // 3. "2 products have no weight and count as 0 kg. Show them"
        if ($facts['weightless'] !== []) {
            $count = \count($facts['weightless']);
            $unit = $this->settings->getWeightUnit();
            $line = new DeliveryCheckLine('weightless', DeliveryCheckLine::STATE_INFO, ($count === 1)
                ? \sprintf(KText::_('CBX_DELIVERY_CHECK_WEIGHTLESS_ONE', 'One product has no weight and counts as 0 %s.'), $unit)
                : \sprintf(KText::_('CBX_DELIVERY_CHECK_WEIGHTLESS', '%1$s products have no weight and count as 0 %2$s.'), (string) $count, $unit));
            foreach ($facts['weightless'] as $product) {
                $line->addItem($product['title'], 'index.php?option=com_configbox&controller=adminproducts&task=edit&id=' . $product['id']);
            }
            $line->itemsToggle = ($count === 1) ? KText::_('CBX_DELIVERY_CHECK_SHOW_IT', 'Show it') : KText::_('CBX_DELIVERY_CHECK_SHOW_THEM', 'Show them');
            $line->itemsSearch = KText::_('CBX_DELIVERY_CHECK_SEARCH_PRODUCTS', 'Search products');
            $lines[] = $line;
        }

        // A store's own lines, or its word on ours: only lines with a text are drawn
        $checked = [];
        foreach ($this->getLinesAfterEvent($lines, $facts) as $line) {
            if ($line instanceof DeliveryCheckLine && $line->text !== '') {
                $checked[] = $line;
            }
        }

        return $checked;
    }

    /**
     * Fires onCbxDeliveryReadiness and gives back the list as the store's observers left it.
     *
     * @param list<DeliveryCheckLine> $lines
     * @param array<string, mixed>    $facts
     *
     * @return array<mixed> An observer may have put anything into it
     */
    protected function getLinesAfterEvent(array $lines, array $facts): array
    {
        KenedoObserver::triggerEvent('onCbxDeliveryReadiness', [&$lines, $facts]);

        return $lines;
    }
}

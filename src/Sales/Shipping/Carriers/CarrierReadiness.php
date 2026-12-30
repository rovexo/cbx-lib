<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

use KenedoObserver;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Texts\RecordTexts;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Pricing\Currency\CurrencyRepository;
use Rovexo\CbxCore\Sales\Delivery\DeliveryCheckLine;
use Rovexo\CbxCore\Sales\Delivery\DeliveryReadiness;
use Rovexo\CbxCore\Sales\Delivery\DeliverySettings;
use Rovexo\CbxCore\Store\Places\Countries;

/**
 * "Before carriers can give a price", under the list of carriers: whether the checkout offers delivery at all, where
 * parcels start, which products lack the size or weight every carrier asks for, and which currency is missing.
 *
 * Event (KenedoObserver): onCbxCarrierReadiness(array &$lines) - the list of DeliveryCheckLine as it will be drawn.
 */
class CarrierReadiness
{
    /** The string type of a product's title */
    protected const TEXT_PRODUCT_TITLE = 1;

    public function __construct(
        protected Database $database,
        protected DeliverySettings $settings,
        protected DeliveryReadiness $delivery,
        protected ShipFrom $shipFrom,
        protected Countries $countries,
        protected CarrierAccounts $accounts,
        protected CarrierModules $modules,
        protected CurrencyRepository $currencies,
        protected RecordTexts $texts
    ) {
    }

    /**
     * @return list<DeliveryCheckLine>
     */
    public function getLines(): array
    {
        $lines = [...$this->getSwitchLines(), $this->getStartLine(), ...$this->getProductLines(), ...$this->getCurrencyLines()];

        $checked = [];
        foreach ($this->getLinesAfterEvent($lines) as $line) {
            if ($line instanceof DeliveryCheckLine && $line->text !== '') {
                $checked[] = $line;
            }
        }

        return $checked;
    }

    /** @return string "4020 Linz, Austria"; '' while Store Information has no address */
    public function getStartText(): string
    {
        $from = $this->shipFrom->getAddress();
        if ($from === null || \trim($from->postalCode . $from->city) === '') {
            return '';
        }
        $countryId = $this->countries->getIdByCode($from->countryCode);

        return \trim($from->postalCode . ' ' . $from->city) . ', ' . (($countryId !== null) ? $this->countries->getName($countryId) : $from->countryCode);
    }

    /** @return list<DeliveryCheckLine> */
    protected function getSwitchLines(): array
    {
        if ($this->settings->isEnabled()) {
            return [];
        }
        $line = new DeliveryCheckLine('switch', DeliveryCheckLine::STATE_ATTENTION, KText::_('CBX_CARRIER_CHECK_SWITCH_OFF', 'The checkout does not offer a choice of delivery yet, so buyers see no prices of carriers.'));
        $line->linkText = KText::_('CBX_CARRIER_CHECK_SWITCH_ON', 'Turn it on in the settings');
        $line->linkUrl = 'index.php?option=com_configbox&controller=adminconfig&open=shipping_start';

        return [$line];
    }

    protected function getStartLine(): DeliveryCheckLine
    {
        $start = $this->getStartText();
        $line = ($start !== '')
            ? new DeliveryCheckLine('start', DeliveryCheckLine::STATE_OK, \sprintf(KText::_('CBX_CARRIER_CHECK_START', 'Your parcels start in %s. The address comes from Store Information.'), $start))
            : new DeliveryCheckLine('start', DeliveryCheckLine::STATE_ATTENTION, KText::_('CBX_CARRIER_CHECK_NO_START', 'Store Information has no address yet. Carriers need to know where your parcels start.'));
        if ($start === '') {
            $line->linkText = KText::_('CBX_CARRIER_CHECK_ENTER_START', 'Enter the address');
            $line->linkUrl = 'index.php?option=com_configbox&controller=adminshopdata';
        }

        return $line;
    }

    /** @return list<DeliveryCheckLine> */
    protected function getProductLines(): array
    {
        $lines = [];
        $found = [
            'sizeless' => [
                $this->getSizeless(),
                KText::_('CBX_CARRIER_CHECK_SIZELESS_ONE', 'One product has no size. Carriers give no price for it, and buyers see your own shipping methods instead.'),
                KText::_('CBX_CARRIER_CHECK_SIZELESS', '%s products have no size. Carriers give no price for them, and buyers see your own shipping methods instead.'),
            ],
            'weightless' => [
                $this->delivery->getFacts()['weightless'],
                KText::_('CBX_CARRIER_CHECK_WEIGHTLESS_ONE', 'One product has no weight. Carriers give no price for it.'),
                KText::_('CBX_CARRIER_CHECK_WEIGHTLESS', '%s products have no weight. Carriers give no price for them.'),
            ],
        ];
        foreach ($found as $key => [$products, $one, $several]) {
            $count = \count($products);
            if ($count === 0) {
                continue;
            }
            $line = new DeliveryCheckLine($key, DeliveryCheckLine::STATE_ATTENTION, ($count === 1) ? $one : \sprintf($several, (string) $count));
            foreach ($products as $product) {
                $line->addItem($product['title'], 'index.php?option=com_configbox&controller=adminproducts&task=edit&id=' . $product['id']);
            }
            $line->itemsToggle = ($count === 1) ? KText::_('CBX_DELIVERY_CHECK_SHOW_IT', 'Show it') : KText::_('CBX_DELIVERY_CHECK_SHOW_THEM', 'Show them');
            $line->itemsSearch = KText::_('CBX_DELIVERY_CHECK_SEARCH_PRODUCTS', 'Search products');
            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * Published products without a complete size, unless one of their questions or answers adds some.
     *
     * @return list<array{id: int, title: string}> By title
     */
    protected function getSizeless(): array
    {
        $adds = static fn (string $table, string $columns): string => \implode(' OR ', \array_map(static fn (string $column): string => 'COALESCE(' . $table . '.`' . $column . '`, 0) <> 0', \explode(' ', $columns)));
        $ids = $this->database->getColumn(
            "SELECT p.`id` FROM `#__cbx_products` AS p WHERE p.`published` = '1' AND (p.`size_length` = 0 OR p.`size_width` = 0 OR p.`size_height` = 0)"
            . ' AND NOT EXISTS (SELECT 1 FROM `#__cbx_pages` AS g JOIN `#__cbx_questions` AS q ON q.`page_id` = g.`id`'
            . ' LEFT JOIN `#__cbx_answers` AS a ON a.`question_id` = q.`id` WHERE g.`product_id` = p.`id` AND ('
            . $adds('q', 'size_length_calc size_width_calc size_height_calc') . ' OR '
            . $adds('a', 'size_length size_width size_height size_length_calc size_width_calc size_height_calc') . ')) ORDER BY p.`id`'
        );
        $products = [];
        foreach ($ids as $id) {
            $title = $this->texts->get(self::TEXT_PRODUCT_TITLE, (int) $id);
            $products[] = ['id' => (int) $id, 'title' => ($title !== '') ? $title : '#' . $id];
        }
        \usort($products, static fn (array $a, array $b): int => \strnatcasecmp($a['title'], $b['title']));

        return $products;
    }

    /** @return list<DeliveryCheckLine> */
    protected function getCurrencyLines(): array
    {
        $lines = [];
        foreach ($this->accounts->getActive() as $account) {
            $module = $this->modules->find($account->moduleKey);
            $code = ($module instanceof HasFixedCurrency) ? $module->getCurrency() : '';
            if ($module === null || $code === '' || isset($lines[$code]) || ($this->currencies->find($code)->rate ?? 0.0) > 0) {
                continue;
            }
            $line = new DeliveryCheckLine('currency-' . $code, DeliveryCheckLine::STATE_ATTENTION, \sprintf(KText::_('CBX_CARRIER_CHECK_CURRENCY', 'Your store has no exchange rate for %1$s, so prices of %2$s cannot be shown.'), $code, $module->getTitle()));
            $line->linkText = KText::_('CBX_CARRIER_CHECK_ADD_CURRENCY', 'Add the currency');
            $line->linkUrl = 'index.php?option=com_configbox&controller=admincurrencies&task=edit&id=0';
            $lines[$code] = $line;
        }

        return \array_values($lines);
    }

    /**
     * @param list<DeliveryCheckLine> $lines
     *
     * @return array<mixed> An observer may have put anything into it
     */
    protected function getLinesAfterEvent(array $lines): array
    {
        KenedoObserver::triggerEvent('onCbxCarrierReadiness', [&$lines]);

        return $lines;
    }
}

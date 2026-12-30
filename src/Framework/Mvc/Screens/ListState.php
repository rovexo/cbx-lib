<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Screens;

use Rovexo\CbxCore\Framework\Mvc\Model;
use Rovexo\CbxCore\Framework\Mvc\Records\SortDirection;
use Rovexo\CbxCore\Framework\Mvc\ViewTools;
use Rovexo\CbxCore\Framework\Properties\Property;

/**
 * What a list shows - filters, page and order: what the request asks for, else what the session remembers of the list.
 *
 * Each list has a key of its own in the session (`KenedoView::getListInstanceKey()`), so two lists of the same view on
 * one form do not share a page or a filter.
 */
class ListState
{
    /** The value of "no filter": the first choice of a filter's dropdown, and an emptied search field */
    protected const NO_FILTER = ['all', '', null];

    public function __construct(protected SortDirection $direction)
    {
    }

    /**
     * @return string A list's key, fit to be a part of a name in the session
     */
    public function cleanKey(string $key): string
    {
        return (string) \preg_replace('/[^a-z0-9_\-]/', '', \strtolower($key));
    }

    /**
     * Only the values of NO_FILTER mean "no filter". '0' does not: it is the "No" of a yes/no filter, and something
     * people search for.
     *
     * @param array<string> $names As `KenedoModel::getFilterNames()` gives them
     * @return array<string, mixed> Filter name => value
     */
    public function getFilters(string $key, array $names): array
    {
        $filters = [];

        foreach ($names as $name) {
            $place = $key . '.' . $name;
            $value = ViewTools::getUpdatedState($place, 'filter_' . \str_replace('.', '$', $name), '', 'string');

            if (\in_array($value, self::NO_FILTER, true)) {
                ViewTools::unsetState($place);
            } else {
                $filters[$name] = $value;
            }
        }

        return $filters;
    }

    /**
     * The page the list shows. Another page size and other filters lead back to the first page: the old start means
     * nothing in either.
     *
     * "Other" is told by comparing with what the list showed before this request. Of a list that was only shown,
     * nothing is remembered: then its page size was the default one, and its filters are unknown, not different.
     *
     * @param array<mixed> $filters      All the list uses, also those that a form around the list sets
     * @param int          $defaultLimit Records on a page of a list whose page size nobody chose
     * @return array{start: int, limit: int} A limit of 0 means all records
     */
    public function getPagination(string $key, array $filters, int $defaultLimit): array
    {
        $formerLimit = $this->toNumber(ViewTools::getState($key . '.listing_limit', $defaultLimit));
        $formerFilters = ViewTools::getState($key . '.listing_filter_fingerprint');

        $page = [
            'start' => \max(0, $this->toNumber(ViewTools::getUpdatedState($key . '.listing_start', 'limitstart', 0, 'int'))),
            'limit' => \max(0, $this->toNumber(ViewTools::getUpdatedState($key . '.listing_limit', 'limit', $defaultLimit, 'int'))),
        ];

        $currentFilters = $this->getFingerprint($filters);
        ViewTools::setState($key . '.listing_filter_fingerprint', $currentFilters);

        $isFirstPage = $page['limit'] === 0
            || $page['limit'] !== $formerLimit
            || ($formerFilters !== null && $formerFilters !== $currentFilters);

        return $isFirstPage ? $this->moveTo($key, $page, 0) : $page;
    }

    /**
     * Keeps the start on a page the list has.
     *
     * Records are deleted while the session remembers the page: who deletes the only record of page 7 sees page 6. A
     * start between two pages comes from a link that was made for another page size; it goes to the start of its page.
     *
     * @param array{start: int, limit: int} $page
     * @param int                           $total Records the list has with its filters
     * @return array{start: int, limit: int}
     */
    public function getPageWithin(string $key, array $page, int $total): array
    {
        $limit = $page['limit'];

        if ($limit <= 0) {
            return $page;
        }

        $start = $page['start'] - ($page['start'] % $limit);

        if ($start > 0 && $start >= $total) {
            $start = $total > 0 ? \intdiv($total - 1, $limit) * $limit : 0;
        }

        return $this->moveTo($key, $page, $start);
    }

    /**
     * @return list<array{propertyName: string, direction: string}> As `KenedoModel::getRecords()` takes it; empty where
     *                                                              the list has no order
     */
    public function getOrdering(string $key, ?string $defaultProperty, string $defaultDirection): array
    {
        $property = ViewTools::getUpdatedState($key . '.listing_order_property_name', 'listing_order_property_name', $defaultProperty, 'string');
        $direction = ViewTools::getUpdatedState($key . '.listing_order_dir', 'listing_order_dir', $defaultDirection, 'string');

        if (!\is_string($property) || \in_array($property, ['', '0'], true)) {
            return [];
        }

        return [['propertyName' => $property, 'direction' => $this->direction->of($direction)]];
    }

    /**
     * How a list is sorted that nobody sorted yet: as the model says, else by its field of the type `ordering`.
     *
     * @param array<Property> $columns The list's columns
     * @return array{0: string|null, 1: string} Property name, `ASC` or `DESC`
     */
    public function getDefaultOrdering(Model $model, array $columns): array
    {
        $default = $model->getDefaultListSort();

        if (\is_array($default) && !empty($default[0]) && \is_string($default[0])) {
            return [$default[0], $this->direction->of($default[1] ?? null)];
        }

        $property = null;

        foreach ($columns as $column) {
            $property = $column->getType() === 'ordering' ? $column->propertyName : $property;
        }

        return [$property, 'ASC'];
    }

    /**
     * Remembered too: the next page load without a start in its address reads the session.
     *
     * @param array{start: int, limit: int} $page
     * @return array{start: int, limit: int}
     */
    protected function moveTo(string $key, array $page, int $start): array
    {
        if ($start !== $page['start']) {
            $page['start'] = $start;
            ViewTools::setState($key . '.listing_start', $start);
        }

        return $page;
    }

    /**
     * Values as texts and names in order: the same filter is a number in the record of a form around the list, and a
     * text in the request that follows.
     *
     * @param array<mixed> $filters
     */
    protected function getFingerprint(array $filters): string
    {
        $filters = \array_map('strval', \array_filter($filters, 'is_scalar'));
        \ksort($filters);

        return \md5((string) \json_encode($filters));
    }

    protected function toNumber(mixed $value): int
    {
        return \is_scalar($value) ? (int) $value : 0;
    }
}

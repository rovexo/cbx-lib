<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Listing;

use KenedoHtml;
use KText;

/**
 * The controls of a list's filters. They have no ids: two lists of the same records on one page would have the same,
 * and the scripts go by class and name.
 */
class FilterControls
{
    /**
     * @param string $label The column's
     * @param string $chosen '' when nothing is searched for
     * @return string HTML
     */
    public function renderSearch(string $name, string $label, string $chosen): string
    {
        return '			<input
				class="cb-list-filter form-control"
				placeholder="' . KText::sprintf('Filter by %s', $label) . '"
				type="search" value="' . \hsc($chosen) . '"
				name="' . \hsc($name) . '" />

			<button type="button" class="cb-list-filter-btn btn btn-outline-secondary">' . KText::_('Filter') . '</button>
			';
    }

    /**
     * @param array<array-key, mixed> $choices
     * @param string|list<string>|null $chosen
     * @return string HTML
     */
    public function renderDropdown(string $name, array $choices, string|array|null $chosen): string
    {
        // '' for the id: null would make the name the id
        return (string) KenedoHtml::getSelectField($name, $choices, $chosen, 'all', false, 'cb-list-filter form-select', '');
    }

    /**
     * The first choice, which shows every record: "Status: all".
     */
    public function getLabelForAll(string $label): string
    {
        return \sprintf((string) KText::_('KENEDO_LIST_FILTER_ALL', '%s: all'), $label);
    }
}

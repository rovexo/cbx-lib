<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Listing;

use KLink;
use KText;

/**
 * What a field prints around its text in a list of the back office: the link to the record, and the column's heading
 * that sorts the list.
 */
class ListMarkup
{
    /**
     * @param string $content HTML of the cell
     * @param string $component Where the record's form is, with $controller
     */
    public function linkToRecord(string $content, string $component, string $controller, int $recordId): string
    {
        $list = 'index.php?option=' . \hsc($component) . '&controller=' . \hsc($controller);
        $returnUrl = (string) KLink::base64UrlEncode(KLink::getRoute($list, false));
        $href = (string) KLink::getRoute($list . '&task=edit&id=' . $recordId . '&return=' . $returnUrl);

        return '		<a class="cb-list-link"
		   data-controller="' . \hsc($controller) . '"
		   data-task="edit"
		   data-id="' . $recordId . '"
		   data-return-url="' . \hsc($returnUrl) . '"
		   title="' . \hsc(KText::_('ID') . ' ' . $recordId) . '"
		   href="' . $href . '">
			' . $content . '		</a>
		';
    }

    /**
     * @param array<array-key, mixed> $sorting How the list is sorted: a list of propertyName and direction
     * @return string HTML
     */
    public function renderSortingHead(string $fieldName, string $label, array $sorting): string
    {
        $direction = $this->getDirection($fieldName, $sorting);

        return '			<a data-property-name="' . \hsc($fieldName) . '"
			   data-current-direction="' . $direction . '"
			   class="trigger-order-list ' . (($direction !== '') ? 'active' : 'inactive') . '">
				<span class="property-listing-label">' . \hsc($label) . '</span>
				<i class="fa ' . (($direction === 'desc') ? 'fa-sort-amount-down' : 'fa-sort-amount-up') . '"></i>
			</a>
			';
    }

    /**
     * @param array<array-key, mixed> $sorting
     * @return string asc or desc; '' when the list is not sorted by the field
     */
    protected function getDirection(string $fieldName, array $sorting): string
    {
        foreach ($sorting as $rule) {
            if (\is_array($rule) && ($rule['propertyName'] ?? null) === $fieldName) {
                $direction = $rule['direction'] ?? '';

                return (\is_string($direction) && \strtolower($direction) === 'desc') ? 'desc' : 'asc';
            }
        }

        return '';
    }
}

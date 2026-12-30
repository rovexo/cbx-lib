<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Screens;

use KRequest;
use Rovexo\CbxCore\Framework\Http\Link;
use Rovexo\CbxCore\Framework\Mvc\View;
use Rovexo\CbxCore\Framework\Mvc\ViewTools;
use Rovexo\CbxCore\Framework\Properties\Property;
use Rovexo\CbxCore\Framework\Texts\Text;

/**
 * What a list writes into its page for the scripts: with it they load the list again and open the form of a new record.
 */
class ListingData
{
    /**
     * @param array<Property>                                             $columns
     * @param array{start: int, limit: int}                               $page
     * @param array<array{propertyName: string, direction: string}>       $ordering
     * @param string                                                      $ownerModel    @see EmbeddedList
     * @param string                                                      $ownerProperty
     * @return array<string, mixed>
     */
    public function get(View $view, array $columns, array $page, array $ordering, string $ownerModel, string $ownerProperty): array
    {
        $address = 'index.php?option=' . $this->escape($view->component) . '&controller=' . $this->escape($view->controllerName);
        $here = $address . '&lang=' . $this->escape(Text::getLanguageCode());
        $return = Link::base64UrlEncode(Link::getRoute($here, false));

        return [
            'base-url' => Link::getRoute($here),
            'option' => $this->escape($view->component),
            'controller' => $this->escape($view->controllerName),
            'task' => 'display',
            'output_mode' => 'view_only',
            'list_instance_key' => $this->escape($view->getListInstanceKey()),
            'groupKey' => $this->escape(ViewTools::getGroupingKey($columns)),
            'limitstart' => $this->escape($page['start']),
            'limit' => $this->escape($page['limit']),
            'listing_order_property_name' => $this->escape($ordering[0]['propertyName'] ?? ''),
            'listing_order_dir' => $this->escape($ordering[0]['direction'] ?? ''),
            'return' => $return,
            'ids' => '',
            'ordering-items' => '',
            'foreignKeyField' => KRequest::getKeyword('foreignKeyField', $view->foreignKeyField ?: ''),
            'foreignKeyPresetValue' => KRequest::getKeyword('foreignKeyPresetValue', $view->foreignKeyPresetValue ?: ''),
            'ownerModel' => $this->escape($ownerModel),
            'ownerProperty' => $this->escape($ownerProperty),
            'add-link' => $this->getAddLink($view, $address, $return),
        ];
    }

    /**
     * The form of a new record. One in a list inside a form begins with the record around it.
     */
    protected function getAddLink(View $view, string $address, string $return): string
    {
        $link = $address . '&task=edit&id=0';

        if (!empty($view->foreignKeyField)) {
            $link .= '&prefill_' . $view->foreignKeyField . '=' . $view->foreignKeyPresetValue;
        }

        $field = KRequest::getKeyword('foreignKeyField');

        if ($field) {
            $link .= '&prefill_' . $field . '=' . KRequest::getInt('foreignKeyPresetValue', 0);
        }

        return Link::base64UrlEncode(Link::getRoute($link . '&return=' . $return, false));
    }

    protected function escape(mixed $value): string
    {
        return hsc(\is_scalar($value) ? (string) $value : '');
    }
}

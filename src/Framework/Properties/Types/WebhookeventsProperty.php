<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxWebhookEvents;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Properties\Listing\FilterConditions;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\KeyLists;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function array_filter;
use function defined;
use function implode;

defined('CB_VALID_ENTRY') or die();

/**
 * The events a webhook subscribes to, stored as the comma-separated list
 * #__cbx_webhooks.events holds. One checkbox per event from ConfigboxWebhookEvents, grouped;
 * an event added there appears here without touching this type. Validation REFUSES an unknown key
 * rather than dropping it - the same policy as the API token scopes, for the same reason: a
 * silently dropped event surfaces later as a delivery that never came.
 */
#[LegacyName('KenedoPropertyWebhookevents')]
class WebhookeventsProperty extends KenedoProperty
{
    /**
     * The wire shape: the comma-separated list of event keys, the same string the column holds.
     * Declared so the type generator treats the field as writable through this key (its scalar
     * list does not know this type) and documents the vocabulary.
     *
     * @return array<string, mixed>
     */
    public function getApiValueSchema()
    {
        return [
            'type'        => 'string',
            'description' => 'Comma-separated event keys, from: '.implode(', ', Cbx::get(WebhookEvents::class)->getKeys()).'. An unknown key is refused.',
            'pattern'     => '^[a-z_.]+(,[a-z_.]+)*$',
        ];
    }

    /**
     * The hidden input the template posts next to the inputs, so that nothing chosen is a choice, not "unchanged".
     *
     * @return string
     */
    public function getRequestMarkerName()
    {
        return $this->propertyName.'_submitted';
    }

    /**
     * Checkboxes send nothing when none are ticked; the template posts a marker so that reads as
     * a deliberate empty set (refused on this required field) rather than "unchanged".
     *
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        $data->{$this->propertyName} = Cbx::get(KeyLists::class)->fromRequest($this->propertyName, $this->getRequestMarkerName());
    }

    /**
     * @param object $data
     * @return true
     * @throws KenedoValidationException
     */
    public function check($data)
    {
        parent::check($data);

        $value = isset($data->{$this->propertyName}) ? (string) $data->{$this->propertyName} : '';

        if ($value === '') {
            return true;
        }

        $events = Cbx::get(WebhookEvents::class);
        $renamed = $events->getRenamedKeys();

        foreach (Cbx::get(KeyLists::class)->split($value) as $key) {
            if ($events->isKnown($key)) {
                continue;
            }

            throw KenedoValidationException::forProperty($this, isset($renamed[$key])
                ? KText::sprintf('The event %s was renamed. Use %s.', $key, implode(' / ', $renamed[$key]))
                : KText::sprintf('Unknown event %s. The events are %s.', $key, implode(', ', $events->getKeys())));
        }

        return true;
    }

    /**
     * @return array<string, string>
     */
    protected function getPossibleFilterValues()
    {
        $options = [];
        $options['all'] = KenedoProperty::getFilterAllOptionLabel($this->getListLabel());

        foreach (Cbx::get(WebhookEvents::class)->getAll() as $key => $event) {
            $options[$key] = $event['label'];
        }

        return $options;
    }

    /**
     * Exact set membership via FIND_IN_SET, never a LIKE.
     *
     * @param array<string, mixed> $filters
     * @return string[]
     */
    public function getWheres($filters)
    {
        $wheres = [];

        foreach ($filters as $filterName => $value) {
            if ($this->filterNameApplies($filterName)) {
                $wheres[] = Cbx::get(FilterConditions::class)->writeHasKey($this->getTableAlias(), $this->getTableColumnName(), $value);
            }
        }

        return array_values(array_filter($wheres));
    }

    /**
     * The list cell: the keys as chips, each titled with its label - compact, and what a developer
     * reading the receiver's code looks for.
     *
     * @param object $record
     * @return string
     */
    public function getOutputValueFromRecordData($record)
    {
        $value = isset($record->{$this->propertyName}) ? (string) $record->{$this->propertyName} : '';
        $events = Cbx::get(WebhookEvents::class)->getAll();
        $chips = [];

        foreach (Cbx::get(KeyLists::class)->split($value) as $key) {
            $chips[] = '<code class="cb-webhook-event-chip" title="'.hsc(isset($events[$key]) ? $events[$key]['label'] : '').'">'.hsc($key).'</code>';
        }

        return implode(' ', $chips);
    }
}

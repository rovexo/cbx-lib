<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Tokens;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Which area an entity of the API belongs to: what the REST controller and the MCP tools read to decide which
 * scope reading or writing the entity needs.
 */
class EntityAreas
{
    /**
     * The basic lists: every key of the store and everybody who may open CBX reads them. Changing them needs
     * settings:manage.
     */
    public const BASIC_LISTS = ['currency', 'tax-class', 'salutation', 'country', 'state', 'county', 'city', 'zone', 'customer-group', 'deal-stage'];

    /** Records read with manage: the address of a webhook can be a secret itself */
    protected const READ_BY_WRITERS = ['webhook'];

    /** The area of a record nobody declared: no key has it (getOf()) */
    public const UNDECLARED = '';

    public function __construct(protected TokenScopes $scopes)
    {
    }

    /**
     * @return array<string, string> Entity => area
     */
    #[LegacyName('ConfigboxApiTokenHelper::getEntityAreas')]
    public function getAll(): array
    {
        return [
            'product' => TokenScopes::AREA_CATALOG,
            'page' => TokenScopes::AREA_CATALOG,
            'question' => TokenScopes::AREA_CATALOG,
            'answer' => TokenScopes::AREA_CATALOG,
            'product-list' => TokenScopes::AREA_CATALOG,
            'product-list-assignment' => TokenScopes::AREA_CATALOG,
            'calculation' => TokenScopes::AREA_CATALOG,
            'calculation-code' => TokenScopes::AREA_CATALOG,
            'calculation-matrix' => TokenScopes::AREA_CATALOG,
            'product-detail-pane' => TokenScopes::AREA_CATALOG,
            'product-media' => TokenScopes::AREA_CATALOG,
            'example' => TokenScopes::AREA_CATALOG,
            'summary-panel-download' => TokenScopes::AREA_CATALOG,
            'summary-panel-image' => TokenScopes::AREA_CATALOG,
            'quote' => TokenScopes::AREA_QUOTES,
            'quote-line' => TokenScopes::AREA_QUOTES,
            'quote-line-config' => TokenScopes::AREA_QUOTES,
            'quote-tax-rate' => TokenScopes::AREA_QUOTES,
            'sales-order' => TokenScopes::AREA_ORDERS,
            'order-line' => TokenScopes::AREA_ORDERS,
            'order-line-config' => TokenScopes::AREA_ORDERS,
            'order-tax-rate' => TokenScopes::AREA_ORDERS,
            'payment' => TokenScopes::AREA_PAYMENTS,
            'tax-exemption' => TokenScopes::AREA_PAYMENTS,
            'customer' => TokenScopes::AREA_CUSTOMERS,
            'address' => TokenScopes::AREA_CUSTOMERS,
            'review' => TokenScopes::AREA_CUSTOMERS,
            'party' => TokenScopes::AREA_CUSTOMERS,
            'party-relationship' => TokenScopes::AREA_CUSTOMERS,
            'company' => TokenScopes::AREA_CUSTOMERS,
            'sales-partner-product' => TokenScopes::AREA_CUSTOMERS,
            'sales-partner-territory' => TokenScopes::AREA_CUSTOMERS,
            'regional-sales-manager' => TokenScopes::AREA_CUSTOMERS,
            'chat-conversation' => TokenScopes::AREA_CONVERSATIONS,
            'chat-turn' => TokenScopes::AREA_CONVERSATIONS,
            'chat-event' => TokenScopes::AREA_CONVERSATIONS,
            'chat-outreach' => TokenScopes::AREA_CONVERSATIONS,
            'chat-recommendation' => TokenScopes::AREA_CONVERSATIONS,
            'chat-recommendation-evidence' => TokenScopes::AREA_CONVERSATIONS,
            'chat-recommendation-note' => TokenScopes::AREA_CONVERSATIONS,
            'settings' => TokenScopes::AREA_SETTINGS,
            'store' => TokenScopes::AREA_SETTINGS,
            'currency' => TokenScopes::AREA_SETTINGS,
            'tax-class' => TokenScopes::AREA_SETTINGS,
            'eu-vat-rate' => TokenScopes::AREA_SETTINGS,
            'shipper' => TokenScopes::AREA_SETTINGS,
            'carrier-account' => TokenScopes::AREA_SETTINGS,
            'shipping-method' => TokenScopes::AREA_SETTINGS,
            'payment-method' => TokenScopes::AREA_SETTINGS,
            'payment-provider' => TokenScopes::AREA_SETTINGS,
            'notification' => TokenScopes::AREA_SETTINGS,
            'salutation' => TokenScopes::AREA_SETTINGS,
            'country' => TokenScopes::AREA_SETTINGS,
            'state' => TokenScopes::AREA_SETTINGS,
            'county' => TokenScopes::AREA_SETTINGS,
            'city' => TokenScopes::AREA_SETTINGS,
            'zone' => TokenScopes::AREA_SETTINGS,
            'customer-group' => TokenScopes::AREA_SETTINGS,
            'deal-stage' => TokenScopes::AREA_SETTINGS,
            'webhook' => TokenScopes::AREA_CONNECTIONS,
            'webhook-delivery' => TokenScopes::AREA_CONNECTIONS,
            'connector' => TokenScopes::AREA_CODE,
        ];
    }

    /**
     * What reading or changing an entity needs. A basic list is read with the floor; `connector` is PHP and is read
     * and changed with code:manage.
     *
     * @param object|null $model The entity's model, where the caller has it
     */
    public function getScope(string $entity, string $level, ?object $model = null): string
    {
        if ($level === TokenScopes::LEVEL_VIEW && \in_array($entity, static::BASIC_LISTS, true)) {
            return $this->scopes->of(TokenScopes::AREA_LISTS, TokenScopes::LEVEL_VIEW);
        }

        $area = $this->getOf($entity, $model);

        if ($area === TokenScopes::AREA_CODE || \in_array($entity, static::READ_BY_WRITERS, true)) {
            $level = TokenScopes::LEVEL_MANAGE;
        }

        return $this->scopes->of($area, $level);
    }

    /**
     * The area of an entity. A model that names its own with getApiArea() decides. A record that names none and is
     * in no list is closed: UNDECLARED, which no key holds.
     *
     * @param object|null $model The entity's model, where the caller has it
     * @return string An area of TokenScopes::getAreas(), or UNDECLARED
     */
    #[LegacyName('ConfigboxApiTokenHelper::getAreaForEntity')]
    public function getOf(string $entity, ?object $model = null): string
    {
        if ($model !== null && \method_exists($model, 'getApiArea')) {
            $declared = $model->getApiArea();
            if (\is_string($declared) && $declared !== '' && isset($this->scopes->getAreas()[$declared])) {
                return $declared;
            }
        }

        return $this->getAll()[$entity] ?? static::UNDECLARED;
    }
}

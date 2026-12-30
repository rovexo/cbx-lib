<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Webhooks;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Where an event is described on the documentation site: one page per group, an anchor per event.
 *
 * A store replaces this class with `CbxCustom\Api\Webhooks\WebhookEventReference`.
 */
class WebhookEventReference
{
    /** Where the webhook reference lives on the documentation site */
    public const REFERENCE_URL = 'https://docs.cbx-configurator.com/docs/technical/reference/webhooks';

    /**
     * The groups' text keys with their English titles - the reference's page names are the English titles
     * (webhooks/<slug of the title>.md), whatever the reader's language.
     */
    public const GROUP_TITLES = [
        'WEBHOOK_GROUP_QUOTES' => 'Quotes',
        'WEBHOOK_GROUP_ORDERS' => 'Orders and payments',
        'WEBHOOK_GROUP_COMPANIES' => 'Companies and their people',
        'WEBHOOK_GROUP_REQUESTS' => 'Requests and invitations',
        'WEBHOOK_GROUP_TERRITORIES' => 'Territories',
        'WEBHOOK_GROUP_CATALOG' => 'Catalog',
        'WEBHOOK_GROUP_MATERIALS' => 'Materials',
        'WEBHOOK_GROUP_CHECKOUT' => 'Classic checkout',
        'WEBHOOK_GROUP_SYSTEM_ACCESSES' => 'Purchasing and ERP systems',
        'WEBHOOK_GROUP_RECOMMENDATIONS' => 'Recommendations',
    ];

    public function __construct(protected WebhookEvents $events)
    {
    }

    /**
     * Where an event's data shape is described: its section in the webhook reference (the envelope, and the
     * resource it carries linked from there). Without a key, or for one the reference has no page for: the
     * reference's start, with the envelope, the headers and the signature.
     *
     * @param string $key An event key, '' for the reference itself
     */
    #[LegacyName('ConfigboxWebhookEvents::getReferenceUrl')]
    public function getUrl(string $key = ''): string
    {
        $events = $this->events->getAll();

        if ($key !== '' && isset($events[$key])) {
            foreach (static::GROUP_TITLES as $textKey => $english) {
                if (KText::_($textKey, $english) === $events[$key]['group']) {
                    $page = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($english)), '-');

                    return static::REFERENCE_URL . '/' . $page . '#' . str_replace(['.', '_'], '-', $key);
                }
            }
        }

        return static::REFERENCE_URL . '/';
    }
}

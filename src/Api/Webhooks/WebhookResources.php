<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Webhooks;

use ConfigboxApiRepresentation;
use ConfigboxApiResources;
use ConfigboxEntityApiHelper;
use KenedoNotFoundException;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The resource an event carries, exactly as its REST GET returns it: a commerce resource's representation, or an
 * entity's record.
 *
 * It asks the classes from before the namespaces (ConfigboxApiResources, ConfigboxApiRepresentation,
 * ConfigboxEntityApiHelper); when they have moved, this one asks their services.
 *
 * A store replaces this class with `CbxCustom\Api\Webhooks\WebhookResources`.
 */
class WebhookResources
{
    /**
     * @param string|null $type The resource type of an event; null for an event without one
     * @return array<array-key, mixed>|object|null The resource; null when there is none of that id
     */
    #[LegacyName('ConfigboxWebhookEvents::getResource')]
    public function get(?string $type, int $id): array|object|null
    {
        if ($type === null) {
            return null;
        }

        if ($this->isCommerceResource($type)) {
            $resource = $this->getRepresentation($type, $id);

            if ($resource !== null) {
                foreach ($this->getWithheldFields($type) as $field) {
                    unset($resource[$field]);
                }
            }

            return $resource;
        }

        try {
            return $this->getEntityRecord($type, $id);
        } catch (KenedoNotFoundException) {
            return null;
        }
    }

    /**
     * The fields of a resource's GET that no webhook carries: the store's internal note on a quote goes to no
     * subscriber, whoever they are.
     *
     * @return list<string>
     */
    #[LegacyName('ConfigboxWebhookEvents::getWithheldFields')]
    public function getWithheldFields(?string $type): array
    {
        return ($type === 'quote') ? ['internalNote', 'internalNoteUpdatedAt', 'internalNoteUpdatedById'] : [];
    }

    /**
     * @return bool Whether the type is a resource of the Commerce API (and not a catalog entity)
     */
    protected function isCommerceResource(string $type): bool
    {
        return (bool) ConfigboxApiResources::getResource($type);
    }

    /**
     * @return array<array-key, mixed>|null
     */
    protected function getRepresentation(string $type, int $id): ?array
    {
        $resource = ConfigboxApiRepresentation::get($type, $id);

        return \is_array($resource) ? $resource : null;
    }

    /**
     * @return array<array-key, mixed>|object|null The entity's record as the entity API gives it (a list of fields)
     * @throws KenedoNotFoundException
     */
    protected function getEntityRecord(string $type, int $id): array|object|null
    {
        $record = ConfigboxEntityApiHelper::getOne($type, $id);

        return (\is_array($record) || \is_object($record)) ? $record : null;
    }
}

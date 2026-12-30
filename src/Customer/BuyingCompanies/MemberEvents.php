<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\BuyingCompanies;

use ConfigboxApiRepresentation;
use Rovexo\CbxCore\Api\Webhooks\ResourceChanges;
use Rovexo\CbxCore\Api\Webhooks\WebhookEmitter;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;

/**
 * Tells the store's observers (onConfigboxCommerceEvent) and its webhooks what happened to a member of a
 * company: member.added, member.changed, member.removed.
 *
 * A change is told with what changed: the member's picture (the API's `member` resource) before and after
 * are compared, and nothing is told when they are the same.
 */
class MemberEvents
{
    public function __construct(protected WebhookEmitter $webhooks, protected ResourceChanges $resourceChanges)
    {
    }

    /**
     * @param int $relationshipId The member's works_at row
     * @return array<array-key, mixed>|null The member as the API shows them; null for a row that is not there
     */
    public function getPicture(int $relationshipId): ?array
    {
        $picture = ConfigboxApiRepresentation::get('member', $relationshipId);

        return \is_array($picture) ? $picture : null;
    }

    /**
     * @param int $actorPartyId Who added them; 0: the store
     */
    public function tellAdded(int $relationshipId, int $actorPartyId): void
    {
        $this->emit(WebhookEvents::MEMBER_ADDED, $relationshipId, [], $actorPartyId, 'added');
    }

    /**
     * Tells what changed since the picture was taken; nothing when nothing did.
     *
     * @param array<array-key, mixed>|null $before getPicture() before the change
     * @param int $actorPartyId Who changed them; 0: the store
     */
    public function tellChanged(?array $before, int $relationshipId, int $actorPartyId): void
    {
        $changes = $this->diff($before, $this->getPicture($relationshipId));

        if ($changes !== []) {
            $this->emit(WebhookEvents::MEMBER_CHANGED, $relationshipId, $changes, $actorPartyId);
        }
    }

    /**
     * @param array<array-key, mixed>|null $before getPicture() before the row was deleted: what the event
     *                                             carries, since the member cannot be read any more
     * @param int $actorPartyId Who removed them; 0: the store
     */
    public function tellRemoved(int $relationshipId, ?array $before, int $actorPartyId): void
    {
        $this->emit(WebhookEvents::MEMBER_REMOVED, $relationshipId, [], $actorPartyId, 'removed', $before);
    }

    /**
     * @param array<array-key, mixed>|null $before
     * @param array<array-key, mixed>|null $after
     * @return array<array-key, mixed> Field => [before, after]; empty when either picture is missing
     */
    protected function diff(?array $before, ?array $after): array
    {
        return $this->resourceChanges->diff($before, $after);
    }

    /**
     * @param array<array-key, mixed> $changes
     * @param string $keyPart Makes the delivery's key; '' for the time of the event
     * @param array<array-key, mixed>|null $before The resource for an event about something that is gone
     */
    protected function emit(string $event, int $relationshipId, array $changes, int $actorPartyId, string $keyPart = '', ?array $before = null): void
    {
        $this->webhooks->emit($event, $relationshipId, $changes, ['byPartyId' => $actorPartyId], $keyPart, $before);
    }
}

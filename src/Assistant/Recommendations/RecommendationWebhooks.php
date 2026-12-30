<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use KLog;
use Rovexo\CbxCore\Api\Webhooks\WebhookEmitter;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;
use Rovexo\CbxCore\Framework\Data\Row;
use Throwable;

/**
 * Tells the store's webhooks about a recommendation: recommendation.created, recommendation.assigned and
 * recommendation.status_changed. A failure is logged and never stops the change.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\RecommendationWebhooks`.
 */
class RecommendationWebhooks
{
    public function __construct(protected RecommendationActor $actor, protected WebhookEmitter $emitter)
    {
    }

    /**
     * @param object|null $before The recommendation before the change, null for a new one
     * @param object      $after  The recommendation as it is now
     * @param string      $what   status, assigned or created
     */
    public function emit(?object $before, object $after, string $what): void
    {
        $now = new Row(get_object_vars($after));
        $id = $now->int('id');

        try {
            $changes = [];

            if ($before !== null) {
                $was = new Row(get_object_vars($before));

                if ($what === 'status') {
                    $changes['status'] = [$was->string('status'), $now->string('status')];
                }

                if ($what === 'assigned') {
                    $changes['assigned_to_id'] = [$was->intOrNull('assigned_to_id'), $now->intOrNull('assigned_to_id')];
                }
            }

            $this->send($what, $id, $changes, ['by' => $this->actor->getName()], $what . ':' . microtime(true));
        } catch (Throwable $e) {
            KLog::log('Recommendations: the webhook for #' . $id . ' failed: ' . $e->getMessage(), 'error');
        }
    }

    /**
     * Hands the event to the webhooks.
     *
     * @param string                $what    status, assigned or created
     * @param array<string, mixed>  $changes field => [from, to]
     * @param array<string, mixed>  $context What the event knows beyond the recommendation
     * @param string                $key     What makes this occurrence unique
     */
    protected function send(string $what, int $id, array $changes, array $context, string $key): void
    {
        $event = match ($what) {
            'created' => WebhookEvents::RECOMMENDATION_CREATED,
            'assigned' => WebhookEvents::RECOMMENDATION_ASSIGNED,
            default => WebhookEvents::RECOMMENDATION_STATUS_CHANGED,
        };

        $this->emitter->emit($event, $id, $changes, $context, $key);
    }
}

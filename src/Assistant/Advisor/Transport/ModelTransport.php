<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Transport;

use ConfigboxAiGateway;
use ConfigboxAiModels;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The only place in the advisor's services that sends a request to a language model.
 *
 * It asks the classes from before the namespaces (ConfigboxAiGateway, ConfigboxAiModels), which resolve the
 * model, take the key, translate the wire format and post. There is no streaming and no retry: one blocking
 * request, 90 seconds unless the caller says otherwise (a review says 300). What the gateway throws
 * (ConfigboxAiProviderException) passes through unchanged.
 *
 * Every call of the old classes is a protected method of its own, so a class that extends this one answers
 * without them: the tests' double, the replay of the old-against-new comparison. When the gateway is moved,
 * this class is its front.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Transport\ModelTransport`.
 */
class ModelTransport
{
    /** Seconds one request may take when the caller names no time (the gateway's own default) */
    public const DEFAULT_TIMEOUT = 90;

    /**
     * One request to the model the payload names.
     *
     * @param array<array-key, mixed> $payload An Anthropic Messages API request; `model` is a model choice
     * @param int                     $timeout Seconds
     * @return array<array-key, mixed> The answer in the Anthropic Messages API shape (content, stop_reason, usage)
     * @throws \Exception What the gateway throws: safe to show a visitor, the details are in the log
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::callApi')]
    public function send(array $payload, int $timeout = self::DEFAULT_TIMEOUT): array
    {
        return $this->sendThroughGateway($payload, $timeout);
    }

    /**
     * @return bool Whether a request for this model choice could go out now: the model is known and its
     *              provider's key is set
     */
    public function isUsable(string $choice): bool
    {
        return $this->askGatewayIsUsable($choice);
    }

    /**
     * @return bool Whether the model of this choice reasons before it answers unless told otherwise
     */
    public function thinksByDefault(string $choice): bool
    {
        return $this->askModelsThinksByDefault($choice);
    }

    /**
     * @return array<array-key, array<array-key, mixed>> The providers by their id, in the order the settings list
     *                                                   them (id, name, wire, keySetting ...)
     */
    public function getProviders(): array
    {
        $providers = [];

        foreach ($this->askModelsForProviders() as $id => $provider) {
            if (\is_array($provider)) {
                $providers[$id] = $provider;
            }
        }

        return $providers;
    }

    /**
     * @param array<array-key, mixed> $payload
     * @return array<array-key, mixed>
     */
    protected function sendThroughGateway(array $payload, int $timeout): array
    {
        return ConfigboxAiGateway::send($payload, $timeout);
    }

    protected function askGatewayIsUsable(string $choice): bool
    {
        return (bool) ConfigboxAiGateway::isUsable($choice);
    }

    protected function askModelsThinksByDefault(string $choice): bool
    {
        return (bool) ConfigboxAiModels::thinksByDefault($choice);
    }

    /**
     * @return array<array-key, mixed>
     */
    protected function askModelsForProviders(): array
    {
        return ConfigboxAiModels::getProviders();
    }
}

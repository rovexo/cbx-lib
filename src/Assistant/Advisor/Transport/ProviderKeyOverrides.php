<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Transport;

use ConfigboxAiGateway;

/**
 * The keys a settings file hands in for the rest of the request (`chatadvisor.json` of a development machine),
 * instead of the stored ones.
 *
 * It asks the class from before the namespaces (ConfigboxAiGateway), which keeps them. Apart from the transport,
 * so that the settings do not need the transport.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Transport\ProviderKeyOverrides`.
 */
class ProviderKeyOverrides
{
    /**
     * Uses this key for the provider for the rest of the request.
     *
     * @param string $providerId As the model list names the provider (anthropic, openai ...)
     * @param string $key        Never logged, never returned
     */
    public function set(string $providerId, string $key): void
    {
        $this->handToGateway($providerId, $key);
    }

    protected function handToGateway(string $providerId, string $key): void
    {
        ConfigboxAiGateway::overrideKey($providerId, $key);
    }
}

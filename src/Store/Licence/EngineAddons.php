<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

/**
 * The encoded engine's own answer about an add-on (decision D1): where the engine has one, it is the trusted
 * answer and the plain reading of the token stands back.
 *
 * It asks the engine's class from before the namespaces (ConfigboxAddonHelper), which ships encoded. Tests put
 * a class in its place that answers what they say.
 */
class EngineAddons
{
    /**
     * @return bool Whether the engine answers for add-ons (an engine from before licensing does not)
     */
    public function decides(): bool
    {
        $class = $this->getEngineClass();

        return \class_exists($class) && \method_exists($class, 'hasProductAddon');
    }

    /**
     * @return bool What the engine says; false where it has no answer
     */
    public function has(string $addon): bool
    {
        $call = [$this->getEngineClass(), 'hasProductAddon'];

        return \is_callable($call) && (bool) $call($addon);
    }

    /**
     * Makes the engine forget the entitlement it read, where it is loaded and keeps one.
     */
    public function forget(): void
    {
        $class = $this->getEngineClass();
        $call = [$class, 'flushEntitlement'];

        if (\class_exists($class, false) && \method_exists($class, 'flushEntitlement') && \is_callable($call)) {
            $call();
        }
    }

    protected function getEngineClass(): string
    {
        return 'ConfigboxAddonHelper';
    }
}

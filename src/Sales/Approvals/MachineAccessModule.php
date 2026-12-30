<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use ConfigboxMachineAccess;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;

/**
 * The access for systems (ERP, purchasing) brings a request of its own. It is a module of its own; where it is
 * not installed the kind does not exist. This is what the approvals ask it.
 *
 * It asks the class from before the namespaces (ConfigboxMachineAccess). A store replaces this class with
 * `CbxCustom\Sales\Approvals\MachineAccessModule`.
 */
class MachineAccessModule
{
    public function __construct(protected SchemaReader $schema)
    {
    }

    /**
     * @return bool Whether the module is there with what the approvals need of it, and its table
     */
    public function isInstalled(): bool
    {
        $class = $this->getClassName();

        return \class_exists($class) && \method_exists($class, 'decide') && \method_exists($class, 'getQueueRows')
            && $this->schema->hasTable('#__cbx_machine_access');
    }

    /**
     * @return string The module's class: an installation without the module does not have it
     */
    protected function getClassName(): string
    {
        return 'ConfigboxMachineAccess';
    }

    /**
     * @return bool Whether the Account requests screen has this kind to show
     */
    public function hasQueue(): bool
    {
        return (bool) ConfigboxMachineAccess::hasQueue();
    }

    /**
     * @return array<array-key, mixed> The requests that wait
     */
    public function getWaiting(): array
    {
        return (array) ConfigboxMachineAccess::getQueueRows();
    }

    /**
     * @return bool Whether the person of the request decides this request
     */
    public function mayDecide(object $access): bool
    {
        return (bool) ConfigboxMachineAccess::mayDecide($access);
    }

    /**
     * @return object|null The request; null when there is none of the id
     */
    public function get(int $accessId): ?object
    {
        $access = ConfigboxMachineAccess::get($accessId);

        return \is_object($access) ? $access : null;
    }

    /**
     * @return array<array-key, mixed> Power => what it lets the system do, in the customer's words
     */
    public function getPowers(): array
    {
        return (array) ConfigboxMachineAccess::getPowers();
    }

    /**
     * @return mixed The access, decided
     */
    public function decide(int $accessId, bool $approve, string $note, int $byUserId): mixed
    {
        return ConfigboxMachineAccess::decide($accessId, $approve, $note, $byUserId);
    }

    /**
     * @return string The status of a request that waits
     */
    public function getPendingStatus(): string
    {
        return ConfigboxMachineAccess::STATUS_PENDING;
    }

    /**
     * @return string The status of a request that was declined
     */
    public function getDeclinedStatus(): string
    {
        return ConfigboxMachineAccess::STATUS_DECLINED;
    }
}

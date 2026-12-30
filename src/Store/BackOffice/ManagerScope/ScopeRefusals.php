<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\ManagerScope;

use Exception;
use KLog;
use KText;

/**
 * How a regional sales manager is turned away from a back-office task: each refusal is written to the
 * authorization log with who was refused what, and ends the task with an exception - 403 for a screen or a
 * task that is not theirs or that the store switched off, 404 for a record that is not theirs (answered like
 * one that does not exist).
 */
class ScopeRefusals
{
    public function __construct(
        protected ManagerIdentity $identity,
        protected ManagerSwitches $switches,
        protected SwitchTexts $texts,
    ) {
    }

    /**
     * A screen or a task that is not open to regional sales managers.
     *
     * @throws Exception 403
     */
    public function refuseScreen(string $controllerName, string $task): never
    {
        KLog::log('Regional sales manager scope: back-office user ' . $this->identity->getUserId() . ' (manager record ' . $this->identity->getManagerId() . ') was refused the task "' . $task . '" of "' . $controllerName . '".', 'authorization');

        throw new Exception(KText::_('COMMERCE2_MANAGER_SCOPE_NOT_PERMITTED', 'You are signed in as a regional sales manager. This part of ConfigBox is not open to you - you work with your own sales partners, their customers, quotes and orders.'), 403);
    }

    /**
     * A task the store does not let its regional sales managers run.
     *
     * @param string $switch One of ManagerSwitches::SWITCHES
     * @throws Exception 403
     */
    public function refuseSwitch(string $controllerName, string $task, string $switch): never
    {
        KLog::log('Regional sales manager scope: back-office user ' . $this->identity->getUserId() . ' (manager record ' . $this->identity->getManagerId() . ') was refused the task "' . $task . '" of "' . $controllerName . '" - the store does not let its regional sales managers do that (' . $this->switches->getSettingKey($switch) . ').', 'authorization');

        throw new Exception($this->texts->getRefusal($switch), 403);
    }

    /**
     * A record of somebody else's partner: answered like one that does not exist.
     *
     * @throws Exception 404
     */
    public function refuseRecord(string $controllerName, string $task, int $id): never
    {
        KLog::log('Regional sales manager scope: back-office user ' . $this->identity->getUserId() . ' (manager record ' . $this->identity->getManagerId() . ') asked for record ' . $id . ' with the task "' . $task . '" of "' . $controllerName . '", which is not one of theirs.', 'authorization');

        throw new Exception(KText::_('COMMERCE2_MANAGER_SCOPE_NOT_FOUND', 'This record was not found among your sales partners.'), 404);
    }

    /**
     * A task of a screen's own that was sent a parameter which looks like a record id and is not declared for
     * the screen.
     *
     * @throws Exception 403
     */
    public function refuseUndeclaredParameter(string $controllerName, string $task, string $parameter): never
    {
        KLog::log('Regional sales manager scope: the task "' . $task . '" of "' . $controllerName . '" was sent the parameter "' . $parameter . '", which looks like a record id and is not declared for that screen in ConfigboxCommerce2ManagerScope::SCREENS.', 'authorization');

        $this->refuseScreen($controllerName, $task);
    }
}

<?php

namespace Rovexo\CbxCore\Api\Controllers\Admin;

use ConfigboxApiTokenHelper;
use ConfigboxBackOfficeAccounts;
use Rovexo\CbxCore\Api\Keys\KeyHolder;
use Rovexo\CbxCore\Api\Keys\KeyRights;
use Rovexo\CbxCore\Api\Keys\StaffKeys;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

/**
 * Everybody's own keys and own Claude apps. Open to whoever may open CBX, so each task checks that a key is theirs.
 */
#[LegacyName('ConfigboxControllerAdminmykeys')]
class MyKeysController extends ApiTokensController
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'adminmykeys';

    /** The tasks there are. The screen is open to all staff, so a task a later version adds is not. */
    public const TASKS = ['', 'display', 'edit', 'store', 'apply', 'cancel', 'add', 'revokePreview', 'revokeKeys'];

    /**
     * @param string $task
     * @return bool
     */
    public function isAuthorized($task = '')
    {
        return in_array(($task !== '') ? $task : (string) $this->executedTask, self::TASKS, true) && parent::isAuthorized($task);
    }

    /** @return KenedoView */
    protected function getDefaultViewList()
    {
        return KenedoView::getView('ConfigboxViewAdminmykeys');
    }

    /** @return KenedoView */
    protected function getDefaultViewForm()
    {
        return KenedoView::getView('ConfigboxViewAdminmykey');
    }

    protected function getKindToMake()
    {
        return Cbx::get(KeyRights::class)->mayHavePersonalKeys((int) ConfigboxBackOfficeAccounts::getCurrentUserId()) ? KeyHolder::PERSONAL : '';
    }

    protected function isOfThisScreen($record)
    {
        $me = (int) ConfigboxBackOfficeAccounts::getCurrentUserId();
        return $me !== 0 && Row::of($record)?->string('key_kind') === KeyHolder::PERSONAL && Row::of($record)->int('owner_account_id') === $me;
    }

    protected function makeKey($name, $everything, array $permissions, $expires)
    {
        $me = (int) ConfigboxBackOfficeAccounts::getCurrentUserId();
        return Cbx::get(StaffKeys::class)->makePersonal($me, $name, $everything, array_values($permissions), $expires, ConfigboxApiTokenHelper::CREATED_VIA_BACKOFFICE, $me);
    }

}

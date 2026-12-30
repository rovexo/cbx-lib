<?php

namespace Rovexo\CbxCore\Api\Controllers\Admin;

use ConfigboxApiResponse;
use ConfigboxApiTokenHelper;
use ConfigboxBackOfficeAccounts;
use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Api\Keys\KeyHolder;
use Rovexo\CbxCore\Api\Keys\ServerKey;
use Rovexo\CbxCore\Api\Keys\StaffKeys;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * The key the commands of this server run with, and further keys for single jobs.
 */
#[LegacyName('ConfigboxControllerAdminserverkeys')]
class ServerKeysController extends ApiTokensController
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'adminserverkeys';

    /** @return string[] */
    protected function getTaskGuards()
    {
        return ['replace' => KenedoController::GUARD_FORM];
    }

    /** @return KenedoView */
    protected function getDefaultViewList()
    {
        return KenedoView::getView('ConfigboxViewAdminserverkeys');
    }

    /** @return KenedoView */
    protected function getDefaultViewForm()
    {
        return KenedoView::getView('ConfigboxViewAdminserverkey');
    }

    protected function getKindToMake()
    {
        return KeyHolder::SERVER;
    }

    protected function isOfThisScreen($record)
    {
        return Row::of($record)?->string('key_group') === 'server';
    }

    protected function makeKey($name, $everything, array $permissions, $expires)
    {
        return Cbx::get(StaffKeys::class)->makeForServer($name, array_values($permissions), $expires, ConfigboxApiTokenHelper::CREATED_VIA_BACKOFFICE, (int) ConfigboxBackOfficeAccounts::getCurrentUserId());
    }

    /** Makes a new server key with every right; the one before stops. Only for somebody who may do everything. */
    public function replace(): void
    {

        $this->isAuthorized() or $this->abortUnauthorized();

        if (Cbx::get(AccessCheck::class)->isUnlimited() == false) {
            ConfigboxApiResponse::forbidden('NEEDS_EVERYTHING', KText::_('KEY_EVERYTHING_NEEDS_EVERYTHING', 'Only somebody who may do everything can give a key every right.'))->send();
            return;
        }

        try {
            $id = Cbx::get(ServerKey::class)->reset();
        } catch (KenedoSystemException $e) {
            $this->sendSystemFailure($e, 'KEY_NOT_REPLACED', KText::_('KEYS_SERVER_NOT_REPLACED', 'The server key could not be replaced. CBX has to be able to write to its private data folder.'));
            return;
        }

        ConfigboxApiResponse::ok(['id' => $id])->addMeta('feedback', KText::_('KEYS_SERVER_REPLACED', 'The server key was replaced.'))->send();
    }

}

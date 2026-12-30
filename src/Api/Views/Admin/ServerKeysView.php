<?php

namespace Rovexo\CbxCore\Api\Views\Admin;

use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Api\Keys\KeyWords;
use Rovexo\CbxCore\Api\Keys\ServerKey;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;

/** The key the commands run with, and further keys for single jobs. */
#[LegacyName('ConfigboxViewAdminserverkeys')]
class ServerKeysView extends ApiTokensView
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'adminserverkeys';

    public $controllerName = 'adminserverkeys';

    /** @var array{id: int, mayDo: string, lastUsed: string, created: string}|null The server key; null while it does not work */
    public $serverKey = null;

    /** @var bool Whether there ever was one: a command makes the first by itself */
    public $wasMade = false;

    /** @var bool */
    public $mayReplace = false;

    /** @var bool */
    public $mayLimit = false;

    protected function getFixedFilters()
    {
        return ['apitokens.key_group' => 'server', 'apitokens.is_server_key' => 'no'];
    }

    public function getIntro()
    {
        return KText::_('KEYS_INTRO_SERVER', 'Commands and scheduled jobs on your server use this key by themselves. Nobody has to enter it.');
    }

    protected function getHiddenColumns()
    {
        return ['made_by', 'owner_type'];
    }

    protected function getAddTitle()
    {
        return KText::_('KEYS_NEW_JOB_KEY', 'New key for a job');
    }

    protected function getHiddenFilters()
    {
        return ['key_kind', 'owner_type', 'owner_company', 'scopes', 'search'];
    }

    protected function prepareTemplateVarsList(): void
    {

        $service = Cbx::get(ServerKey::class);
        $key = $service->find();
        $this->wasMade = $service->wasMade();
        $access = Cbx::get(AccessCheck::class);
        $this->mayReplace = $access->isUnlimited();
        $this->mayLimit = $access->may('connections:manage');

        if ($key !== null) {
            $lastUsed = $key->string('last_used');
            $this->serverKey = [
                'id'       => $key->int('id'),
                'mayDo'    => Cbx::get(KeyWords::class)->describe($key->int('holds_everything') === 1, array_values(array_filter(explode(',', $key->string('scopes')))), false),
                'lastUsed' => ($lastUsed !== '') ? KenedoTimeHelper::getFormatted($lastUsed) : '',
                'created'  => KenedoTimeHelper::getFormatted($key->string('created')),
            ];
        }

        parent::prepareTemplateVarsList();
    }

    protected function getHtmlAboveList()
    {
        return $this->getPartHtml('serverkey', 'adminserverkeys');
    }

    /** @return string */
    public function getLimitUrl()
    {
        return KLink::getRoute('index.php?option=com_configbox&controller=adminserverkeys&task=edit&id='.(int) ($this->serverKey['id'] ?? 0), false);
    }

}

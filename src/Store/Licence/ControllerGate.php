<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\CurrentRequest;

/**
 * The licence gate of the back office: which screens belong to an add-on, and what a task of an unlicensed
 * add-on (or a change of the catalog under an expired licence) gets instead of running.
 *
 * It decides and says what to answer (getRefusal()); the caller sends it. A store that adds a screen to an
 * add-on replaces this class with `CbxCustom\Store\Licence\ControllerGate` and extends CONTROLLERS.
 */
class ControllerGate
{
    /**
     * Back-office screens of an add-on (spec §5, back-office controllers). An unlicensed screen renders the
     * "not in your licence" card (display) or answers 403 ADDON_REQUIRED (any other task).
     *
     * Not in here, deliberately: the store's approval queue for agent orders (salesorders - orders already
     * waiting must stay decidable, §6.2) and the deal stages (base, B5).
     *
     * @var array<string, string>
     */
    public const CONTROLLERS = [
        // Bill of materials
        'adminparts'              => Addons::BOM,
        'adminpartsources'        => Addons::BOM,
        'adminpartsyncruns'       => Addons::BOM,
        'adminbomchanges'         => Addons::BOM,
        'adminbomcheck'           => Addons::BOM,
        'adminbomgroups'          => Addons::BOM,
        'adminbomitemattributes'  => Addons::BOM,
        'adminbomitems'           => Addons::BOM,
        'adminbomkititems'        => Addons::BOM,
        'adminbomkits'            => Addons::BOM,
        'adminbompreview'         => Addons::BOM,
        'adminbomreferences'      => Addons::BOM,
        // Sales partner portal
        'salespartnermap'         => Addons::PORTAL,
        'salespartnerterritories' => Addons::PORTAL,
        'regionalsalesmanagers'   => Addons::PORTAL,
        'salespartnerproducts'    => Addons::PORTAL,
        'productgrouprates'       => Addons::PORTAL,
        // AI agents, procurement and API
        'adminapitokens'          => Addons::AI,
        'adminmykeys'             => Addons::AI,
        'admincustomerkeys'       => Addons::AI,
        'adminkeyapps'            => Addons::AI,
        'adminwebhooks'           => Addons::AI,
        'adminwebhookdeliveries'  => Addons::AI,
        'admincustomerwebhooks'   => Addons::AI,
        'agentactivity'           => Addons::AI,
        'adminassistant'          => Addons::AI,
        'adminassistantapp'       => Addons::AI,
        'adminchatconversations'  => Addons::AI,
        'adminchatinsights'       => Addons::AI,
        'adminchatrecommendations' => Addons::AI,
        'machineaccesses'         => Addons::AI,
        'punchoutadmin'           => Addons::AI,
        'adminlanguages'          => Addons::AI,
        'admintranslationtexts'   => Addons::AI,
        'adminformtranslations'   => Addons::AI,
    ];

    /**
     * Single tasks of a base screen that belong to an add-on: the materials of an order.
     *
     * @var array<string, array<string, string>>
     */
    public const CONTROLLER_TASKS = [
        'adminorders' => [
            'materialsCsv'         => Addons::BOM,
            'materialsPdf'         => Addons::BOM,
            'correctMaterialsLine' => Addons::BOM,
            'pushMaterials'        => Addons::BOM,
            'addMaterialsLine'     => Addons::BOM,
        ],
    ];

    /**
     * The catalog's screens, locked for changes after an expired licence's grace (decision D6).
     *
     * @var list<string>
     */
    public const CATALOG_CONTROLLERS = [
        'adminproducts', 'adminpages', 'adminquestions', 'adminanswers', 'admincalculations', 'admincalcformulas',
        'admincalcmatrices', 'admincalccodes', 'adminexamples', 'adminlists', 'adminproductdetailpanes',
        'adminproductmedia', 'adminruleeditor', 'adminproducttree',
    ];

    /**
     * The tasks that change a record (KenedoController::GENERIC_RECORD_TASKS that write).
     *
     * @var list<string>
     */
    public const CATALOG_WRITE_TASKS = [
        'store', 'apply', 'storeAndNew', 'save', 'delete', 'ajaxDelete', 'remove', 'ajaxRemove', 'copy',
        'publish', 'unpublish', 'ajaxPublish', 'ajaxUnpublish', 'storeOrdering',
    ];

    /**
     * Tasks of a mapped screen that stay open without the add-on: the 90-day data download.
     *
     * @var list<string>
     */
    public const EXEMPT_TASKS = ['exportAddonData'];

    public function __construct(protected Addons $addons, protected LicenceState $state, protected CurrentRequest $request)
    {
    }

    /**
     * @return string The add-on a back-office screen belongs to, or '' (base)
     */
    #[LegacyName('ConfigboxLicense::getControllerAddon')]
    public function getAddonOf(string $controllerName): string
    {
        return static::CONTROLLERS[\strtolower($controllerName)] ?? '';
    }

    /**
     * @return bool Whether the back-office screen may open under this licence
     */
    #[LegacyName('ConfigboxLicense::mayOpenController')]
    public function mayOpen(string $controllerName): bool
    {
        $addon = $this->getAddonOf($controllerName);

        return $addon === '' || $this->addons->has($addon);
    }

    /**
     * What a task gets instead of running: 403 LICENCE_EXPIRED for a change of the catalog while it is locked,
     * the "not in your licence" card for the screen of an unlicensed add-on, 403 ADDON_REQUIRED for anything
     * else of it (a store, a delete, an AJAX call).
     *
     * @return GateRefusal|null Null when the task may run
     */
    #[LegacyName('ConfigboxLicense::answerUnlicensedController')]
    public function getRefusal(string $controllerName, string $task): ?GateRefusal
    {
        $controllerKey = \strtolower($controllerName);

        // Decision D6: after the grace of an expired licence (or while it is suspended) the catalog can no
        // longer be changed - the storefront keeps selling and orders can still be processed
        if (
            $this->state->isCatalogLocked() && \in_array($controllerKey, static::CATALOG_CONTROLLERS, true)
            && \in_array($task, static::CATALOG_WRITE_TASKS, true)
        ) {
            return new GateRefusal(
                GateRefusal::CATALOG_LOCKED,
                '',
                KText::_('LICENCE_CATALOG_LOCKED', 'Your CBX licence has expired, so products can no longer be changed. Renew it to continue.')
            );
        }

        $addon = $this->getAddonOf($controllerName);

        if ($addon === '' && isset(static::CONTROLLER_TASKS[$controllerKey][$task])) {
            $addon = static::CONTROLLER_TASKS[$controllerKey][$task];
        }

        if ($addon === '' || $this->addons->has($addon) || \in_array($task, static::EXEMPT_TASKS, true)) {
            return null;
        }

        return new GateRefusal(($task === 'display' && !$this->wantsJson($task)) ? GateRefusal::CARD : GateRefusal::ADDON_REQUIRED, $addon);
    }

    /**
     * @return bool Whether the request asks for JSON: by its format, or (for anything but the screen itself) by
     *              what it accepts
     */
    protected function wantsJson(string $task): bool
    {
        $request = $this->request->get();

        return $request->getKeyword('format', '') === 'json'
            || ($request->hasServer('HTTP_ACCEPT') && \strpos($request->getServer('HTTP_ACCEPT'), 'application/json') !== false && $task !== 'display');
    }
}

<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access;

use KLog;
use Rovexo\CbxCore\Framework\Events\Observers;

/**
 * Which permission each screen of the back office and each of its tasks needs. The one place: the gate
 * (TaskPermissionGate), the menu, the buttons and the assistant's tools all read it here.
 *
 * A screen belongs to an area (AREAS). Reading it needs `view`, a task that changes something needs `manage`.
 * Which tasks change something is known already: they are the ones a request may only ask for with the form token
 * (KenedoController::getRequestGuard()). What the area alone gets wrong is in TASKS, by task: the names of
 * permissions, any one of which is enough.
 *
 * OPEN stands for whoever may open CBX. The screens that have it check what they show or change themselves.
 *
 * A SCREEN THAT IS NOT HERE IS CLOSED to everybody but full administrators, and the log says why. A store's own
 * controller says what it needs in one of two ways:
 *
 *   - in itself: `protected function getPermissionArea() { return 'catalog'; }`, and for single tasks
 *     `getTaskPermissions()` (KenedoController);
 *   - with the event `onCbxScreenPermissions(array &$areas, array &$tasks)`, which also changes the core's.
 */
class ScreenPermissions
{
    public const EVENT = 'onCbxScreenPermissions';

    /** Whoever may open CBX */
    public const OPEN = 'open';

    /** @var array<string, list<string>> Area, OPEN or a separate right => controllers, as in the address */
    public const AREAS = [
        'catalog' => [
            'adminproducts', 'adminproducttree', 'adminpages', 'adminquestions', 'adminanswers', 'adminruleeditor',
            'admincalculations', 'admincalcformulas', 'admincalcmatrices', 'admincalccodes', 'adminlists',
            'adminproductlistassignments', 'adminproductdetailpanes', 'adminproductmedia', 'adminexamples',
            'adminproducttransfer', 'adminbuilder', 'admintranslationtexts',
        ],
        'materials' => [
            'adminparts', 'adminpartsources', 'adminpartsyncruns', 'adminbomkits', 'adminbomkititems', 'adminbomitems',
            'adminbomitemattributes', 'adminbomgroups', 'adminbomreferences', 'adminbomcheck', 'adminbompreview',
            'adminbomchanges',
        ],
        'quotes' => ['quotes'],
        'orders' => ['salesorders', 'adminorders', 'adminorderslip', 'admindispatch', 'adminbuyertype'],
        'payments' => ['commercepayments', 'adminpayments', 'adminossreport', 'admintaxexemptions'],
        'customers' => [
            'companies', 'companyusers', 'parties', 'partyrelationships', 'addresses', 'admincustomers', 'invitations',
            'regionalsalesmanagers', 'salespartnermap', 'salespartnerterritories', 'salespartnerproducts',
            'productgrouprates', 'adminreviews',
        ],
        'conversations' => ['adminchatconversations', 'adminchatinsights', 'adminchatrecommendations'],
        'settings' => [
            'adminconfig', 'adminshopdata', 'adminlegaltextversion', 'adminuserfields', 'adminnotifications',
            'adminsalutations', 'admincurrencies', 'admintaxclasses', 'admintaxclasseurates', 'admineuvatrates',
            'admincustomergroups', 'admindealstages', 'adminpaymentmethods', 'adminpaymentproviders', 'adminshippers',
            'adminzones', 'adminshippingmethods', 'admincarrieraccounts', 'admincountries', 'adminstates',
            'admincounties', 'admincities', 'adminlanguages', 'admintrackingevents', 'admingooglesetup', 'adminlicense',
            'adminpostinstall', 'adminsetupassistant', 'adminshopassistant', 'commerce2switch',
        ],
        'connections' => [
            'adminapitokens', 'adminserverkeys', 'admincustomerkeys', 'adminkeyapps', 'adminwebhooks', 'adminwebhookdeliveries', 'admincustomerwebhooks', 'machineaccesses',
            'punchoutadmin', 'agentactivity',
        ],
        'system' => ['adminstaffaudit', 'admincharsetfixer', 'adminmvcmaker'],
        'code' => ['adminconnectors'],
        Permissions::CUSTOMERS_PRIVACY => ['adminprivacy'],
        self::OPEN => [
            'admin', 'admindashboard', 'adminhelp', 'adminassistant', 'adminassistantapp', 'adminbackendassistant',
            'adminbuilderassistant', 'adminpicker', 'admineditorimages', 'adminvatidcheck', 'ajaxapi', 'managerhome',
            'adminformtranslations', 'adminmykeys', 'adminpermissions',
        ],
    ];

    /** @var array<string, array<string, list<string>>> controller => task => permissions, any one of which is enough */
    public const TASKS = [
        'quotes' => [
            'releasePrices' => [Permissions::QUOTES_PRICE],
            'declineQuote' => [Permissions::QUOTES_PRICE],
            'setLinePrices' => [Permissions::QUOTES_PRICE],
            'setDelivery' => [Permissions::QUOTES_PRICE],
        ],
        'salesorders' => [
            'markPaid' => ['payments:manage'],
            'issueInvoice' => ['payments:manage'],
            'markRefunded' => ['payments:manage'],
            'removeRefund' => ['payments:manage'],
            'uploadCreditNote' => ['payments:manage'],
            'removeCreditNote' => ['payments:manage'],
            'downloadInvoice' => ['orders:view', 'payments:view'],
            'downloadInvoiceXml' => ['orders:view', 'payments:view'],
            'downloadCreditNote' => ['orders:view', 'payments:view'],
            'decideAgentOrder' => [Permissions::ORDERS_APPROVE],
        ],
        'adminorders' => [
            'release_invoice' => ['payments:manage'],
            'insert_invoice' => ['payments:manage'],
            'materialsCsv' => ['orders:view', 'materials:view'],
            'materialsPdf' => ['orders:view', 'materials:view'],
            'correctMaterialsLine' => ['materials:manage'],
            'addMaterialsLine' => ['materials:manage'],
            'pushMaterials' => ['materials:manage'],
        ],
        'companies' => [
            'decide' => [Permissions::CUSTOMERS_APPROVE],
            'companyForm' => [Permissions::CUSTOMERS_APPROVE],
            'decideAgentRequest' => [Permissions::CUSTOMERS_APPROVE],
            'declineChangeRequest' => [Permissions::CUSTOMERS_APPROVE],
        ],
        'machineaccesses' => ['decide' => [Permissions::CUSTOMERS_APPROVE]],
        // Changes something, though neither its name nor a guard says so
        'admincustomers' => ['unlockSignIn' => ['customers:manage']],
        'adminossreport' => ['fetchRates' => ['payments:manage']],
        'adminsetupassistant' => ['connectPurchasingSystem' => ['connections:manage']],
        // Asks the carriers for prices
        'admindispatch' => ['labels' => ['orders:manage']],
        'admincarrieraccounts' => ['tryCarrier' => ['settings:manage']],
        'adminpartsources' => ['testConnection' => ['materials:manage']],
        // Only reads, though it is asked for like a change
        'adminproducttransfer' => ['startExport' => ['catalog:view'], 'exportNext' => ['catalog:view']],
        'adminproducts' => ['previewConfigurationCode' => ['catalog:view']],
        'adminapitokens' => ['revokePreview' => ['connections:view']],
        'adminserverkeys' => ['revokePreview' => ['connections:view']],
        'admincustomerkeys' => ['revokePreview' => ['connections:view']],
        // The dashboard is everybody's; what sets up the store is not
        'admindashboard' => [
            'removeFileStructureWarning' => ['settings:manage'],
            'ignoreSetupCheck' => ['settings:manage'],
            'checkPrivateFolders' => ['settings:view'],
            'createPlatformGroups' => ['settings:manage'],
            'createMenuItems' => ['settings:manage'],
        ],
        // These four ask again for what they are asked about: a kind of document, or the records of a picker
        'adminvatidcheck' => [
            'display' => ['customers:view', 'orders:view', 'quotes:view', 'payments:view'],
            'recheck' => ['customers:manage', 'orders:manage', 'quotes:manage', 'payments:manage'],
        ],
        'adminpicker' => [
            'accounts' => ['settings:manage', 'customers:manage'],
            'staffaccounts' => ['settings:manage', 'conversations:view'],
            'customers' => ['connections:manage', 'customers:view'],
        ],
        'ajaxapi' => ['getAnswerDropdownData' => ['catalog:view'], 'validateRegex' => ['settings:view']],
        'adminformtranslations' => ['translate' => ['catalog:manage', 'materials:manage', 'settings:manage']],
        'adminassistant' => ['createBuilderLink' => ['catalog:manage'], 'connectProvider' => ['settings:manage']],
        'adminbuilderassistant' => ['openBuilder' => ['catalog:manage']],
        'admineditorimages' => ['upload' => ['catalog:manage', 'settings:manage']],
    ];

    /** @var array{areas: array<string, string>, tasks: array<string, array<string, list<string>>>}|null */
    protected ?array $declared = null;

    /**
     * @param string $controllerName As in the address
     * @return string The area, a separate right, OPEN - or '' for a screen nobody declared
     */
    public function getAreaOf(string $controllerName): string
    {
        return $this->getDeclared()['areas'][\strtolower($controllerName)] ?? '';
    }

    /**
     * What a task needs, any one of which is enough.
     *
     * @param string $controllerName As in the address
     * @param string $task By its declared name
     * @param bool $changesSomething Whether the task changes something
     * @param string $ownArea What the controller itself names as its area, '' for nothing
     * @param array<string, list<string>|string> $ownTasks What the controller itself names for its tasks
     * @return list<string>|null [OPEN] for whoever may open CBX; null when nobody declared it
     */
    public function getForTask(string $controllerName, string $task, bool $changesSomething, string $ownArea = '', array $ownTasks = []): ?array
    {
        $controllerName = \strtolower($controllerName);

        if (isset($ownTasks[$task])) {
            return \is_array($ownTasks[$task]) ? \array_values($ownTasks[$task]) : [$ownTasks[$task]];
        }

        $tasks = $this->getDeclared()['tasks'][$controllerName] ?? [];

        if (isset($tasks[$task])) {
            return $tasks[$task];
        }

        $area = ($ownArea !== '') ? $ownArea : $this->getAreaOf($controllerName);

        if ($area === '') {
            return null;
        }

        return $this->getForArea($area, $changesSomething);
    }

    /**
     * What opening a screen needs.
     *
     * @return list<string>|null null when nobody declared the screen
     */
    public function getForScreen(string $controllerName, string $ownArea = ''): ?array
    {
        return $this->getForTask($controllerName, 'display', false, $ownArea);
    }

    public function forget(): void
    {
        $this->declared = null;
    }

    /**
     * @return list<string>
     */
    protected function getForArea(string $area, bool $changesSomething): array
    {
        if ($area === self::OPEN || \str_contains($area, Permissions::SEPARATOR)) {
            return [$area];
        }

        // PHP code has no level for reading
        if ($area === 'code' || $changesSomething) {
            return [$area . Permissions::SEPARATOR . Permissions::LEVEL_MANAGE];
        }

        return [$area . Permissions::SEPARATOR . Permissions::LEVEL_VIEW];
    }

    /**
     * @return array{areas: array<string, string>, tasks: array<string, array<string, list<string>>>}
     */
    protected function getDeclared(): array
    {
        if ($this->declared !== null) {
            return $this->declared;
        }

        $areas = [];

        foreach (static::AREAS as $area => $controllers) {
            foreach ($controllers as $controller) {
                $areas[$controller] = $area;
            }
        }

        $tasks = static::TASKS;
        Observers::triggerEvent(self::EVENT, [&$areas, &$tasks]);

        return $this->declared = ['areas' => $this->readAreas($areas), 'tasks' => $this->readTasks($tasks)];
    }

    /**
     * What came back from the event, in its shape again: what cannot be read is left out, so its screen is closed.
     *
     * @return array<string, string>
     */
    protected function readAreas(mixed $areas): array
    {
        $read = [];

        foreach (\is_array($areas) ? $areas : [] as $controller => $area) {
            if (\is_string($area) && $area !== '') {
                $read[\strtolower((string) $controller)] = $area;
            } else {
                KLog::log('Permissions: the area of the screen "' . $controller . '" from ' . self::EVENT . ' is no text, so the screen is closed.', 'warning');
            }
        }

        return $read;
    }

    /**
     * @return array<string, array<string, list<string>>>
     */
    protected function readTasks(mixed $tasks): array
    {
        $read = [];

        foreach (\is_array($tasks) ? $tasks : [] as $controller => $byTask) {
            foreach (\is_array($byTask) ? $byTask : [] as $task => $permissions) {
                // Nothing readable leaves an empty list, which nobody but a full administrator passes
                $read[\strtolower((string) $controller)][(string) $task] = \array_values(\array_filter((array) $permissions, 'is_string'));
            }
        }

        return $read;
    }
}

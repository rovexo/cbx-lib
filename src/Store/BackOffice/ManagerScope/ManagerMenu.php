<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\ManagerScope;

use KLink;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationPermissions;
use Rovexo\CbxCore\Customer\Partners\PartnerProgram;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Compat\StoreCall;
use Rovexo\CbxCore\Sales\Commerce\CommerceMode;

/**
 * The back-office menu of a regional sales manager: a menu of what they can use, nothing else - their home,
 * the Commerce screens narrowed to their partners, the help.
 *
 * Site customizations (onConfigboxGetAdminMenu) do not add to it - a screen of a site's own is not in
 * ScopeScreens and would refuse them. A store that opens a screen to its managers (its own ScopeScreens)
 * replaces this class as well and adds the entry.
 */
class ManagerMenu
{
    public function __construct(
        protected CommerceMode $commerce,
        protected PartnerProgram $partners,
        protected RecommendationPermissions $recommendations,
    ) {
    }

    /**
     * @return array<string, array<string, mixed>> The menu's sections, in the shape Menu\CoreMenu answers with
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::getMenuDefinition')]
    public function getDefinition(): array
    {
        $sections = [];

        $sections['home'] = ['items' => [
            'managerhome' => ['title' => ['COMMERCE2_MANAGER_HOME_TITLE', 'My sales partners'], 'controller' => 'managerhome'],
        ]];

        if ($this->commerce->isEnabled()) {
            $commerce = [
                'quotes'      => ['title' => 'COMMERCE2_MENU_QUOTES', 'controller' => 'quotes'],
                'salesorders' => ['title' => 'COMMERCE2_MENU_ORDERS', 'controller' => 'salesorders'],
                'companies'   => ['title' => ['COMMERCE2_MENU_COMPANIES', 'Companies'], 'controller' => 'companies'],
                'invitations' => ['title' => ['INVITATION_TITLE', 'Invitations'], 'controller' => 'invitations'],
            ];

            if ($this->partners->isEnabled()) {
                $commerce['accountrequests'] = [
                    'title' => ['COMMERCE2_TITLE_ACCOUNT_REQUESTS', 'Account requests'],
                    'url'   => KLink::getRoute($this->askCompaniesView('getRequestsLink'), false),
                    'ajax'  => true,
                    'badge' => $this->askCompaniesView('countPendingRequests'),
                ];
                $commerce['salespartnermap'] = ['title' => ['COMMERCE2_TITLE_SALES_PARTNER_MAP', 'Sales territories'], 'controller' => 'salespartnermap'];
            }

            $commerce['parties'] = ['title' => 'COMMERCE2_MENU_PARTIES', 'controller' => 'parties'];

            $sections['commerce2'] = ['listClass' => 'cb-menu-list-commerce2', 'items' => [
                'commerce2' => ['title' => 'COMMERCE2_MENU_GROUP', 'children' => $commerce],
            ]];
        }

        // Named for the recommendations (supervisor, a group's people, an assignee): their list.
        if ($this->recommendations->maySeeList()) {
            $sections['assistant'] = ['items' => [
                'adminchatrecommendations' => ['title' => 'Recommendations', 'controller' => 'adminchatrecommendations'],
            ]];
        }

        $sections['system'] = ['items' => [
            'adminhelp' => ['title' => 'Help', 'controller' => 'adminhelp'],
        ]];

        return $sections;
    }

    /**
     * Asks the view of the companies' list, a class from before the namespaces that a store may have replaced:
     * where the account requests are (getRequestsLink) and how many wait (countPendingRequests).
     *
     * @return mixed What the view answers; null without the view
     */
    protected function askCompaniesView(string $method): mixed
    {
        $ask = ['ConfigboxViewCompanies', $method];

        return \is_callable($ask) ? StoreCall::call($ask) : null;
    }
}

<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Access;

use KText;
use Rovexo\CbxCore\Customer\Companies\CompanyTypes;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * The cascade that decides whether an account may use AI agents: the store's setting for the kind of account,
 * then the customer group, the company or sales partner, and the person's own account - the most specific
 * level that says something decides. After it, the person's own company can only say no on top of a yes.
 *
 * A level can lift what the levels above it say: a company set to Always allowed lets its people use agents
 * where the store says Not allowed for company accounts.
 *
 * The answer of an account is kept for the request (resolve()).
 */
class AccessCascade
{
    public const LEVEL_STORE = 'store';
    public const LEVEL_GROUP = 'group';
    public const LEVEL_COMPANY = 'company';
    public const LEVEL_PARTNER = 'partner';
    public const LEVEL_PERSON = 'person';

    /** @var array<int, array{kind: string, steps: list<array{level: string, label: string, value: string, valueText: string, decides: bool}>, mode: string, level: string, memberDenied: bool, allowed: bool}> By customer */
    protected array $resolved = [];

    public function __construct(
        protected AccessModes $modes,
        protected CustomerKinds $kinds,
        protected StoreAgentSettings $settings,
        protected AccountContexts $contexts,
        protected GroupOverrides $groups,
        protected AccountUses $uses,
        protected CompanyDenials $denials
    ) {
    }

    /**
     * The cascade of an account, as it stands.
     *
     * @return array{kind: string, steps: list<array{level: string, label: string, value: string, valueText: string, decides: bool}>, mode: string, level: string, memberDenied: bool, allowed: bool}
     */
    #[LegacyName('ConfigboxAgentAccess::resolve')]
    public function resolve(int $customerId): array
    {
        if (!isset($this->resolved[$customerId])) {
            $context = $this->contexts->get($customerId);
            $this->resolved[$customerId] = $this->resolveChain($context['kind'], $context['groupId'], $context['company'], ($customerId > 0) ? $this->uses->get($customerId) : null, $customerId);
        }

        return $this->resolved[$customerId];
    }

    /**
     * The cascade of an account as it would be if the person's own level said something else: for the form
     * that changes it. Not kept.
     *
     * @param string $personUse What the person's level would say
     * @return array{kind: string, steps: list<array{level: string, label: string, value: string, valueText: string, decides: bool}>, mode: string, level: string, memberDenied: bool, allowed: bool}
     */
    #[LegacyName('ConfigboxAgentAccess::resolveChainForUser')]
    public function resolveForUse(int $customerId, string $personUse): array
    {
        $context = $this->contexts->get($customerId);

        return $this->resolveChain($context['kind'], $context['groupId'], $context['company'], $personUse, $customerId);
    }

    /**
     * The cascade for levels that are given: for the settings of a group or a company, which show what their
     * choice leads to.
     *
     * @param string $kind A kind of CustomerKinds; anything else is read as a personal account
     * @param int $groupId The customer group; 0 leaves the level out
     * @param object|null $company The company's or sales partner's record (company_type, company_name,
     *                             agent_access); null leaves the level out
     * @param string|null $personUse What the person's own level says; null leaves the level out
     * @param int $customerId The account, to ask its company about it; 0 for nobody
     * @return array{kind: string, steps: list<array{level: string, label: string, value: string, valueText: string, decides: bool}>, mode: string, level: string, memberDenied: bool, allowed: bool}
     *               steps: the levels from the store down, each with what it says and whether it decides;
     *               mode and level: what the deciding level says and which one it is; memberDenied: the
     *               person's company said no on top; allowed: the answer, with the store's switch
     */
    #[LegacyName('ConfigboxAgentAccess::resolveChain')]
    public function resolveChain(string $kind, int $groupId, ?object $company, ?string $personUse = null, int $customerId = 0): array
    {
        $kinds = $this->kinds->getLabels();
        $kind = isset($kinds[$kind]) ? $kind : CustomerKinds::PERSONAL;

        $store = [
            'level' => self::LEVEL_STORE,
            'label' => \sprintf(KText::_('AGENT_LEVEL_STORE', 'Store setting for %s'), \mb_strtolower($kinds[$kind])),
            'value' => $this->settings->getModeFor($kind),
        ];
        $levels = [$store];

        if ($groupId !== 0) {
            $levels[] = [
                'level' => self::LEVEL_GROUP,
                'label' => \sprintf(KText::_('AGENT_LEVEL_GROUP', 'Customer group "%s"'), $this->groups->getTitle($groupId)),
                'value' => $this->groups->get($groupId),
            ];
        }

        if ($company !== null) {
            $values = new Row(\get_object_vars($company));
            $isPartner = ($values->raw('company_type') === CompanyTypes::SALES_PARTNER);
            $levels[] = [
                'level' => $isPartner ? self::LEVEL_PARTNER : self::LEVEL_COMPANY,
                'label' => \sprintf($isPartner ? KText::_('AGENT_LEVEL_PARTNER', 'Sales partner "%s"') : KText::_('AGENT_LEVEL_COMPANY', 'Company "%s"'), $values->string('company_name')),
                'value' => $this->modes->normalise($values->string('agent_access')),
            ];
        }

        if ($personUse !== null) {
            $levels[] = [
                'level' => self::LEVEL_PERSON,
                'label' => KText::_('AGENT_LEVEL_PERSON', 'The person\'s own account'),
                'value' => $this->modes->normalise($personUse),
            ];
        }

        // The most specific level that says something; the store always does
        $deciding = 0;
        $decides = $store;

        foreach ($levels as $index => $level) {
            if ($level['value'] !== AccessModes::INHERIT) {
                $deciding = $index;
                $decides = $level;
            }
        }

        $choices = $this->modes->getOverrideChoices();
        $steps = [];

        foreach ($levels as $index => $level) {
            $steps[] = $level + ['valueText' => $choices[$level['value']] ?? '', 'decides' => ($index === $deciding)];
        }

        $mode = $decides['value'];
        $memberDenied = ($customerId > 0 && $mode === AccessModes::EVERYONE) ? $this->denials->isDenied($customerId) : false;

        return [
            'kind' => $kind,
            'steps' => $steps,
            'mode' => $mode,
            'level' => $decides['level'],
            'memberDenied' => $memberDenied,
            'allowed' => ($this->settings->isSwitchedOn() && $mode === AccessModes::EVERYONE && !$memberDenied),
        ];
    }

    /**
     * Forgets the answer of one account: its next question runs the cascade again. What the levels read is
     * kept by them.
     */
    public function forgetOf(int $customerId): void
    {
        unset($this->resolved[$customerId]);
    }

    public function forget(): void
    {
        $this->resolved = [];
    }
}

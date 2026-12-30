<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Compliance\AgentGate;

use Exception;
use KenedoObserver;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Store\Compliance\LooseValues;

/**
 * What an AI may do with the legal and tax switches (Settings › Legal and tax).
 *
 * THE RULE (package S, 2026-12-21). An assistant - the back-office panel or any MCP client with a store key - may
 * switch a legal or tax feature on or off only after the administrator's explicit yes in the conversation, and
 * never turns off a feature the country rules mark as required by law for this store: for those it links to the
 * switch, so the warning dialog and its "I have checked with my adviser" tick stay with a person.
 *
 * WHY THIS IS CODE AND NOT ONLY A LINE IN THE BRIEFING. The briefing says the same (ConfigboxAdminAssistant, "LAW
 * AND TAX"), but a prompt is advice a model may skip, and an MCP client from outside never reads our briefing at
 * all. So the entity tool refuses here: cbx_update_entity on "settings" calls checkSettingsChange() before
 * anything is stored. The admin screen does not come through here - it has its own dialog.
 *
 * "EXPLICIT YES" is the tool argument confirm_compliance_change: true, the same pattern as acknowledge_warnings on
 * imports - the caller asserting that a human agreed. Without it a change of a switch is refused with a message
 * that tells the model to ask first.
 *
 * CUSTOMIZATION. The event onConfigboxBeforeAgentComplianceChange lets a store decide differently - mark a feature
 * required that our rules do not (or not), or refuse a change outright:
 *
 *     public function onConfigboxBeforeAgentComplianceChange(array &$decision) {
 *         // $decision: feature, setting, value, turnsOff (bool), required (bool), requiredDependent (feature key
 *         //            or ''), confirmed (bool), country, refusal (string|null - set it to refuse in your own words)
 *     }
 *
 * Documented in docs/customization/com_configbox_legal_and_tax_assistant.md.
 *
 * A store replaces this class with `CbxCustom\Store\Compliance\AgentGate\AgentSwitchGate`.
 */
class AgentSwitchGate
{
    /** The event a store's observer can use to step in. */
    public const EVENT = 'onConfigboxBeforeAgentComplianceChange';

    /** The tool argument that says a human agreed. */
    public const CONFIRM_ARGUMENT = 'confirm_compliance_change';

    public function __construct(protected AgentSwitchSettings $settings, protected AgentSwitchState $state)
    {
    }

    /**
     * Checks every field of an AI's settings change; refuses the whole change at the first field it may not make.
     *
     * @param array<array-key, mixed> $fields field => new value, as the entity tool got them
     * @param bool $confirmed confirm_compliance_change
     * @throws Exception The refusal, written for the model to pass on
     */
    #[LegacyName('ConfigboxComplianceGate::checkSettingsChange')]
    public function checkSettingsChange(array $fields, bool $confirmed): void
    {
        foreach ($fields as $setting => $value) {
            if ($this->settings->getFeatureOfSetting((string) $setting) !== '') {
                $this->assertAgentMayChange((string) $setting, $value, $confirmed);
            }
        }
    }

    /**
     * May an AI set this setting to this value? Silent when yes, or when nothing is switched (same value, a mode
     * changed between two "on" values, no switch at all).
     *
     * @param bool $confirmed A human said yes to exactly this in the conversation
     * @throws Exception
     */
    #[LegacyName('ConfigboxComplianceGate::assertAgentMayChange')]
    public function assertAgentMayChange(string $setting, mixed $value, bool $confirmed): void
    {
        $map = $this->settings->getAll();

        if (!isset($map[$setting])) {
            return;
        }

        $feature = $map[$setting]['feature'];
        $newOff = $this->settings->isOffValue($value, $map[$setting]['off']);
        $nowOff = $this->settings->isOffValue($this->state->getCurrentValue($setting), $map[$setting]['off']);

        if ($newOff === $nowOff) {
            return;
        }

        $country = $this->state->getStoreCountry();

        $decision = $this->askObservers([
            'feature' => $feature,
            'setting' => $setting,
            'value' => $value,
            'turnsOff' => $newOff,
            'required' => $newOff ? $this->state->isRequired($feature, $country) : false,
            // A dependent that is on, required, and would go off with this one (e-invoices with invoices)
            'requiredDependent' => $newOff ? $this->state->getRequiredDependent($feature, $country) : '',
            'confirmed' => $confirmed,
            'country' => $country,
            'refusal' => null,
        ]);

        if (!empty($decision['refusal'])) {
            throw new Exception(LooseValues::text($decision['refusal']));
        }

        $turnsOff = !empty($decision['turnsOff']);
        $required = !empty($decision['required']);
        $dependent = $decision['requiredDependent'] ?? null;

        $labels = $this->settings->getFeatureLabels();
        $label = $labels[$feature] ?? $feature;
        $link = 'cbx_backoffice_link with screen "settings" and focus "' . $setting . '"';

        if ($turnsOff && !$required && $dependent !== '') {
            $dependent = LooseValues::text($dependent);
            $childLabel = $labels[$dependent] ?? $dependent;

            throw new Exception('Refused: turning off "' . $label . '" would turn off "' . $childLabel . '" with it, which is marked as required by law for a store in ' . ($country !== '' ? $country : 'this country') . ' (CBX\'s country rules, Settings › Legal and tax). An AI may not do that - not even with the administrator\'s yes. Explain it and give them the link to the switch (' . $link . '). End your answer with the disclaimer line.');
        }

        if ($turnsOff && $required) {
            throw new Exception('Refused: "' . $label . '" is marked as required by law for a store in ' . ($country !== '' ? $country : 'this country') . ' (CBX\'s country rules, Settings › Legal and tax), so an AI may not turn it off - not even with the administrator\'s yes. Do not look for another way. Tell the administrator why it is required (cbx_search_docs "Which legal and tax features your store needs"), and give them the link to the switch (' . $link . '): turning it off there asks them to confirm that they checked with their adviser, and records who did. End your answer with the disclaimer line.');
        }

        if (empty($decision['confirmed'])) {
            throw new Exception('Not changed: "' . $label . '" is a legal and tax switch, and an AI may ' . ($turnsOff ? 'turn it off' : 'turn it on') . ' only after the administrator\'s explicit yes. Tell them in one or two sentences what it does and what changes (' . ($turnsOff ? 'what goes off - nothing is deleted' : 'what comes on') . '), recommend one choice with the guide page, and ask. Only when they say yes in so many words, call again with ' . self::CONFIRM_ARGUMENT . ': true.');
        }
    }

    /**
     * The store's word on a change: its observers get the decision by reference.
     *
     * @param array<string, mixed> $decision
     * @return array<array-key, mixed> The decision as the observers left it
     */
    protected function askObservers(array $decision): array
    {
        KenedoObserver::triggerEvent(self::EVENT, [&$decision]);

        return LooseValues::map($decision);
    }
}

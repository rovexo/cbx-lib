<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Store\Compliance\AgentGate\AgentSwitchGate;
use Rovexo\CbxCore\Store\Compliance\AgentGate\AgentSwitchList;
use Rovexo\CbxCore\Store\Compliance\AgentGate\AgentSwitchSettings;

/**
 * ConfigboxComplianceGate - the name from before the namespaces: what an AI may do with the legal and tax switches
 * (Settings › Legal and tax). Every method forwards to a service; new code asks for that.
 *
 * Rovexo\CbxCore\Store\Compliance\AgentGate:
 *   AgentSwitchGate      checks an AI's settings change and refuses what it may not do, with its event
 *   AgentSwitchList      the switches as an AI sees them
 *   AgentSwitchSettings  which settings switch which feature, the values meaning "off", the labels
 *   AgentSwitchState     the store's country, what a setting holds, whether a feature is on and required
 *
 * THE RULE (Martin, package S, 2026-12-21). An assistant - the back-office panel or any MCP client with a store key -
 * may switch a legal or tax feature on or off only after the administrator's explicit yes in the conversation, and
 * never turns off a feature the country rules mark as required by law for this store: for those it links to the
 * switch, so the warning dialog and its "I have checked with my adviser" tick stay with a person.
 *
 * WHY THIS IS CODE AND NOT ONLY A LINE IN THE BRIEFING. The briefing says the same (ConfigboxAdminAssistant,
 * "LAW AND TAX"), but a prompt is advice a model may skip, and an MCP client from outside never reads our briefing at
 * all. So the entity tool refuses here: cbx_update_entity on "settings" calls checkSettingsChange() before anything is
 * stored. The admin screen does not come through here - it has its own dialog.
 *
 * "EXPLICIT YES" is the tool argument confirm_compliance_change: true, the same pattern as acknowledge_warnings on
 * imports - the caller asserting that a human agreed. Without it a change of a switch is refused with a message that
 * tells the model to ask first.
 *
 * THE COUNTRY RULES are those of ConfigboxComplianceRules (Rovexo\CbxCore\Store\Compliance): whether a feature is
 * required by law, whether it is on, and the setting that switches it.
 *
 * CUSTOMIZATION. The event onConfigboxBeforeAgentComplianceChange lets a store decide differently - mark a feature
 * required that our rules do not (or not), or refuse a change outright:
 *
 *     public function onConfigboxBeforeAgentComplianceChange(array &$decision) {
 *         // $decision: feature, setting, value, turnsOff (bool), required (bool), requiredDependent (feature key
 *         //            or ''), confirmed (bool), country, refusal (string|null - set it to refuse in your own words)
 *     }
 *
 * A class `CbxCustom\Store\Compliance\AgentGate\<Service>` in <customization>/src/ that extends a service stands in
 * for it.
 *
 * Documented in docs/customization/com_configbox_legal_and_tax_assistant.md.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxComplianceGate {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	/** The event a store's observer can use to step in. */
	const EVENT = AgentSwitchGate::EVENT;

	/** The tool argument that says a human agreed. */
	const CONFIRM_ARGUMENT = AgentSwitchGate::CONFIRM_ARGUMENT;

	/**
	 * The features, with the switch's label on Settings › Legal and tax - what the refusal names.
	 *
	 * @return array<string, string>
	 * @see AgentSwitchSettings::getFeatureLabels()
	 */
	public static function getFeatureLabels() {
		return Cbx::get(AgentSwitchSettings::class)->getFeatureLabels();
	}

	/**
	 * Features that cannot be on while their parent is off - turning the parent off takes them along.
	 *
	 * @return array<string, string> child => parent
	 * @see AgentSwitchSettings::getDependents()
	 */
	public static function getDependents() {
		return Cbx::get(AgentSwitchSettings::class)->getDependents();
	}

	/**
	 * The feature a setting switches, or '' when it is no switch.
	 *
	 * @param string $setting
	 * @return string
	 * @see AgentSwitchSettings::getFeatureOfSetting()
	 */
	public static function getFeatureOfSetting($setting) {
		// A list or an object was never a setting's name: a TypeError, as before
		if (is_array($setting) || is_object($setting)) {
			throw new TypeError('The name of a setting is a text');
		}
		return Cbx::get(AgentSwitchSettings::class)->getFeatureOfSetting((string) $setting);
	}

	/**
	 * Checks every field of an AI's settings change; refuses the whole change at the first field it may not make.
	 *
	 * @param array $fields    field => new value, as the entity tool got them
	 * @param bool  $confirmed confirm_compliance_change
	 * @throws Exception The refusal, written for the model to pass on
	 * @see AgentSwitchGate::checkSettingsChange()
	 */
	public static function checkSettingsChange(array $fields, $confirmed) {
		Cbx::get(AgentSwitchGate::class)->checkSettingsChange($fields, (bool) $confirmed);
	}

	/**
	 * May an AI set this setting to this value? Silent when yes, or when nothing is switched (same value, a mode
	 * changed between two "on" values, no switch at all).
	 *
	 * @param string $setting
	 * @param mixed  $value
	 * @param bool   $confirmed A human said yes to exactly this in the conversation
	 * @throws Exception
	 * @see AgentSwitchGate::assertAgentMayChange()
	 */
	public static function assertAgentMayChange($setting, $value, $confirmed) {
		// A list or an object was never a setting's name: a TypeError, as before
		if (is_array($setting) || is_object($setting)) {
			throw new TypeError('The name of a setting is a text');
		}
		Cbx::get(AgentSwitchGate::class)->assertAgentMayChange((string) $setting, $value, (bool) $confirmed);
	}

	/**
	 * The switches as an AI sees them: for each feature its label, the setting that switches it, whether it is on, and
	 * whether the country rules mark it required by law for this store - so an assistant knows before it asks which
	 * ones it may offer to turn off.
	 *
	 * @return array{country: string, rulesLastChecked: string, features: array[]}
	 * @see AgentSwitchList::getForAgent()
	 */
	public static function getSwitchesForAgent() {
		return Cbx::get(AgentSwitchList::class)->getForAgent();
	}

}

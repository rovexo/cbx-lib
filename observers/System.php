<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Runtime;

class ObserverSystem {

	function onConfigboxInitialized() {

		// Apply software updates - just for M2 we do these only in module's Setup script.
		//
		// CB_SUPPRESS_AUTO_UPDATES lets a caller that wants to OWN the timing opt out. Defined before
		// booting Kenedo (it must be a constant, not a flag on ConfigboxUpdateHelper - that class does
		// not exist until the boot registers its autoload entry). The migration CLI commands set it:
		// without it, simply booting to run `configbox:migrate --status` would apply the very migrations
		// the operator asked to merely inspect, and a failure would surface as a raw stack trace from
		// the bootstrap instead of the command's diagnostics.
		//
		// The one place that decides is Runtime::appliesUpdatesAtBoot(): yes, unless the constant is defined or the
		// host said no in code (Runtime::applyUpdatesAtBoot(false)), because it applies them as a step of its own.
		if (Cbx::get(Runtime::class)->appliesUpdatesAtBoot()) {
			ConfigboxUpdateHelper::applyUpdates();
		}

		// Load the override files
		ConfigboxOverridesHelper::loadOverrideFiles();

		// Run the data cleanup processes
		if (!Cbx::get(Runtime::class)->isConsole()) {
			KenedoModel::getModel('ConfigboxModelCleanup')->cleanUp();
			// The day's licence check, when due - after this request's response is sent, never before.
			ConfigboxLicense::scheduleDailyCheck();
		}

	}

}
<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Decide which protected-helper vocabulary this install uses: 'protected_files' (element/option/xref)
 * or 'protected_files_cb4' (question/answer). The engine set must agree with THIS checkout's cache.php,
 * so we detect the vocab from cache.php itself — connection-free (no DB), and memoized so it costs one
 * small file read per request at most.
 *
 * Ground truth: cache.php builds the assignment map. The post-rename (CB4) cache.php emits the
 * 'product_to_question' key; the pre-rename one does not. That single token is an unambiguous marker.
 *
 * @param string $appDir absolute path to the com_configbox component dir
 * @return string 'protected_files' or 'protected_files_cb4'
 */
function cbSelectProtectedHelperVariant($appDir) {
	static $variant = null;
	if ($variant !== null) {
		return $variant;
	}
	$variant = 'protected_files'; // safe default: the legacy element vocab
	$cacheFile = $appDir.'/helpers/cache.php';
	if (is_file($cacheFile)) {
		// Read only enough to find the marker; cache.php is well under this size, but cap the read
		// so this stays cheap and never loads a huge file into memory.
		$contents = @file_get_contents($cacheFile, false, null, 0, 262144);
		if ($contents !== false && strpos($contents, 'product_to_question') !== false) {
			$variant = 'protected_files_cb4';
		}
	}

	// Third set: the CB4 engine rewritten to build VALUE OBJECTS (ConfigboxInconsistency and
	// friends) instead of undeclared arrays. It is a separate directory rather than an edit to
	// protected_files_cb4 on purpose: a component from before the value objects reads arrays off
	// the engine, and its bundles must keep being encodable from the array set. This component's
	// bundles are encoded from THIS set - build/encode-engine.sh derives the set the same way this
	// function does, from the classes present, so what ships is what the consumers read
	// (models/cartposition.php takes `$autoSelect->selection`; an array engine would hand it NULL
	// on every auto-selection, and only an install without the plaintext sources would notice).
	//
	// The marker is the CLASSES THE ENGINE NEEDS, not a version string: this engine calls
	// `new ConfigboxInconsistency(...)`, so a checkout without that class must not load it — it
	// would fatal on the first rule evaluation. Testing for the dependency is therefore the
	// honest test, and it is connection-free and cheap (one is_file per request, memoized).
	if ($variant === 'protected_files_cb4' && is_file($appDir.'/classes/ConfigboxInconsistency.php')) {
		$variant = 'protected_files_cb4_objects';
	}

	return $variant;
}

/**
 * The engine sources version this component is built against - the first line of
 * helpers/ENGINE_VERSION - or '' for a checkout from before versioned sources.
 *
 * WHY A VERSION. Every checkout on a machine runs the engine from one shared protected-files
 * checkout. A component change that alters what the engine calls (a ConfigboxPrices signature) needs
 * the engine changed with it, and from then on the shared files fit exactly one component. So each
 * set keeps its flat directory as the frozen base and new work lives in <set>/<version>/; this file
 * says which of those directories THIS component runs. A checkout without the file keeps loading the
 * base; a checkout with it gets the matching engine the moment it is pulled - and a loud refusal
 * (below) rather than the base when the sources have not been pulled along.
 *
 * The value has to be a plain path segment: digits and dots. Anything else is refused at boot rather
 * than steering a require() somewhere unexpected.
 *
 * @param string $appDir absolute path to the com_configbox component dir
 * @return string e.g. '3.8.28', or '' when unpinned
 */
function cbGetEngineSourcesVersion($appDir) {
	static $versions = array();
	if (!array_key_exists($appDir, $versions)) {
		$versions[$appDir] = '';
		$file = $appDir.'/helpers/ENGINE_VERSION';
		if (is_file($file)) {
			$version = trim((string) @file_get_contents($file, false, null, 0, 64));
			if (!preg_match('/^\d+(\.\d+)*$/', $version)) {
				throw new RuntimeException('ConfigBox: helpers/ENGINE_VERSION must hold a version such as 3.8.28, got "'.$version.'".');
			}
			$versions[$appDir] = $version;
		}
	}
	return $versions[$appDir];
}

/**
 * The base dirs under which a set of plaintext engine sources may be mounted, in priority order -
 * each holds the set dirs (protected_files, protected_files_cb4, protected_files_cb4_objects):
 *   1. this worktree slot's OWN sources, when $appDir is served from a slot
 *   2. the CB_PROTECTED_FILES_DIR environment variable (the checkout, i.e. the *parent* of the sets)
 *   3. the conventional shared mount, where each set sits at /var/<set>
 * Never a hardcoded developer path - that only ever works on one machine and never in a container.
 *
 * @param string $appDir absolute path to the com_configbox component dir
 * @return string[]
 */
function cbGetProtectedHelperBases($appDir) {
	$bases = array();

	// Several checkouts share ONE web container - every worktree site is served by the same
	// php-fpm - so an environment variable cannot say different things to different sites, and
	// CB_PROTECTED_FILES_DIR alone therefore cannot give a slot its own engine sources. What DOES
	// differ per site is the path the request is served from, and it already carries the slot
	// name. So derive it: no config file to write, nothing to keep in sync, and a slot with no
	// sources of its own simply falls through to the shared mount below.
	if (preg_match('#/\.claude/worktrees/(wt\d+)(/|$)#', $appDir, $slotMatch)) {
		$bases[] = '/var/protected-files-worktrees/'.$slotMatch[1];
	}

	// Then the environment variable, which still works for a single-checkout dev machine and CLI.
	$plaintextBase = getenv('CB_PROTECTED_FILES_DIR');
	if (!empty($plaintextBase)) {
		$bases[] = rtrim($plaintextBase, '/');
	}

	// Finally the shared mount every checkout sees.
	$bases[] = '/var';

	return $bases;
}

/**
 * The candidate dirs that could hold this install's plaintext engine helpers, in priority order:
 * <base>/<set>/<version> for a pinned checkout, <base>/<set> for one from before versioned sources.
 *
 * @param string $appDir absolute path to the com_configbox component dir
 * @return string[]
 * @see cbGetProtectedHelperBases()
 * @see cbGetEngineSourcesVersion()
 */
function cbGetProtectedHelperCandidates($appDir) {
	$variantDir = cbSelectProtectedHelperVariant($appDir);
	$version = cbGetEngineSourcesVersion($appDir);
	$candidates = array();

	foreach (cbGetProtectedHelperBases($appDir) as $base) {
		$candidates[] = $base.'/'.$variantDir.(($version !== '') ? '/'.$version : '');
	}

	return $candidates;
}

/**
 * Where this install's plaintext engine helpers actually are, or NULL if it is running the
 * ionCube-encoded bundle instead.
 *
 * THIS IS THE ONE PLACE THAT ANSWERS "are we running plaintext sources?". It exists because that
 * question had three answers. init.php resolved it properly - slot, then env var, then shared
 * mount - while two other places tested a literal path instead:
 *
 *   Block/Adminhtml/Configbox.php (the Magento module)  is_dir('/var/protected_files')
 *   models/dashboard.php  oldIonCubeVersionDetected()   strpos(__DIR__, <a developer's home dir>)
 *
 * They agreed with init.php only by accident. On 2026-08-17 the accident ended: an install moved
 * to a single parent mount, the literal directory stopped existing, and the storefront ran
 * perfectly (it goes only through init.php) while the Magento admin decided ionCube was missing
 * and replaced the entire ConfigBox admin UI with the install notice. The second check cost a
 * developer an afternoon; the third had been quietly showing every machine that was not one
 * particular laptop a spurious "upgrade your ionCube Loader" warning.
 *
 * Anything that needs the answer must call this rather than test a path.
 *
 * Memoized per $appDir: at most one is_dir() per candidate per request.
 *
 * @param string|null $appDir component dir; defaults to the platform's com_configbox dir
 * @return string|null resolved dir, or null when the encoded bundle is in use
 */
function cbResolveProtectedHelperDir($appDir = null) {
	static $resolved = array();
	if ($appDir === null) {
		$appDir = KenedoPlatform::p()->getComponentDir('com_configbox');
	}
	if (array_key_exists($appDir, $resolved)) {
		return $resolved[$appDir];
	}
	$resolved[$appDir] = null;
	foreach (cbGetProtectedHelperCandidates($appDir) as $candidate) {
		if (is_dir($candidate)) {
			$resolved[$appDir] = $candidate;
			break;
		}
	}
	return $resolved[$appDir];
}

$appDir = KenedoPlatform::p()->getComponentDir('com_configbox');

// Protected-helper variant selector. The protected engine helpers ship in two vocabularies that
// MUST match this checkout's assignments cache (cache.php) — the engine reads the cache keys and
// column names cache.php produces:
//   'protected_files'      — ELEMENT vocab: product_to_element, #__configbox_elements, xref_element_option.
//   'protected_files_cb4'  — QUESTION vocab: product_to_question, #__configbox_questions, #__configbox_answers.
//
// The correct set is decided by which vocabulary *this install's cache.php uses*, NOT by a hand-set
// flag and NOT by a live DB probe (init.php runs on every request — including install/CLI before the
// DB is connectable — so we must not force a DB connection here). cache.php is committed code that is
// either pre-rename or post-rename, so it is the connection-free ground truth: the engine set is
// chosen to agree with it. Detection is memoized to a single cheap file read per request.
//
// (The DB schema and cache.php are kept in lockstep by the CB4 migration — the element→question
// update script rewrites the schema for the same release whose cache.php uses the question vocab.)
$variantDir = cbSelectProtectedHelperVariant($appDir);

// Plaintext engine sources (dev machines): they avoid the ioncube/xdebug incompatibility on PHP
// 8.1-8.4 and let the engine be edited without re-encoding. Resolution lives in
// cbResolveProtectedHelperDir() above so that everything asking "are we on plaintext sources?" -
// including the Magento admin block and the dashboard warning - gets the same answer from the
// same code.
$dir = cbResolveProtectedHelperDir($appDir);

if ($dir !== null) {
	KenedoAutoload::registerClass('ConfigboxRulesHelper',		$dir.'/rules.php');
	KenedoAutoload::registerClass('ConfigboxCalculation',		$dir.'/calculation.php');
	KenedoAutoload::registerClass('ConfigboxAddonHelper',		$dir.'/addon.php');
	KenedoAutoload::registerClass('ConfigboxConfiguratorHelper',$dir.'/configurator.php');
}
else {

	// Half-configured dev environment: the OTHER vocabulary's plaintext dir is there but this
	// install's is not. Silently falling through to the encoded bundle here is the trap - the
	// symptom is an "IonCube Loader version 15.0 or higher needs to be installed" fatal that says
	// nothing about vocabularies or mounts, and it has cost real debugging time. Say what is
	// actually wrong instead, and name the path that is missing.
	$otherVariants = array_values(array_diff(
		array('protected_files', 'protected_files_cb4', 'protected_files_cb4_objects'),
		array($variantDir)
	));
	$engineVersion = cbGetEngineSourcesVersion($appDir);

	foreach (cbGetProtectedHelperBases($appDir) as $base) {

		$setDir = $base.'/'.$variantDir;

		// The set is mounted, but not at the version this component is built against. The flat
		// directory is the frozen base that checkouts without a pin run; loading it here would run
		// an engine that calls into this component the old way - wrong in the silent way.
		if ($engineVersion !== '' && is_dir($setDir)) {
			throw new RuntimeException(
				'ConfigBox engine sources: this checkout is built against "'.$variantDir.'/'.$engineVersion.'" '
				.'(helpers/ENGINE_VERSION), but "'.$setDir.'" has no "'.$engineVersion.'" directory. Pull the '
				.'configbox-protected-files checkout that carries it - or, when you are the one starting that '
				.'version, run build/engine-version.sh new '.$engineVersion.'. Falling back to the base set would '
				.'run an engine that does not match this component.'
			);
		}

		foreach ($otherVariants as $otherVariant) {
			if (is_dir($base.'/'.$otherVariant)) {
				throw new RuntimeException(
					'ConfigBox protected-helper mismatch: this install uses the "'.$variantDir.'" vocabulary '
					.'(detected from helpers/cache.php), but only "'.$base.'/'.$otherVariant.'" is available - '
					.'"'.$setDir.'" is missing. Mount BOTH variant dirs (or set CB_PROTECTED_FILES_DIR to '
					.'the parent dir that holds them). Falling back to the encoded bundle here would fail '
					.'later with an unrelated-looking ionCube loader error.'
				);
			}
		}
	}


	// Pick the encoded files suitable for the found ionCube loader version, fall back to version 15
	if (function_exists('ioncube_loader_version')) {
		$loaderVersion = ioncube_loader_version();
		if (version_compare($loaderVersion, '15', '>=')) {
			$subDir = '15';
		}
		elseif (version_compare($loaderVersion, '14', '>=')) {
			$subDir = '14';
		}
		else {
			$subDir = '13';
		}
	}
	else {
		$subDir = '15';
	}

	// The encoded bundles must match this install's vocabulary, exactly like the plaintext sets above.
	// Preferred layout is per-vocab: encoded/<loader>/<variant>/ (built from protected_files vs
	// protected_files_cb4). If a build ships only the flat encoded/<loader>/ layout (single vocab per
	// release, the historical layout), fall back to that. Either way, the SET must agree with cache.php.
	$encodedBase = $appDir.'/helpers/encoded/'.$subDir;
	if (is_dir($encodedBase.'/'.$variantDir)) {
		$encodedDir = $encodedBase.'/'.$variantDir;
	}
	else {
		$encodedDir = $encodedBase;
	}

	KenedoAutoload::registerClass('ConfigboxRulesHelper',		$encodedDir.'/rules.php');
	KenedoAutoload::registerClass('ConfigboxCalculation',		$encodedDir.'/calculation.php');
	KenedoAutoload::registerClass('ConfigboxAddonHelper',		$encodedDir.'/addon.php');
	KenedoAutoload::registerClass('ConfigboxConfiguratorHelper',$encodedDir.'/configurator.php');

}

KenedoAutoload::registerClass('ConfigboxCacheHelper',		$appDir.'/helpers/cache.php');
KenedoAutoload::registerClass('ConfigboxAssignmentsHelper',	$appDir.'/helpers/assignments.php');
KenedoAutoload::registerClass('ConfigboxUpdateHelper',		$appDir.'/helpers/update.php');
KenedoAutoload::registerClass('ConfigboxCliHelper',			$appDir.'/helpers/cli.php');
KenedoAutoload::registerClass('ConfigboxTypeGenerator',		$appDir.'/helpers/typegen/ConfigboxTypeGenerator.php');
KenedoAutoload::registerClass('ConfigboxDocsReferenceHelper',	$appDir.'/helpers/docsreference.php');
KenedoAutoload::registerClass('ConfigboxEntityApiHelper',	$appDir.'/helpers/entityapi.php');
KenedoAutoload::registerClass('ConfigboxApiTokenHelper',		$appDir.'/helpers/apitokens.php');
KenedoAutoload::registerClass('ConfigboxOpenApiHelper',		$appDir.'/helpers/openapi.php');
KenedoAutoload::registerClass('ConfigboxRuntimeApiCatalog',	$appDir.'/helpers/runtimeapicatalog.php');
KenedoAutoload::registerClass('ConfigboxApiExampleHelper',	$appDir.'/helpers/apiexamples.php');
KenedoAutoload::registerClass('ConfigboxPostmanHelper',		$appDir.'/helpers/postman.php');
KenedoAutoload::registerClass('ConfigboxApiHtmlHelper',		$appDir.'/helpers/apihtml.php');
KenedoAutoload::registerClass('ConfigboxMcpHelper',			$appDir.'/helpers/mcp.php');
KenedoAutoload::registerClass('ConfigboxRuleAuthoringHelper',$appDir.'/helpers/ruleauthoring.php');
KenedoAutoload::registerClass('ConfigboxRulesJsonHelper',	$appDir.'/helpers/rulesjson.php');
KenedoAutoload::registerClass('ConfigboxRuleReferencesHelper',	$appDir.'/helpers/rulereferences.php');
KenedoAutoload::registerClass('ConfigboxBomHelper',			$appDir.'/helpers/bom.php');
KenedoAutoload::registerClass('ConfigboxBomChangesHelper',	$appDir.'/helpers/bomchanges.php');
KenedoAutoload::registerClass('ConfigboxBomSpreadsheetHelper',	$appDir.'/helpers/bomspreadsheet.php');
KenedoAutoload::registerClass('ConfigboxBomPushHelper',			$appDir.'/helpers/bompush.php');
KenedoAutoload::registerClass('ConfigboxWebhookHelper',			$appDir.'/helpers/webhooks.php');
KenedoAutoload::registerClass('ConfigboxWebhookEvents',			$appDir.'/classes/ConfigboxWebhookEvents.php');
KenedoAutoload::registerClass('ConfigboxWebhookEventDocs',		$appDir.'/classes/ConfigboxWebhookEventDocs.php');
KenedoAutoload::registerClass('ConfigboxApiResources',			$appDir.'/classes/ConfigboxApiResources.php');
KenedoAutoload::registerClass('ConfigboxApiRepresentation',		$appDir.'/classes/ConfigboxApiRepresentation.php');
KenedoAutoload::registerClass('ConfigboxApiResourceSchemas',	$appDir.'/classes/ConfigboxApiResourceSchemas.php');
KenedoAutoload::registerClass('ConfigboxApiResourceActions',	$appDir.'/classes/ConfigboxApiResourceActions.php');
KenedoAutoload::registerClass('ConfigboxApiViewer',				$appDir.'/classes/ConfigboxApiViewer.php');
KenedoAutoload::registerClass('ConfigboxBomRowKind',			$appDir.'/classes/ConfigboxBomRowKind.php');
KenedoAutoload::registerClass('ConfigboxBomRowKindYield',		$appDir.'/classes/ConfigboxBomRowKind.php');
KenedoAutoload::registerClass('ConfigboxBomRowKindContext',		$appDir.'/classes/ConfigboxBomRowKind.php');
KenedoAutoload::registerClass('ConfigboxBomRowKindRegistry',	$appDir.'/classes/ConfigboxBomRowKindRegistry.php');
KenedoAutoload::registerClass('ConfigboxVisualization',	$appDir.'/helpers/visualization.php');
KenedoAutoload::registerClass('ConfigboxVisualizationException',	$appDir.'/classes/ConfigboxVisualizationException.php');
KenedoAutoload::registerClass('ConfigboxVisualizationRenderer',	$appDir.'/classes/ConfigboxVisualizationRenderer.php');
KenedoAutoload::registerClass('ConfigboxVisualizationRendererEndpoint',	$appDir.'/classes/visualization_renderers/endpoint.php');
KenedoAutoload::registerClass('ConfigboxVisualizationRendererRegistry',	$appDir.'/classes/ConfigboxVisualizationRendererRegistry.php');
KenedoAutoload::registerClass('ConfigboxVisualizationRequest',	$appDir.'/classes/ConfigboxVisualizationRequest.php');
KenedoAutoload::registerClass('ConfigboxVisualizationResult',	$appDir.'/classes/ConfigboxVisualizationResult.php');
KenedoAutoload::registerClass('ConfigboxVisualizationSchemas',	$appDir.'/classes/ConfigboxVisualizationSchemas.php');
KenedoAutoload::registerClass('ConfigboxConfigurationCodes',	$appDir.'/helpers/configurationcodes.php');
KenedoAutoload::registerClass('ConfigboxConfigurationLinks',	$appDir.'/helpers/configurationlinks.php');
KenedoAutoload::registerClass('ConfigboxConfigurationCodeGenerator',	$appDir.'/classes/ConfigboxConfigurationCodeGenerator.php');
KenedoAutoload::registerClass('ConfigboxConfigurationCodeContext',	$appDir.'/classes/ConfigboxConfigurationCodeContext.php');
KenedoAutoload::registerClass('ConfigboxConfigurationCodeGeneratorRegistry',	$appDir.'/classes/ConfigboxConfigurationCodeGeneratorRegistry.php');
KenedoAutoload::registerClass('ConfigboxConfigurationCodeGeneratorPattern',	$appDir.'/classes/configuration_code_generators/pattern.php');
KenedoAutoload::registerClass('ConfigboxConfigurationCodeGeneratorAutomatic',	$appDir.'/classes/configuration_code_generators/automatic.php');
KenedoAutoload::registerClass('ConfigboxOssExportFormat',		$appDir.'/classes/ConfigboxOssExportFormat.php');
KenedoAutoload::registerClass('ConfigboxOssExportFormatRegistry',	$appDir.'/classes/ConfigboxOssExportFormatRegistry.php');
KenedoAutoload::registerClass('ConfigboxDashboardQueueKind',		$appDir.'/classes/ConfigboxDashboardQueueKind.php');
KenedoAutoload::registerClass('ConfigboxDashboardQueue',			$appDir.'/classes/ConfigboxDashboardQueue.php');
KenedoAutoload::registerClass('ConfigboxProductVerificationHelper',	$appDir.'/helpers/productverification.php');
KenedoAutoload::registerClass('ConfigboxProductSnapshotHelper',	$appDir.'/helpers/productsnapshot.php');
KenedoAutoload::registerClass('ConfigboxImageFetchHelper',	$appDir.'/helpers/imagefetch.php');
KenedoAutoload::registerClass('ConfigboxAssistantUploadHelper',	$appDir.'/helpers/assistantupload.php');
KenedoAutoload::registerClass('ConfigboxRemoteFileHelper',	$appDir.'/helpers/remotefile.php');
KenedoAutoload::registerClass('ConfigboxRemoteFileException',	$appDir.'/helpers/remotefile.php');
KenedoAutoload::registerClass('ConfigboxAdminAssistantHelper',	$appDir.'/helpers/adminassistant.php');
KenedoAutoload::registerClass('ConfigboxMcpRulesHelper',		$appDir.'/helpers/mcprules.php');
KenedoAutoload::registerClass('ConfigboxMcpCalculationsHelper',	$appDir.'/helpers/mcpcalculations.php');
KenedoAutoload::registerClass('ConfigboxCalculationAuthoringHelper',	$appDir.'/helpers/calculationauthoring.php');
KenedoAutoload::registerClass('ConfigboxMcpAdminHelper',		$appDir.'/helpers/mcpadmin.php');
KenedoAutoload::registerClass('ConfigboxMcpBackOfficeHelper',	$appDir.'/helpers/mcpbackoffice.php');

KenedoAutoload::registerClass('ConfigboxMcpInsightsHelper',	$appDir.'/helpers/mcpinsights.php');

KenedoAutoload::registerClass('ConfigboxMcpStoreSetupHelper',	$appDir.'/helpers/mcpstoresetup.php');


KenedoAutoload::registerClass('ConfigboxMcpOperationsHelper',	$appDir.'/helpers/mcpoperations.php');


KenedoAutoload::registerClass('ConfigboxStoreHealth',	$appDir.'/helpers/storehealth.php');
KenedoAutoload::registerClass('ConfigboxBackOfficeMap',	$appDir.'/helpers/backofficemap.php');
KenedoAutoload::registerClass('ConfigboxDocsLibrary',	$appDir.'/helpers/docslibrary.php');
KenedoAutoload::registerClass('ConfigboxStorefrontMcpHelper',	$appDir.'/helpers/storefrontmcp.php');
KenedoAutoload::registerClass('ConfigboxMcpOutputSchemas',	$appDir.'/helpers/mcpoutputschemas.php');
KenedoAutoload::registerClass('ConfigboxCustomToolsHelper',	$appDir.'/helpers/customtools.php');
KenedoAutoload::registerClass('ConfigboxAdminMenuHelper',	$appDir.'/helpers/adminmenu.php');
KenedoAutoload::registerClass('ConfigboxOauthHelper',			$appDir.'/helpers/oauth.php');
KenedoAutoload::registerClass('ConfigboxApiActivityHelper',	$appDir.'/helpers/apiactivity.php');
KenedoAutoload::registerClass('ConfigboxAgentLogHelper',	$appDir.'/helpers/agentlog.php');
KenedoAutoload::registerClass('ConfigboxPrivacy',		$appDir.'/helpers/privacy.php');
KenedoAutoload::registerClass('ConfigboxStaffAudit',	$appDir.'/helpers/staffaudit.php');
KenedoAutoload::registerClass('ConfigboxTrackingIdentifiers',	$appDir.'/helpers/trackingidentifiers.php');
KenedoAutoload::registerClass('ConfigboxTracking',	$appDir.'/helpers/tracking.php');
KenedoAutoload::registerClass('ConfigboxGoogleSetup',	$appDir.'/helpers/googlesetup.php');
KenedoAutoload::registerClass('ConfigboxGoogleSetupException',	$appDir.'/helpers/googlesetup.php');
KenedoAutoload::registerClass('ConfigboxTrackingDestination',	$appDir.'/classes/ConfigboxTrackingDestination.php');
KenedoAutoload::registerClass('ConfigboxTrackingDestinationRegistry',	$appDir.'/classes/ConfigboxTrackingDestinationRegistry.php');
KenedoAutoload::registerClass('ConfigboxAgentJournalHelper',	$appDir.'/helpers/agentjournal.php');
KenedoAutoload::registerClass('ConfigboxAiGateway',		$appDir.'/helpers/aigateway.php');
KenedoAutoload::registerClass('ConfigboxAiModels',		$appDir.'/helpers/aimodels.php');
KenedoAutoload::registerClass('ConfigboxAgentCheckHelper',	$appDir.'/helpers/agentchecks.php');
KenedoAutoload::registerClass('ConfigboxAgentCheckContext',	$appDir.'/helpers/agentchecks.php');
KenedoAutoload::registerClass('ConfigboxAgentCheck',		$appDir.'/helpers/agentchecks.php');
KenedoAutoload::registerClass('ConfigboxConfiguratorApiHelper',	$appDir.'/helpers/configuratorapi.php');
KenedoAutoload::registerClass('ConfigboxCommerceEnums',		$appDir.'/helpers/commerceenums.php');
KenedoAutoload::registerClass('ConfigboxTaxTreatment',		$appDir.'/helpers/taxtreatment.php');
KenedoAutoload::registerClass('ConfigboxVatIdValidation',	$appDir.'/helpers/vatidvalidation.php');
KenedoAutoload::registerClass('ConfigboxVatIdProvider',		$appDir.'/vatid/core/ConfigboxVatIdProvider.php');
KenedoAutoload::registerClass('ConfigboxVatIdProviderVies',	$appDir.'/vatid/providers/vies/provider.php');
KenedoAutoload::registerClass('ConfigboxQuoteTaxRates',		$appDir.'/helpers/quotetaxrates.php');
KenedoAutoload::registerClass('ConfigboxTaxRates',		$appDir.'/helpers/taxrates.php');
KenedoAutoload::registerClass('ConfigboxEuVatRates',		$appDir.'/helpers/euvatrates.php');
KenedoAutoload::registerClass('ConfigboxOss',			$appDir.'/helpers/oss.php');
KenedoAutoload::registerClass('ConfigboxComplianceGate',	$appDir.'/helpers/compliancegate.php');
KenedoAutoload::registerClass('ConfigboxComplianceRules',	$appDir.'/helpers/compliancerules.php');
KenedoAutoload::registerClass('ConfigboxTaxReport',		$appDir.'/helpers/taxreport.php');
KenedoAutoload::registerClass('ConfigboxCommerceInvoice',	$appDir.'/helpers/commerceinvoice.php');
KenedoAutoload::registerClass('ConfigboxOrderRefund',		$appDir.'/helpers/orderrefund.php');
KenedoAutoload::registerClass('ConfigboxEInvoice',		$appDir.'/helpers/einvoice.php');
KenedoAutoload::registerClass('ConfigboxEInvoiceData',		$appDir.'/einvoice/core/ConfigboxEInvoiceData.php');
KenedoAutoload::registerClass('ConfigboxEInvoiceFormat',	$appDir.'/einvoice/core/ConfigboxEInvoiceFormat.php');
KenedoAutoload::registerClass('ConfigboxEInvoiceCii',		$appDir.'/einvoice/core/ConfigboxEInvoiceCii.php');
KenedoAutoload::registerClass('ConfigboxEInvoiceUbl',		$appDir.'/einvoice/core/ConfigboxEInvoiceUbl.php');
KenedoAutoload::registerClass('ConfigboxEcbRates',		$appDir.'/helpers/ecbrates.php');
KenedoAutoload::registerClass('ConfigboxTaxExemption',		$appDir.'/helpers/taxexemption.php');
KenedoAutoload::registerClass('ConfigboxCommerceHelper',		$appDir.'/helpers/commercehelper.php');
KenedoAutoload::registerClass('ConfigboxCommerceTouch',		$appDir.'/helpers/commercetouch.php');
KenedoAutoload::registerClass('ConfigboxDiscountSplit',		$appDir.'/helpers/discountsplit.php');
KenedoAutoload::registerClass('ConfigboxOrderTaxRounding',	$appDir.'/helpers/ordertaxrounding.php');
KenedoAutoload::registerClass('ConfigboxDocumentDiscount',	$appDir.'/helpers/documentdiscount.php');
KenedoAutoload::registerClass('ConfigboxLinePrices',	$appDir.'/helpers/lineprices.php');
KenedoAutoload::registerClass('ConfigboxDocumentCurrency',	$appDir.'/helpers/documentcurrency.php');
KenedoAutoload::registerClass('ConfigboxCommerce2Settings',	$appDir.'/helpers/commerce2settings.php');
KenedoAutoload::registerClass('ConfigboxCommerce2SettingsFields',	$appDir.'/helpers/commerce2settingsfields.php');
KenedoAutoload::registerClass('ConfigboxCustomerSelectHelper',	$appDir.'/helpers/customerselect.php');
KenedoAutoload::registerClass('ConfigboxCommerce2Party',		$appDir.'/helpers/commerce2party.php');
KenedoAutoload::registerClass('Commerce2FreezeService',		$appDir.'/helpers/commerce2freeze.php');
KenedoAutoload::registerClass('Commerce2ConvertService',		$appDir.'/helpers/commerce2convert.php');
KenedoAutoload::registerClass('ConfigboxCommerce2Company',	$appDir.'/helpers/commerce2company.php');
KenedoAutoload::registerClass('ConfigboxCommerce2Partner',	$appDir.'/helpers/commerce2partner.php');
KenedoAutoload::registerClass('ConfigboxCommerce2PartnerMail',	$appDir.'/helpers/commerce2partnermail.php');
KenedoAutoload::registerClass('ConfigboxCompanyFromRequest',	$appDir.'/helpers/companyfromrequest.php');
KenedoAutoload::registerClass('ConfigboxCommerce2CompanyChange',	$appDir.'/helpers/commerce2companychange.php');
KenedoAutoload::registerClass('ConfigboxCommerce2CustomerArea',	$appDir.'/helpers/commerce2customerarea.php');
KenedoAutoload::registerClass('ConfigboxCommerce2CustomerMail',	$appDir.'/helpers/commerce2customermail.php');
KenedoAutoload::registerClass('ConfigboxCommerce2OrderMail',	$appDir.'/helpers/commerce2ordermail.php');
KenedoAutoload::registerClass('ConfigboxCommerce2AreaPage',	$appDir.'/helpers/commerce2areapage.php');
KenedoAutoload::registerClass('ConfigboxGuestAccount',	$appDir.'/helpers/guestaccount.php');
KenedoAutoload::registerClass('ConfigboxPasswordSetup',	$appDir.'/helpers/passwordsetup.php');
KenedoAutoload::registerClass('ConfigboxCommerce2Territory',	$appDir.'/helpers/commerce2territory.php');
KenedoAutoload::registerClass('ConfigboxPartnerLocator',	$appDir.'/helpers/partnerlocator.php');
KenedoAutoload::registerClass('ConfigboxGeocoder',	$appDir.'/helpers/geocoder.php');
KenedoAutoload::registerClass('ConfigboxDealerTools',	$appDir.'/helpers/dealertools.php');
KenedoAutoload::registerClass('ConfigboxCommerce2ManagerScope',	$appDir.'/helpers/commerce2managerscope.php');
KenedoAutoload::registerClass('ConfigboxCommerce2Dashboard',	$appDir.'/helpers/commerce2dashboard.php');
KenedoAutoload::registerClass('ConfigboxBackOfficePermissions',	$appDir.'/helpers/backofficepermissions.php');
KenedoAutoload::registerClass('Commerce2CommissionService',	$appDir.'/helpers/commerce2commission.php');
KenedoAutoload::registerClass('Commerce2DealService',	$appDir.'/helpers/commerce2deal.php');
KenedoAutoload::registerClass('ConfigboxInheritedValues',	$appDir.'/helpers/inheritedvalues.php');
KenedoAutoload::registerClass('ConfigboxCalculationPrices',	$appDir.'/helpers/calculationprices.php');
KenedoAutoload::registerClass('ConfigboxBuyingOptions',		$appDir.'/helpers/buyingoptions.php');
// The legal checkout layer: accepted texts, the right of withdrawal, newsletter consent (docs/customization/com_configbox_legal_checkout.md)
KenedoAutoload::registerClass('ConfigboxLegalAcceptance',	$appDir.'/helpers/legalacceptance.php');
KenedoAutoload::registerClass('ConfigboxWithdrawal',		$appDir.'/helpers/withdrawal.php');
KenedoAutoload::registerClass('ConfigboxBuyerType',		$appDir.'/helpers/buyertype.php');
KenedoAutoload::registerClass('ConfigboxLegalTextVersions',	$appDir.'/helpers/legaltextversions.php');
KenedoAutoload::registerClass('ConfigboxLegalPdf',		$appDir.'/helpers/legalpdf.php');
KenedoAutoload::registerClass('ConfigboxConsentLog',		$appDir.'/helpers/consentlog.php');
KenedoAutoload::registerClass('Commerce2QuoteService',		$appDir.'/helpers/commerce2quote.php');
KenedoAutoload::registerClass('ConfigboxCommerce2Mandate',	$appDir.'/helpers/commerce2mandate.php');
KenedoAutoload::registerClass('ConfigboxCommerce2ApprovalRequired',	$appDir.'/helpers/commerce2mandate.php');
KenedoAutoload::registerClass('ConfigboxCommerceAlreadyOrdered',	$appDir.'/helpers/commerce2freeze.php');
KenedoAutoload::registerClass('ConfigboxCommerce2DirectOrder',	$appDir.'/helpers/commerce2directorder.php');
KenedoAutoload::registerClass('ConfigboxCommerce2Provisional',	$appDir.'/helpers/commerce2provisional.php');
KenedoAutoload::registerClass('ConfigboxCommerce2PartnerTeam',	$appDir.'/helpers/commerce2partnerteam.php');
KenedoAutoload::registerClass('ConfigboxAgentAccess',		$appDir.'/helpers/agentaccess.php');
KenedoAutoload::registerClass('ConfigboxCustomerApiKeys',	$appDir.'/helpers/customerapikeys.php');
KenedoAutoload::registerClass('ConfigboxApiMyHelper',	$appDir.'/helpers/apimy.php');
KenedoAutoload::registerClass('ConfigboxCustomerWebhooks',	$appDir.'/helpers/customerwebhooks.php');
KenedoAutoload::registerClass('ConfigboxCustomerWebhookMail',	$appDir.'/helpers/customerwebhooks.php');
KenedoAutoload::registerClass('ConfigboxCustomerWebhookDocs',	$appDir.'/helpers/customerwebhookdocs.php');
KenedoAutoload::registerClass('ConfigboxAgentAccessMail',	$appDir.'/helpers/agentaccess.php');
KenedoAutoload::registerClass('ConfigboxAgentCommerce',		$appDir.'/helpers/agentcommerce.php');
KenedoAutoload::registerClass('ConfigboxAgentCommerceError',	$appDir.'/helpers/agentcommerce.php');
KenedoAutoload::registerClass('ConfigboxAgentCommerceAcp',	$appDir.'/helpers/agentcommerceacp.php');
KenedoAutoload::registerClass('ConfigboxAgentCommerceUcp',	$appDir.'/helpers/agentcommerceucp.php');
KenedoAutoload::registerClass('ConfigboxAgentCommerceAp2',	$appDir.'/helpers/agentcommerceucp.php');
KenedoAutoload::registerClass('ConfigboxAgentCommerceKeys',	$appDir.'/helpers/agentcommercekeys.php');
KenedoAutoload::registerClass('ConfigboxAgentCommerceWebhooks',	$appDir.'/helpers/agentcommercekeys.php');
KenedoAutoload::registerClass('ConfigboxAgentSignature',	$appDir.'/helpers/agentsignature.php');
KenedoAutoload::registerClass('ConfigboxAgentPermission',	$appDir.'/helpers/agentpermission.php');
KenedoAutoload::registerClass('ConfigboxAgentHandoff',		$appDir.'/helpers/agenthandoff.php');
KenedoAutoload::registerClass('ConfigboxBuilderSession',	$appDir.'/helpers/buildersession.php');
KenedoAutoload::registerClass('ConfigboxDraftVisibility',	$appDir.'/helpers/draftvisibility.php');
KenedoAutoload::registerClass('ConfigboxAdminAssistantScreen',	$appDir.'/helpers/adminassistantscreen.php');
KenedoAutoload::registerClass('ConfigboxAssistantApp',	$appDir.'/helpers/assistantapp.php');
KenedoAutoload::registerClass('ConfigboxAssistantAppTools',	$appDir.'/helpers/assistantapptools.php');
KenedoAutoload::registerClass('ConfigboxAssistantTabs',	$appDir.'/helpers/assistanttabs.php');
KenedoAutoload::registerClass('ConfigboxAssistantPages',	$appDir.'/helpers/assistantpages.php');
KenedoAutoload::registerClass('ConfigboxBuilderAssistant',	$appDir.'/helpers/builderassistant.php');
KenedoAutoload::registerClass('ConfigboxBuilderRelease',	$appDir.'/helpers/builderrelease.php');
KenedoAutoload::registerClass('ConfigboxBuilderWorkingCopy',	$appDir.'/helpers/builderworkingcopy.php');
KenedoAutoload::registerClass('ConfigboxBuilderImport',	$appDir.'/helpers/builderimport.php');
KenedoAutoload::registerClass('ConfigboxBuilderRecords',	$appDir.'/helpers/builderrecords.php');
KenedoAutoload::registerClass('ConfigboxPageLayout',		$appDir.'/helpers/pagelayout.php');
KenedoAutoload::registerClass('ConfigboxSelectionList',	$appDir.'/helpers/selectionlist.php');
KenedoAutoload::registerClass('ConfigboxCartQuantity',	$appDir.'/helpers/cartquantity.php');
KenedoAutoload::registerClass('ConfigboxRateLimitHelper',	$appDir.'/helpers/ratelimit.php');
KenedoAutoload::registerClass('ConfigboxInvitationHelper',	$appDir.'/helpers/invitation.php');
KenedoAutoload::registerClass('ConfigboxFormIssuesHelper',	$appDir.'/helpers/formissues.php');
KenedoAutoload::registerClass('ConfigboxFormTokenHelper',	$appDir.'/helpers/formtoken.php');
KenedoAutoload::registerClass('ConfigboxLoginHelper',	$appDir.'/helpers/login.php');
KenedoAutoload::registerClass('ConfigboxAccountSecurity',	$appDir.'/helpers/accountsecurity.php');
KenedoAutoload::registerClass('ConfigboxSignInLockout',	$appDir.'/helpers/signinlockout.php');
KenedoAutoload::registerClass('ConfigboxAccountSecurityMail',	$appDir.'/helpers/accountsecurity.php');
KenedoAutoload::registerClass('ConfigboxSignInFactorStore',	$appDir.'/helpers/signinfactorstore.php');
KenedoAutoload::registerClass('ConfigboxTotp',			$appDir.'/helpers/totp.php');
KenedoAutoload::registerClass('ConfigboxWebAuthn',		$appDir.'/helpers/webauthn.php');
KenedoAutoload::registerClass('ConfigboxUrlSegmentHelper',	$appDir.'/helpers/urlsegment.php');
KenedoAutoload::registerClass('ConfigboxAddressWords',		$appDir.'/helpers/addresswords.php');
KenedoAutoload::registerClass('ConfigboxSavedCarts',			$appDir.'/helpers/savedcarts.php');
KenedoAutoload::registerClass('ConfigboxStepAddresses',		$appDir.'/helpers/stepaddresses.php');
KenedoAutoload::registerClass('ConfigboxXhrFormHelper',		$appDir.'/helpers/xhrform.php');
KenedoAutoload::registerClass('ConfigboxSampleDataHelper',	$appDir.'/helpers/sampledata.php');
KenedoAutoload::registerClass('ConfigboxPasswordRules',	$appDir.'/classes/ConfigboxPasswordRules.php');
KenedoAutoload::registerClass('ConfigboxStorefrontCatalogHelper',	$appDir.'/helpers/storefrontcatalog.php');
KenedoAutoload::registerClass('ConfigboxStorefrontSchemeHelper',	$appDir.'/helpers/storefrontscheme.php');
KenedoAutoload::registerClass('ConfigboxStorefrontIconHelper',	$appDir.'/helpers/storefronticon.php');
KenedoAutoload::registerClass('ConfigboxAnswerSurchargeHelper',	$appDir.'/helpers/answersurcharge.php');
KenedoAutoload::registerClass('ConfigboxStorefrontSpecHelper',	$appDir.'/helpers/storefrontspec.php');
KenedoAutoload::registerClass('ConfigboxPunchoutHelper',	$appDir.'/helpers/punchout.php');
KenedoAutoload::registerClass('ConfigboxPunchoutOrderHelper',	$appDir.'/helpers/punchoutorder.php');
KenedoAutoload::registerClass('ConfigboxPunchoutOrderRefusal',	$appDir.'/helpers/punchoutorder.php');
KenedoAutoload::registerClass('ConfigboxClientAssertion',	$appDir.'/helpers/clientassertion.php');
KenedoAutoload::registerClass('ConfigboxPunchoutDocuments',	$appDir.'/helpers/punchoutdocuments.php');
KenedoAutoload::registerClass('ConfigboxHostOrderMirror',	$appDir.'/helpers/hostordermirror.php');
KenedoAutoload::registerClass('ConfigboxHostOrderUnavailable',	$appDir.'/helpers/hostordermirror.php');
KenedoAutoload::registerClass('ConfigboxMachineAccess',	$appDir.'/helpers/machineaccess.php');
KenedoAutoload::registerClass('ConfigboxMachineAccessMail',	$appDir.'/helpers/machineaccess.php');
KenedoAutoload::registerClass('Commerce2QuoteDocument',		$appDir.'/helpers/commerce2quotedocument.php');
KenedoAutoload::registerClass('ConfigboxInvoiceDocument',	$appDir.'/helpers/invoicedocument.php');
KenedoAutoload::registerClass('ConfigboxStorefrontCommerceHelper',	$appDir.'/helpers/storefrontcommerce.php');
// Pluggable payments — the interface + value objects live in one file; register each entry point so the
// autoloader resolves them (Commerce2PaymentProvider is an interface, the rest are value-object classes).
KenedoAutoload::registerClass('Commerce2PaymentProvider',	$appDir.'/helpers/commerce2paymentprovider.php');
KenedoAutoload::registerClass('Commerce2PaymentProviderBase',	$appDir.'/helpers/commerce2paymentprovider.php');
KenedoAutoload::registerClass('Commerce2PaymentContext',		$appDir.'/helpers/commerce2paymentprovider.php');
KenedoAutoload::registerClass('Commerce2PaymentResult',		$appDir.'/helpers/commerce2paymentprovider.php');
KenedoAutoload::registerClass('Commerce2PaymentCallback',	$appDir.'/helpers/commerce2paymentprovider.php');
KenedoAutoload::registerClass('Commerce2PaymentOutcome',		$appDir.'/helpers/commerce2paymentprovider.php');
KenedoAutoload::registerClass('Commerce2PaymentProviderRegistry',	$appDir.'/helpers/commerce2paymentregistry.php');
KenedoAutoload::registerClass('Commerce2PaymentService',		$appDir.'/helpers/commerce2paymentservice.php');
KenedoAutoload::registerClass('Commerce2DelegatedPaymentProvider',	$appDir.'/helpers/commerce2delegatedpayment.php');
KenedoAutoload::registerClass('Commerce2DelegatedCredential',	$appDir.'/helpers/commerce2delegatedpayment.php');
KenedoAutoload::registerClass('Commerce2DelegatedHttp',		$appDir.'/helpers/commerce2delegatedpayment.php');
KenedoAutoload::registerClass('Commerce2DelegatedProviderBase',	$appDir.'/helpers/commerce2delegatedproviderbase.php');
KenedoAutoload::registerClass('Commerce2ProviderSecrets',	$appDir.'/helpers/commerce2providersecrets.php');
KenedoAutoload::registerClass('ConfigboxAgentPaymentHandlers',	$appDir.'/helpers/agentpaymenthandlers.php');
KenedoAutoload::registerClass('ConfigboxProductImageHelper',$appDir.'/helpers/productimage.php');
KenedoAutoload::registerClass('ConfigboxProductMediaHelper',$appDir.'/helpers/productmedia.php');
KenedoAutoload::registerClass('ConfigboxEditorImageHelper',	$appDir.'/helpers/editorimage.php');
KenedoAutoload::registerClass('ConfigboxPrices',			$appDir.'/helpers/prices.php');
KenedoAutoload::registerClass('ConfigboxPositionHelper',	$appDir.'/helpers/position.php');
KenedoAutoload::registerClass('ConfigboxLocationHelper',	$appDir.'/helpers/location.php');
KenedoAutoload::registerClass('ConfigboxQuickeditHelper',	$appDir.'/helpers/quickedit.php');
KenedoAutoload::registerClass('ConfigboxHelpHelper',		$appDir.'/helpers/help.php');
KenedoAutoload::registerClass('ConfigboxRatingsHelper',		$appDir.'/helpers/ratings.php');
KenedoAutoload::registerClass('ConfigboxSearchIndexHelper',	$appDir.'/helpers/searchindex.php');
KenedoAutoload::registerClass('ConfigboxCatalogSearchHelper',	$appDir.'/helpers/catalogsearch.php');
KenedoAutoload::registerClass('ConfigboxCatalogSearchProvider',	$appDir.'/helpers/catalogsearchprovider.php');
KenedoAutoload::registerClass('ConfigboxCatalogSearchBuiltinProvider',	$appDir.'/helpers/catalogsearchbuiltin.php');
KenedoAutoload::registerClass('ConfigboxChatAdvisorHelper',	$appDir.'/helpers/chatadvisor.php');
KenedoAutoload::registerClass('ConfigboxChatCheckoutHelper',	$appDir.'/helpers/chatcheckout.php');
KenedoAutoload::registerClass('ConfigboxChatOutreachHelper',	$appDir.'/helpers/chatoutreach.php');
KenedoAutoload::registerClass('ConfigboxChatReconcilerHelper',	$appDir.'/helpers/chatreconciler.php');
KenedoAutoload::registerClass('ConfigboxChatAnalysisScheduleHelper',	$appDir.'/helpers/chatanalysisschedule.php');
KenedoAutoload::registerClass('ConfigboxChatJournalHelper',	$appDir.'/helpers/chatjournal.php');
KenedoAutoload::registerClass('ConfigboxChatOutcomeHelper',	$appDir.'/helpers/chatoutcome.php');
KenedoAutoload::registerClass('ConfigboxChatReviewAttemptsHelper',	$appDir.'/helpers/chatreviewattempts.php');
KenedoAutoload::registerClass('ConfigboxAiProviderException',	$appDir.'/helpers/aiproviderexception.php');
KenedoAutoload::registerClass('ConfigboxScheduledJobsHelper',	$appDir.'/helpers/scheduledjobs.php');
KenedoAutoload::registerClass('ConfigboxSetupChecks',	$appDir.'/helpers/setupchecks.php');
KenedoAutoload::registerClass('ConfigboxUrlRewritingHelper',	$appDir.'/helpers/urlrewriting.php');
KenedoAutoload::registerClass('ConfigboxPrivateFolders',	$appDir.'/helpers/privatefolders.php');
KenedoAutoload::registerClass('ConfigboxSetupAssistant',	$appDir.'/helpers/setupassistant.php');
KenedoAutoload::registerClass('ConfigboxSetupLegalTexts',	$appDir.'/helpers/setuplegaltexts.php');
KenedoAutoload::registerClass('ConfigboxSetupStep',	$appDir.'/classes/ConfigboxSetupStep.php');
KenedoAutoload::registerClass('ConfigboxSetupStepRegistry',	$appDir.'/classes/ConfigboxSetupStepRegistry.php');
KenedoAutoload::registerClass('ConfigboxSetupGroups',	$appDir.'/helpers/setupgroups.php');
KenedoAutoload::registerClass('ConfigboxSetupMenu',	$appDir.'/helpers/setupmenu.php');
KenedoAutoload::registerClass('ConfigboxGroupAssignment',	$appDir.'/helpers/groupassignment.php');
KenedoAutoload::registerClass('ConfigboxApprovals',	$appDir.'/helpers/approvals.php');
KenedoAutoload::registerClass('ConfigboxQuotePricing',	$appDir.'/helpers/quotepricing.php');
KenedoAutoload::registerClass('ConfigboxApprovalDecidedException',	$appDir.'/helpers/approvals.php');
KenedoAutoload::registerClass('ConfigboxApprovalRecipients',	$appDir.'/helpers/approvalrecipients.php');
KenedoAutoload::registerClass('ConfigboxBackOfficeAccounts',	$appDir.'/helpers/backofficeaccounts.php');
KenedoAutoload::registerClass('ConfigboxRecommendationWorkflow',	$appDir.'/helpers/recommendationworkflow.php');
KenedoAutoload::registerClass('ConfigboxRecommendationVendorSend',	$appDir.'/helpers/recommendationvendorsend.php');
KenedoAutoload::registerClass('ConfigboxGroupBackfill',	$appDir.'/helpers/groupbackfill.php');
KenedoAutoload::registerClass('ConfigboxPeriodPickerHelper',	$appDir.'/helpers/periodpicker.php');
KenedoAutoload::registerClass('ConfigboxLicense',			$appDir.'/helpers/license.php');
KenedoAutoload::registerClass('ConfigboxLicenseVerifier',	$appDir.'/helpers/licenseverifier.php');
KenedoAutoload::registerClass('ConfigboxLicenceKeys',		$appDir.'/helpers/licencekeys.php');
KenedoAutoload::registerClass('ConfigboxLicenseExport',		$appDir.'/helpers/licenseexport.php');
KenedoAutoload::registerClass('ConfigboxChatVendorRelayHelper',	$appDir.'/helpers/chatvendorrelay.php');
KenedoAutoload::registerClass('ConfigboxUsageStatsHelper',	$appDir.'/helpers/usagestats.php');
KenedoAutoload::registerClass('ConfigboxProductTransferHelper',	$appDir.'/helpers/producttransfer.php');
KenedoAutoload::registerClass('ConfigboxProductTransferImportHelper',	$appDir.'/helpers/producttransferimport.php');
KenedoAutoload::registerClass('ConfigboxProductTransferValidationHelper',	$appDir.'/helpers/producttransfervalidation.php');
KenedoAutoload::registerClass('ConfigboxProductTransferJobHelper',	$appDir.'/helpers/producttransferjob.php');
KenedoAutoload::registerClass('ConfigboxProductDeleteHelper',	$appDir.'/helpers/productdelete.php');
KenedoAutoload::registerClass('ConfigboxCacheHelper',		$appDir.'/helpers/cache.php');
KenedoAutoload::registerClass('ConfigboxUserHelper',		$appDir.'/helpers/user.php');
KenedoAutoload::registerClass('ConfigboxTimeZoneHelper',	$appDir.'/helpers/timezone.php');
KenedoAutoload::registerClass('ConfigboxDatesHelper',		$appDir.'/helpers/dates.php');
KenedoAutoload::registerClass('ConfigboxCheckoutIssues',	$appDir.'/helpers/checkoutissues.php');
KenedoAutoload::registerClass('ConfigboxDeviceHelper',		$appDir.'/helpers/device.php');
KenedoAutoload::registerClass('ConfigboxStoreHelper',		$appDir.'/helpers/store.php');
KenedoAutoload::registerClass('ConfigboxSystemVars',		$appDir.'/helpers/systemvars.php');
KenedoAutoload::registerClass('ConfigboxDataHelper',		$appDir.'/helpers/data.php');
KenedoAutoload::registerClass('ConfigboxCurrencyHelper',	$appDir.'/helpers/currency.php');
KenedoAutoload::registerClass('ConfigboxViewHelper',		$appDir.'/helpers/view.php');
KenedoAutoload::registerClass('ConfigboxVersionHelper',		$appDir.'/helpers/version.php');
KenedoAutoload::registerClass('ConfigboxWordpressHelper',	$appDir.'/helpers/wordpress.php');

KenedoAutoload::registerClass('ConfigboxCountryHelper',	    $appDir.'/helpers/country.php');
KenedoAutoload::registerClass('ConfigboxPhoneHelper',	    $appDir.'/helpers/phone.php');
KenedoAutoload::registerClass('ConfigboxAddressStoreFields',	    $appDir.'/helpers/addressstorefields.php');
KenedoAutoload::registerClass('ConfigboxAddressPlace',	    $appDir.'/helpers/addressplace.php');
KenedoAutoload::registerClass('ConfigboxPhoneUpgradeHelper',	    $appDir.'/helpers/phoneupgrade.php');
KenedoAutoload::registerClass('ConfigboxPermissionHelper',	$appDir.'/helpers/permission.php');
KenedoAutoload::registerClass('ConfigboxImageResizer',		$appDir.'/helpers/imageresizer.php');
KenedoAutoload::registerClass('ConfigboxMailHelper',		$appDir.'/helpers/mail.php');
KenedoAutoload::registerClass('ConfigboxDomPdfHelper',		$appDir.'/helpers/dompdf.php');
KenedoAutoload::registerClass('ConfigboxPdfPage',			$appDir.'/classes/ConfigboxPdfPage.php');
KenedoAutoload::registerClass('ConfigboxPspHelper',			$appDir.'/helpers/psp.php');
KenedoAutoload::registerClass('ConfigboxPaymentSecrets',	$appDir.'/helpers/paymentsecrets.php');
KenedoAutoload::registerClass('ConfigboxSecretRotation',	$appDir.'/helpers/secretrotation.php');
KenedoAutoload::registerClass('ConfigboxCustomerGroupHelper',$appDir.'/helpers/customergroup.php');
KenedoAutoload::registerClass('ConfigboxOverridesHelper', 	$appDir.'/helpers/overrides.php');

KenedoAutoload::registerClass('ConfigboxCalcTerm',			$appDir.'/classes/ConfigboxCalcTerm.php');
KenedoAutoload::registerClass('ConfigboxCondition',			$appDir.'/classes/ConfigboxCondition.php');
KenedoAutoload::registerClass('ConfigboxElement',			$appDir.'/classes/ConfigboxElement.php');
KenedoAutoload::registerClass('ConfigboxOption',			$appDir.'/classes/ConfigboxOption.php');
KenedoAutoload::registerClass('ConfigboxConfiguration',		$appDir.'/classes/ConfigboxConfiguration.php');
KenedoAutoload::registerClass('ConfigboxQuestion',		    $appDir.'/classes/ConfigboxQuestion.php');
KenedoAutoload::registerClass('ConfigboxQuestionField',	$appDir.'/classes/ConfigboxQuestionField.php');
KenedoAutoload::registerClass('ConfigboxQuestionCalculatedinfo',	$appDir.'/classes/question_types/ConfigboxQuestionCalculatedinfo.php');
KenedoAutoload::registerClass('ConfigboxAnswer',		    $appDir.'/classes/ConfigboxAnswer.php');
KenedoAutoload::registerClass('ConfigboxInconsistency',		$appDir.'/classes/ConfigboxInconsistency.php');
KenedoAutoload::registerClass('ConfigboxInconsistencyReason',$appDir.'/classes/ConfigboxInconsistencyReason.php');
KenedoAutoload::registerClass('ConfigboxSelectionChange',	$appDir.'/classes/ConfigboxSelectionChange.php');
KenedoAutoload::registerClass('ConfigboxAutoSelect',		    $appDir.'/classes/ConfigboxAutoSelect.php');
KenedoAutoload::registerClass('ConfigboxAnswerPresentation',	$appDir.'/classes/ConfigboxAnswerPresentation.php');

// The payments subsystem (docs/technical/com_configbox_payments.md). Value objects first: the
// service and every provider type-hint against them.
KenedoAutoload::registerClass('ConfigboxPaymentFlow',			$appDir.'/payments/core/ConfigboxPaymentValueObjects.php');
KenedoAutoload::registerClass('ConfigboxPaymentState',			$appDir.'/payments/core/ConfigboxPaymentValueObjects.php');
KenedoAutoload::registerClass('ConfigboxPaymentStep',			$appDir.'/payments/core/ConfigboxPaymentValueObjects.php');
KenedoAutoload::registerClass('ConfigboxPaymentOutcome',		$appDir.'/payments/core/ConfigboxPaymentValueObjects.php');
KenedoAutoload::registerClass('ConfigboxPaymentWebhookResult',	$appDir.'/payments/core/ConfigboxPaymentValueObjects.php');
KenedoAutoload::registerClass('ConfigboxPaymentProvider',		$appDir.'/payments/core/ConfigboxPaymentProvider.php');
KenedoAutoload::registerClass('ConfigboxPaymentContext',		$appDir.'/payments/core/ConfigboxPaymentContext.php');
KenedoAutoload::registerClass('ConfigboxPaymentService',		$appDir.'/payments/core/ConfigboxPaymentService.php');
KenedoAutoload::registerClass('ConfigboxPaymentEvents',			$appDir.'/payments/core/ConfigboxPaymentEvents.php');
KenedoAutoload::registerClass('ConfigboxPaymentRegistry',		$appDir.'/payments/core/ConfigboxPaymentRegistry.php');
KenedoAutoload::registerClass('ConfigboxProviderSettings',		$appDir.'/payments/core/ConfigboxProviderSettings.php');
KenedoAutoload::registerClass('ConfigboxSecretStore',			$appDir.'/payments/core/ConfigboxSecretStore.php');
KenedoAutoload::registerClass('ConfigboxPaymentUrls',			$appDir.'/payments/core/ConfigboxPaymentUrls.php');
KenedoAutoload::registerClass('ConfigboxPaymentOrderBinding',	$appDir.'/payments/core/ConfigboxPaymentOrderBinding.php');
// Part sources - the materials lists' ERP adapters, the same arrangement as the payment providers.
KenedoAutoload::registerClass('ConfigboxPartSource',			$appDir.'/parts/core/ConfigboxPartSource.php');
KenedoAutoload::registerClass('ConfigboxPartData',				$appDir.'/parts/core/ConfigboxPartSource.php');
KenedoAutoload::registerClass('ConfigboxPartPage',				$appDir.'/parts/core/ConfigboxPartSource.php');
KenedoAutoload::registerClass('ConfigboxPartSyncState',			$appDir.'/parts/core/ConfigboxPartSource.php');
KenedoAutoload::registerClass('ConfigboxPartSourceRegistry',	$appDir.'/parts/core/ConfigboxPartSourceRegistry.php');
KenedoAutoload::registerClass('ConfigboxPartSyncHelper',		$appDir.'/parts/core/ConfigboxPartSyncHelper.php');
KenedoAutoload::registerClass('ConfigboxPartSourceCsv',			$appDir.'/parts/sources/csv/source.php');
KenedoAutoload::registerClass('ConfigboxPartSourcePush',		$appDir.'/parts/sources/push/source.php');
KenedoAutoload::registerClass('ConfigboxPartSourceRest',		$appDir.'/parts/sources/rest/source.php');
KenedoAutoload::registerClass('ConfigboxPartRestClient',		$appDir.'/parts/sources/rest/source.php');
KenedoAutoload::registerClass('ConfigboxPaymentProviderDemopay',	$appDir.'/payments/providers/demopay/provider.php');
KenedoAutoload::registerClass('ConfigboxPaymentProviderStripe',		$appDir.'/payments/providers/stripe/provider.php');
KenedoAutoload::registerClass('ConfigboxPaymentProviderSwissqrbill',	$appDir.'/payments/providers/swissqrbill/provider.php');
KenedoAutoload::registerClass('ConfigboxPaymentProviderTrustly',	$appDir.'/payments/providers/trustly/provider.php');
KenedoAutoload::registerClass('ConfigboxJsonResponse',		$appDir.'/classes/ConfigboxJsonResponse.php');
KenedoAutoload::registerClass('ConfigboxApiResponse',		$appDir.'/classes/ConfigboxApiResponse.php');
KenedoAutoload::registerClass('ConfigboxApiRecord',		$appDir.'/classes/ConfigboxApiRecord.php');
KenedoAutoload::registerClass('ConfigboxLocation',		    $appDir.'/classes/ConfigboxLocation.php');
KenedoAutoload::registerClass('ConfigboxGeolocation',	$appDir.'/helpers/geolocation.php');
KenedoAutoload::registerClass('ConfigboxGeolocationDatabase',	$appDir.'/helpers/geolocationdatabase.php');
KenedoAutoload::registerClass('ConfigboxGeolocationException',	$appDir.'/classes/ConfigboxGeolocationException.php');
KenedoAutoload::registerClass('ConfigboxGeolocationProvider',	$appDir.'/classes/ConfigboxGeolocationProvider.php');
KenedoAutoload::registerClass('ConfigboxGeolocationProviderRegistry',	$appDir.'/classes/ConfigboxGeolocationProviderRegistry.php');
KenedoAutoload::registerClass('ConfigboxGeolocationProviderMaxmindGeoip2Db',	$appDir.'/classes/geolocation_providers/maxmind_geoip2_db.php');
KenedoAutoload::registerClass('ConfigboxGeolocationProviderMaxmindGeoip2Web',	$appDir.'/classes/geolocation_providers/maxmind_geoip2_web.php');
KenedoAutoload::registerClass('ConfigboxGeolocationProviderIpinfo',	$appDir.'/classes/geolocation_providers/ipinfo.php');
KenedoAutoload::registerClass('ConfigboxGeolocationProviderIp2location',	$appDir.'/classes/geolocation_providers/ip2location.php');
KenedoAutoload::registerClass('ConfigboxGeolocationProviderCloudflare',	$appDir.'/classes/geolocation_providers/cloudflare.php');
KenedoAutoload::registerClass('CbSettings',		    		$appDir.'/classes/CbSettings.php');
KenedoAutoload::registerClass('ConfigboxPrivacyLinks',		$appDir.'/helpers/privacylinks.php');

if (function_exists('hsc') == false) {
	function hsc($string) {
		return htmlspecialchars((string)$string,ENT_QUOTES);
	}
}

if (function_exists('cbprice') == false) {
	function cbprice($price, $symbol = true, $emptyOnZero = false, $decimals = 2) {
		return ConfigboxCurrencyHelper::getFormatted($price, $symbol, $emptyOnZero, $decimals);
	}
}

if (function_exists('cbdocprice') == false) {
	/**
	 * An amount of a document (quote, order, payment) in the document's own currency - never in the
	 * visitor's: the amount was frozen in that currency, cbprice() would put another symbol on it.
	 *
	 * @param float               $price
	 * @param object|array|string $doc The document row (its `currency`), or the ISO code. Without one: the base currency.
	 * @return string
	 */
	function cbdocprice($price, $doc = null) {
		$code = '';
		if (is_object($doc) && isset($doc->currency)) {
			$code = (string) $doc->currency;
		}
		elseif (is_array($doc) && isset($doc['currency'])) {
			$code = (string) $doc['currency'];
		}
		elseif (is_string($doc)) {
			$code = $doc;
		}
		if ($code === '') {
			$code = ConfigboxCurrencyHelper::getBaseCurrency()->code;
		}
		return ConfigboxCurrencyHelper::getFormattedIn((float) $price, $code);
	}
}

if (function_exists('cbtaxrate') == false) {
	function cbtaxrate($rate, $symbol = true) {
		return ConfigboxCurrencyHelper::getFormattedTaxRate($rate, $symbol);
	}
}

// Times are stored in UTC and shown in the reader's zone - which ConfigBox decides (own setting, address,
// browser, store default; see helpers/timezone.php). Asked lazily, the first time a time is formatted.
KenedoTimeHelper::setOutputTimeZoneResolver(array('ConfigboxTimeZoneHelper', 'getReaderZoneName'));

// Log file rotation: the size limit and how long put-aside files are kept are store settings (Data protection).
// Asked lazily, the first time a line is logged; KLog falls back to its defaults when they cannot be read.
KLog::setLimitProvider(function () {
	$settings = CbSettings::getInstance();
	return array(
		'maxSizeMb' => $settings->get('log_max_size_mb', KLog::DEFAULT_MAX_SIZE_MB),
		'retentionDays' => $settings->get('log_retention_days', KLog::DEFAULT_RETENTION_DAYS),
	);
});

KenedoObserver::triggerEvent('onConfigboxInitialized');

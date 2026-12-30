<?php
defined('CB_VALID_ENTRY') or die();

/*
 * Which files hold the engine on this install. Functions only: helpers/init.php uses them at every start.
 */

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

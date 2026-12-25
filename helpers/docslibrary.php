<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The documentation that ships with the installation, searchable and readable by an AI assistant -
 * the back-office panel and any MCP client alike (cbx_search_docs, cbx_read_doc).
 *
 * WHY THE INSTALLED COPY. The documentation of THIS version is in docs/ of every installation (the
 * packager drops only docs/internal). An assistant answering "how do I set up deal stages" from it
 * answers about the version the store runs, offline, and including what the store's customization
 * added to the guide - which the public documentation server cannot know.
 *
 * COLLECTIONS. A document is named "<collection>/<path inside it>", e.g.
 * "guide/commerce/set-up-deal-stages.md". The admin guide goes through ConfigboxHelpHelper, so a
 * customization's shadowing articles and its "customizations" section are what is read, exactly as
 * the back office's own help panel reads them; the other collections are plain folders under docs/.
 *
 * WHAT IS NEVER READ. docs/internal (Rovexo's own notes - present in a development checkout, absent
 * from every package) is not a collection and cannot be reached: every path is resolved with
 * realpath() and must stay inside its collection's folder.
 *
 * @see ConfigboxHelpHelper the admin guide reader the back office's help panel uses
 */
class ConfigboxDocsLibrary {

	/** Most results a search returns. */
	const MAX_RESULTS = 20;

	/** Characters of a document cbx_read_doc returns per call; longer documents are read in parts. */
	const READ_CHUNK = 40000;

	/** The public documentation website. Its pages are this same documentation, of the newest release. */
	const WEBSITE = 'https://docs.cbx-configurator.com';

	/**
	 * @var array|null Memo of the search index, per process
	 */
	protected static $index = null;

	/**
	 * The collections, in the order they rank when scores tie.
	 *
	 * @return array<string, array{label: string, for: string, dir: string}>
	 */
	public static function getCollections() {

		$docs = KenedoPlatform::p()->getComponentDir('com_configbox').'/docs';

		return array(
			'guide'         => array('label' => 'Admin guide', 'for' => 'How to do things in the back office, step by step, screen by screen. The first place to look for any "how do I" question of an administrator.', 'dir' => ConfigboxHelpHelper::getGuideDir()),
			'features'      => array('label' => 'Features', 'for' => 'What CBX can do and what each feature is for - the value, who it is for and the problem it solves. For "can CBX do X" and "what is new".', 'dir' => $docs.'/features'),
			'functional'    => array('label' => 'Functional reference', 'for' => 'How configuration, rules, calculations and commerce behave, in depth.', 'dir' => $docs.'/functional'),
			'customer-guide' => array('label' => 'Customer guide', 'for' => 'What the store\'s customers and sales partners see and do on the website.', 'dir' => $docs.'/customer-guide'),
			'technical'     => array('label' => 'Technical reference', 'for' => 'How things are built: APIs, the MCP server, webhooks, settings in detail. For developers and for exact behaviour.', 'dir' => $docs.'/technical'),
			'customization' => array('label' => 'Customization guide', 'for' => 'How a developer adapts CBX to a store: templates, custom question types, observers.', 'dir' => $docs.'/customization'),
			'platform'      => array('label' => 'Platform notes', 'for' => 'What differs on Joomla, WordPress and Magento.', 'dir' => $docs.'/platform'),
		);

	}

	/**
	 * A document's page on the documentation website, to give to somebody without access to the back office - a
	 * developer, a coding agent.
	 *
	 * The website's rule (pipeline/lib/routes.mjs of the documentation site): a README is its folder's page, any other
	 * file its name without ".md" and the prefix "com_configbox_".
	 *
	 * @param string $doc "<collection>/<path>.md"
	 * @return string|null Null for an article the store's customization added or replaced: the website does not have it
	 */
	public static function getWebsiteUrl($doc) {

		$file = self::resolveFile((string) $doc);
		$docs = realpath(KenedoPlatform::p()->getComponentDir('com_configbox').'/docs');
		$file = $file ? realpath($file) : false;

		if (!$file || !$docs || strpos($file, $docs.DIRECTORY_SEPARATOR) !== 0) {
			return null;
		}

		$path = str_replace(DIRECTORY_SEPARATOR, '/', substr($file, strlen($docs) + 1));
		$folder = (strpos($path, '/') !== false) ? dirname($path).'/' : '';
		$name = basename($path, '.md');

		if (in_array(strtolower($name), array('readme', 'index'), true)) {
			$name = '';
		}

		return self::WEBSITE.'/docs/'.$folder.preg_replace('/^com_configbox_/', '', $name);

	}

	/**
	 * Searches every collection (or one) for the words of a question.
	 *
	 * Scoring is plain and explainable rather than clever: a word in the title counts most, then in a
	 * heading or the description, then in the path, then each occurrence in the text (capped, so a long
	 * reference page does not win on length alone). Every word of the query that appears anywhere adds
	 * a bonus, so a page about all of the question beats a page about one word of it.
	 *
	 * @param string $query
	 * @param string $collection '' for all
	 * @param int    $limit
	 * @return array{query: string, results: array[]}
	 * @throws KenedoValidationException For an empty query or an unknown collection
	 */
	public static function search($query, $collection = '', $limit = 8) {

		$words = self::getQueryWords($query);

		if (!$words) {
			throw new KenedoValidationException('Give a search query of at least one word of two or more letters.');
		}

		$collections = self::getCollections();

		if ($collection !== '' && !isset($collections[$collection])) {
			throw new KenedoValidationException('There is no documentation collection "'.$collection.'". Collections: '.implode(', ', array_keys($collections)).'.');
		}

		$limit = max(1, min(self::MAX_RESULTS, (int) $limit));
		$ranks = array_flip(array_keys($collections));

		$results = array();

		foreach (self::getIndex() as $entry) {

			if ($collection !== '' && $entry['collection'] !== $collection) {
				continue;
			}

			$score = 0;
			$matched = 0;

			foreach ($words as $word) {

				$hit = false;

				if (strpos($entry['titleLc'], $word) !== false) {
					$score += 10;
					$hit = true;
				}
				if (strpos($entry['headingsLc'], $word) !== false) {
					$score += 5;
					$hit = true;
				}
				if (strpos($entry['descriptionLc'], $word) !== false) {
					$score += 4;
					$hit = true;
				}
				if (strpos($entry['id'], $word) !== false) {
					$score += 3;
					$hit = true;
				}

				$count = substr_count($entry['bodyLc'], $word);

				if ($count) {
					$score += min(8, $count);
					$hit = true;
				}

				if ($hit) {
					$matched++;
				}

			}

			if ($matched === 0) {
				continue;
			}

			// All the words of the question beat some of them, by a margin a single strong word
			// cannot make up for.
			$score += $matched * 6;
			if ($matched === count($words)) {
				$score += 10;
			}

			// The admin guide is what an administrator's question is usually about.
			if ($entry['collection'] === 'guide') {
				$score += 3;
			}

			$results[] = array('entry' => $entry, 'score' => $score, 'rank' => $ranks[$entry['collection']]);

		}

		usort($results, function ($a, $b) {
			if ($a['score'] !== $b['score']) {
				return $b['score'] - $a['score'];
			}
			return $a['rank'] - $b['rank'];
		});

		$out = array();

		foreach (array_slice($results, 0, $limit) as $result) {
			$entry = $result['entry'];
			$out[] = array(
				'doc'         => $entry['id'],
				'collection'  => $entry['collection'],
				'title'       => $entry['title'],
				'description' => $entry['description'],
				'excerpt'     => self::getExcerpt($entry['body'], $words),
				'url'         => self::getWebsiteUrl($entry['id']),
				'score'       => $result['score'],
			);
		}

		return array('query' => (string) $query, 'results' => $out);

	}

	/**
	 * One document as Markdown, in parts for long ones.
	 *
	 * @param string $doc    "<collection>/<path>.md"
	 * @param int    $offset Character offset to read from (from the previous part's nextOffset)
	 * @return array
	 * @throws KenedoNotFoundException
	 */
	public static function read($doc, $offset = 0) {

		$file = self::resolveFile((string) $doc);

		if ($file === null) {
			throw new KenedoNotFoundException('There is no document "'.$doc.'". Names come from cbx_search_docs or cbx_list_docs, e.g. "guide/commerce/set-up-deal-stages.md".');
		}

		$md = self::stripFrontMatter((string) file_get_contents($file));
		$length = strlen($md);
		$offset = max(0, min($length, (int) $offset));

		$part = substr($md, $offset, self::READ_CHUNK);

		// End a part at a line break where there is one near the cut, so no line is split in two.
		if ($offset + strlen($part) < $length) {
			$cut = strrpos($part, "\n");
			if ($cut !== false && $cut > self::READ_CHUNK / 2) {
				$part = substr($part, 0, $cut + 1);
			}
		}

		$next = $offset + strlen($part);

		list($collection, $path) = explode('/', $doc, 2);

		$answer = array(
			'doc'        => (string) $doc,
			'collection' => $collection,
			'title'      => self::getTitle($md, $path),
			'url'        => self::getWebsiteUrl((string) $doc),
			'markdown'   => $part,
			'length'     => $length,
			'offset'     => $offset,
			'nextOffset' => ($next < $length) ? $next : null,
			'links'      => 'Relative links in the text name other documents of the same collection, relative to this one.',
		);

		// A guide article has a page in the back office's own help, which an administrator can open.
		if ($collection === 'guide') {
			$answer['backOfficeHelpUrl'] = ConfigboxApprovals::getBackOfficeUrl('index.php?option=com_configbox&controller=adminhelp&article='.rawurlencode($path));
		}

		return $answer;

	}

	/**
	 * The table of contents of one collection: every document's name, title and description.
	 *
	 * @param string $collection
	 * @return array
	 * @throws KenedoValidationException
	 */
	public static function listCollection($collection) {

		$collections = self::getCollections();

		if (!isset($collections[$collection])) {
			throw new KenedoValidationException('There is no documentation collection "'.$collection.'". Collections: '.implode(', ', array_keys($collections)).'.');
		}

		$docs = array();

		foreach (self::getIndex() as $entry) {
			if ($entry['collection'] === $collection) {
				$docs[] = array('doc' => $entry['id'], 'title' => $entry['title'], 'description' => $entry['description']);
			}
		}

		return array(
			'collection' => $collection,
			'label'      => $collections[$collection]['label'],
			'for'        => $collections[$collection]['for'],
			'docs'       => $docs,
		);

	}

	/**
	 * The collections with what each is for and how many documents it holds.
	 *
	 * @return array[]
	 */
	public static function describeCollections() {

		$counts = array();
		foreach (self::getIndex() as $entry) {
			$counts[$entry['collection']] = isset($counts[$entry['collection']]) ? $counts[$entry['collection']] + 1 : 1;
		}

		$out = array();
		foreach (self::getCollections() as $key => $collection) {
			$out[] = array('collection' => $key, 'label' => $collection['label'], 'for' => $collection['for'], 'documents' => isset($counts[$key]) ? $counts[$key] : 0);
		}

		return $out;

	}

	/**
	 * Every document, with what search scores on. Built once per process.
	 *
	 * @return array[]
	 */
	protected static function getIndex() {

		if (self::$index !== null) {
			return self::$index;
		}

		$index = array();

		foreach (self::getCollections() as $key => $collection) {
			foreach (self::listFiles($key, $collection['dir']) as $path) {

				$file = self::resolveFile($key.'/'.$path);

				if ($file === null) {
					continue;
				}

				$raw = (string) file_get_contents($file);
				$frontMatter = self::parseFrontMatter($raw);
				$md = self::stripFrontMatter($raw);

				$headings = array();
				if (preg_match_all('/^#{2,4}\s+(.+)$/m', $md, $matches)) {
					$headings = $matches[1];
				}

				$title = self::getTitle($md, $path);
				$description = isset($frontMatter['description']) ? (string) $frontMatter['description'] : '';

				$index[] = array(
					'id'            => $key.'/'.$path,
					'collection'    => $key,
					'title'         => $title,
					'description'   => $description,
					'body'          => $md,
					'titleLc'       => self::lower($title),
					'headingsLc'    => self::lower(implode(' ', $headings)),
					'descriptionLc' => self::lower($description),
					'bodyLc'        => self::lower($md),
				);

			}
		}

		self::$index = $index;

		return $index;

	}

	/**
	 * The Markdown files of one collection, as paths inside it. The guide's come from the help
	 * helper's table of contents, which already merges the customization's articles in.
	 *
	 * @param string $key
	 * @param string $dir
	 * @return string[]
	 */
	protected static function listFiles($key, $dir) {

		if ($key === 'guide') {

			$guide = ConfigboxHelpHelper::getGuideIndex();
			$paths = array();

			if (!empty($guide['readme'])) {
				$paths[] = $guide['readme']['path'];
			}

			foreach ($guide['systems'] as $system) {
				if ($system['readme']) {
					$paths[] = $system['readme']['path'];
				}
				foreach ($system['articles'] as $article) {
					$paths[] = $article['path'];
				}
			}

			return $paths;

		}

		$base = realpath($dir);

		if (!$base) {
			return array();
		}

		$paths = array();
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));

		foreach ($iterator as $file) {

			if (!$file->isFile() || strtolower($file->getExtension()) !== 'md') {
				continue;
			}

			$relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($base) + 1));

			// Authoring notes (_authoring-standard.md and the like) are not documentation.
			if (strpos('/'.$relative, '/_') !== false) {
				continue;
			}

			$paths[] = $relative;

		}

		sort($paths);

		return $paths;

	}

	/**
	 * The file behind a document name, or null when there is none or the name leaves its collection.
	 *
	 * @param string $doc
	 * @return string|null
	 */
	protected static function resolveFile($doc) {

		if (strpos($doc, '/') === false || substr($doc, -3) !== '.md' || strpos($doc, "\0") !== false) {
			return null;
		}

		list($key, $path) = explode('/', $doc, 2);
		$collections = self::getCollections();

		if (!isset($collections[$key]) || $path === '' || strpos($path, '..') !== false) {
			return null;
		}

		// The guide is read the way the help panel reads it: a customization's article wins.
		if ($key === 'guide') {
			$info = ConfigboxHelpHelper::getArticleInfo($path);
			return $info ? ConfigboxHelpHelper::getArticleFilePath($path) : null;
		}

		$base = realpath($collections[$key]['dir']);
		$file = realpath($collections[$key]['dir'].'/'.$path);

		if (!$base || !$file || strpos($file, $base.DIRECTORY_SEPARATOR) !== 0 || !is_file($file)) {
			return null;
		}

		return $file;

	}

	/**
	 * @param string $query
	 * @return string[] Lower-cased words, two letters or more, without the commonest English fillers
	 */
	protected static function getQueryWords($query) {

		$stop = array('the', 'and', 'for', 'how', 'can', 'what', 'does', 'with', 'into', 'from', 'that', 'this', 'are', 'is', 'do', 'to', 'of', 'in', 'on', 'an', 'or', 'it', 'my', 'we', 'be', 'by', 'at', 'as', 'set', 'up');

		$words = preg_split('/[^\p{L}\p{N}_-]+/u', self::lower((string) $query), -1, PREG_SPLIT_NO_EMPTY);
		$out = array();

		foreach ($words as $word) {
			if (strlen($word) >= 2 && !in_array($word, $stop, true)) {
				$out[$word] = true;
			}
		}

		// A question made only of fillers ("how do I set up") is still a question about them.
		if (!$out) {
			foreach ($words as $word) {
				if (strlen($word) >= 2) {
					$out[$word] = true;
				}
			}
		}

		return array_slice(array_keys($out), 0, 12);

	}

	/**
	 * A line or two around the first place the query's words appear.
	 *
	 * @param string   $body
	 * @param string[] $words
	 * @return string
	 */
	protected static function getExcerpt($body, array $words) {

		$lower = self::lower($body);
		$at = false;

		foreach ($words as $word) {
			$found = strpos($lower, $word);
			if ($found !== false && ($at === false || $found < $at)) {
				$at = $found;
			}
		}

		if ($at === false) {
			$at = 0;
		}

		$start = max(0, $at - 120);
		$excerpt = substr($body, $start, 320);
		$excerpt = trim(preg_replace('/\s+/', ' ', $excerpt));

		// substr() counts bytes; never hand back half a character.
		if (function_exists('mb_convert_encoding')) {
			$excerpt = mb_convert_encoding($excerpt, 'UTF-8', 'UTF-8');
		}

		return ($start > 0 ? '… ' : '').$excerpt.' …';

	}

	/**
	 * @param string $md
	 * @param string $path
	 * @return string
	 */
	protected static function getTitle($md, $path) {

		if (preg_match('/^#\s+(.+)$/m', $md, $matches)) {
			return trim($matches[1]);
		}

		return basename($path, '.md');

	}

	/**
	 * @param string $md
	 * @return array<string, string>
	 */
	protected static function parseFrontMatter($md) {

		$out = array();

		if (!preg_match('/^---\s*\n(.*?)\n---\s*\n/s', $md, $matches)) {
			return $out;
		}

		foreach (explode("\n", $matches[1]) as $line) {
			if (preg_match('/^([a-z_]+):\s*(.*)$/i', $line, $pair)) {
				$out[$pair[1]] = trim($pair[2], " \t\"'");
			}
		}

		return $out;

	}

	/**
	 * @param string $md
	 * @return string
	 */
	protected static function stripFrontMatter($md) {
		return (string) preg_replace('/^---\s*\n.*?\n---\s*\n/s', '', $md, 1);
	}

	/**
	 * @param string $text
	 * @return string
	 */
	protected static function lower($text) {
		return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
	}

}

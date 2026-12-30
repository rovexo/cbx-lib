<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use ConfigboxAssistantApp;
use ConfigboxBackOfficeAccounts;
use ConfigboxHelpHelper;
use KenedoLanguageHelper;
use KenedoObserver;
use KenedoPlatform;
use KLink;
use KRequest;
use Rovexo\CbxCore\Catalog\Translation\FixedWords;
use Rovexo\CbxCore\Catalog\Translation\LanguageOverview;
use Rovexo\CbxCore\Catalog\Translation\LanguageSwitch;
use Rovexo\CbxCore\Catalog\Translation\Preview\PreviewPlaces;
use Rovexo\CbxCore\Catalog\Translation\Preview\PreviewSession;
use Rovexo\CbxCore\Catalog\Translation\Review\ReviewList;
use Rovexo\CbxCore\Catalog\Translation\Review\ReviewText;
use Rovexo\CbxCore\Catalog\Translation\TranslationGroups;
use Rovexo\CbxCore\Catalog\Translation\TranslationModel;
use Rovexo\CbxCore\Catalog\Translation\TranslationPlan;
use Rovexo\CbxCore\Catalog\Translation\TranslationPlans;
use Rovexo\CbxCore\Catalog\Translation\TranslationQueue;
use Rovexo\CbxCore\Catalog\Translation\TranslationRecords;
use Rovexo\CbxCore\Catalog\Translation\WebAddresses;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\ScheduledJobs\JobRuns;
use Rovexo\CbxCore\Store\ScheduledJobs\ScheduledJobs;

/**
 * The screens of "Languages". Each is a part of its own: list, add (kinds, sample), progress and agent
 * (progressstatus), review (reviewtext), switchon, words; and tabs, billed (who pays for a translation by CBX).
 *
 * Event: onConfigboxLanguagesTabs(&$tabs)   screen or address => title; a store adds a screen of its own
 * JS: configbox/languages.
 */
#[LegacyName('ConfigboxViewAdminlanguages')]
class LanguagesView extends KenedoView
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'adminlanguages';

    public const SCREENS = ['list', 'add', 'progress', 'agent', 'review', 'switchon', 'words'];

    protected const PAGE = 20;

    /** About what the AI provider counts per character of the source, with the rules and what helps to understand it */
    protected const TOKENS_PER_CHARACTER = 2.2;

    public $component = 'com_configbox';

    public $controllerName = 'adminlanguages';

    /** @var string One of SCREENS */
    public string $screen = 'list';

    /** @var array<string, array{tag: string, name: string, isMain: bool, isLive: bool, hasPlan: bool, plan: TranslationPlan, counts: array<string, int>}> */
    public array $languages = [];

    /** @var array{tag: string, name: string, isMain: bool, isLive: bool, hasPlan: bool, plan: TranslationPlan, counts: array<string, int>}|null The screen's language */
    public ?array $language = null;

    /** @var array<string, int> The counts of the screen's language */
    public array $counts = [];

    public ?TranslationPlan $plan = null;

    /** @var string "Anthropic · Claude Sonnet 5" */
    public string $modelName = '';

    public bool $modelIsUsable = false;

    public string $urlModel = '';

    /** @var bool Whether the server runs the job, so that work goes on without the page */
    public bool $runsByItself = false;

    public string $urlJobs = '';

    /** @var array<string, string> Tag => name: for a new language - part 'add' */
    public array $addable = [];

    /** @var array<string, string> Tag => name: to translate from - part 'add' */
    public array $sources = [];

    /** @var array<string, string> Tag => name: those the website lacks - part 'add' */
    public array $notInWebsite = [];

    /** @var list<array{group: string, title: string, about: string, count: int, characters: int, isChosen: bool}> - part 'kinds' */
    public array $kinds = [];

    /** @var list<array{title: string, done: int, total: int, state: string}> state: done, working or waiting - part 'progressstatus' */
    public array $rows = [];

    public int $percent = 0;

    /** @var string finished, working, paused or waiting - part 'progressstatus' */
    public string $state = '';

    /** @var string "3 minutes ago", '' for never - part 'progressstatus' */
    public string $lastWorked = '';

    public bool $agentIsQuiet = false;

    /** @var bool Whether customers see the language - part 'progressstatus' */
    public bool $isLive = false;

    /** @var string What the administrator sends to their agent - part 'agent' */
    public string $agentMessage = '';

    /** @var list<string> Names of the connected apps - part 'agent' */
    public array $agents = [];

    public bool $mayConnect = false;

    public string $connectPrompt = '';

    public string $connectCommand = '';

    /** @var array{show: string, group: string, productId: int, search: string, start: int} - part 'review' */
    public array $choice = ['show' => TranslationRecords::LIST_LOOK, 'group' => '', 'productId' => 0, 'search' => '', 'start' => 0];

    /** @var array<string, string> - part 'review' */
    public array $shows = [];

    /** @var array<string, string> - part 'review' */
    public array $groups = [];

    /** @var array<int, string> - part 'review' */
    public array $products = [];

    /** @var list<ReviewText> - part 'review' */
    public array $texts = [];

    public int $total = 0;

    /** @var ReviewText|null The one the part 'reviewtext' shows */
    public ?ReviewText $text = null;

    /** @var list<array{isDone: bool, title: string, about: string, url: string, action: string, opensShop: bool}> - part 'switchon' */
    public array $checks = [];

    public bool $canSwitchOn = true;

    public bool $hasPreview = false;

    /** @var array<string, array{stays: bool, translations: array<string, string>}> - part 'words' */
    public array $words = [];

    public function getDefaultModel()
    {
        return null;
    }

    /**
     * @return string
     */
    public function getPageTitle()
    {
        return KText::_('CBX_TRANSLATE_LANGUAGES', 'Languages');
    }

    /**
     * @return array<mixed>
     */
    public function getStyleSheetUrls()
    {
        $urls = parent::getStyleSheetUrls();
        $urls[] = KenedoPlatform::p()->getUrlAssets() . '/css/languages.css';

        return $urls;
    }

    /**
     * @return array<mixed>
     */
    public function getJsInitCallsOnce()
    {
        $calls = parent::getJsInitCallsOnce();
        $calls[] = 'configbox/languages::initOnce';

        return $calls;
    }

    /**
     * @return array<mixed>
     */
    public function getJsInitCallsEach()
    {
        $calls = parent::getJsInitCallsEach();
        $calls[] = 'configbox/languages::initEach';

        return $calls;
    }

    public function prepareTemplateVars(): void
    {
        $this->languages = Cbx::get(LanguageOverview::class)->getAll();
        $screen = (string) KRequest::getKeyword('screen', 'list');
        $this->language = $this->languages[(string) KRequest::getString('language', '')] ?? null;

        // A screen about one language, and there is none: the list
        $isAboutOne = !\in_array($screen, ['list', 'add', 'words'], true);
        $this->screen = (\in_array($screen, self::SCREENS, true) && !($isAboutOne && ($this->language === null || $this->language['isMain']))) ? $screen : 'list';
        $this->prepareModel();

        if ($this->language !== null) {
            $this->plan = $this->language['plan'];
            $this->counts = $this->language['counts'];
        }

        match ($this->screen) {
            'list' => null,
            'add' => $this->prepareAdd(),
            'progress' => $this->prepareProgress($this->plan ?? throw new \LogicException('No language')),
            'agent' => $this->prepareAgent($this->plan ?? throw new \LogicException('No language')),
            'review' => $this->prepareReview($this->plan ?? throw new \LogicException('No language')),
            'switchon' => $this->prepareSwitchOn($this->plan ?? throw new \LogicException('No language')),
            default => $this->words = Cbx::get(FixedWords::class)->getAll(),
        };
    }

    public function getUrl(string $screen = 'list', string $languageTag = '', string $more = ''): string
    {
        return (string) KLink::getRoute(
            'index.php?option=com_configbox&controller=adminlanguages' . (($screen === 'list') ? '' : '&screen=' . $screen) . (($languageTag === '') ? '' : '&language=' . $languageTag) . $more,
            false
        );
    }

    /**
     * @return array<string, string> By screen
     */
    protected function getTabTitles(): array
    {
        return ['list' => KText::_('CBX_TRANSLATE_LANGUAGES', 'Languages'), 'words' => KText::_('CBX_TRANSLATE_YOUR_WORDS', 'Your words')];
    }

    /**
     * @return array<string, array{title: string, isCurrent: bool}> By address
     */
    public function getTabs(): array
    {
        $titles = $this->getTabTitles();
        KenedoObserver::triggerEvent('onConfigboxLanguagesTabs', [&$titles]);
        $tabs = [];

        foreach ($titles as $screen => $title) {
            $isOwn = \in_array($screen, self::SCREENS, true);
            $tabs[$isOwn ? $this->getUrl($screen) : $screen] = ['title' => $title, 'isCurrent' => $screen === $this->screen];
        }

        return $tabs;
    }

    /**
     * @return array<string, string> For the script
     */
    public function getScriptTexts(): array
    {
        return [
            'failed' => KText::_('CBX_TRANSLATE_REQUEST_FAILED', 'That did not work. Please try again.'),
            'copied' => KText::_('CBX_TRANSLATE_COPIED', 'Copied'),
            'chooseLanguage' => KText::_('CBX_TRANSLATE_CHOOSE_LANGUAGE', 'Please choose the new language.'),
            'saved' => KText::_('CBX_TRANSLATE_SAVED', 'Saved'),
            'linkAddress' => KText::_('CBX_TRANSLATE_LINK_ADDRESS', 'Address of the link'),
        ];
    }

    public function formatNumber(int $number): string
    {
        return \number_format($number, 0, '', KText::_('DIGIT_GROUPING_SYMBOL', ','));
    }

    /**
     * @return string "1,312 of 2,908"
     */
    public function formatShare(int $part, int $total): string
    {
        return \sprintf(KText::_('CBX_TRANSLATE_N_OF_N', '%1$s of %2$s'), $this->formatNumber($part), $this->formatNumber($total));
    }

    /**
     * @param array<string, int> $counts
     */
    public function getTranslatedCount(array $counts): int
    {
        // A person's own texts are among them
        return $counts['done'] ?? 0;
    }

    /**
     * @param array<string, int> $counts
     */
    public function getLookCount(array $counts): int
    {
        return ($counts['notes'] ?? 0) + ($counts['failed'] ?? 0);
    }

    protected function prepareModel(): void
    {
        $model = Cbx::get(TranslationModel::class);
        $this->modelName = $model->getName();
        $this->modelIsUsable = $model->isUsable();
        $this->urlModel = $model->getSettingsUrl();
        $this->hasPreview = Cbx::get(PreviewSession::class)->isOffered();
        $this->urlJobs = (string) ConfigboxHelpHelper::getHelpUrl(ScheduledJobs::HELP_ARTICLE, false);
        $last = Cbx::get(JobRuns::class)->getLast(ScheduledJobs::TRANSLATION);
        $started = $last['started_at'] ?? 0;
        $this->runsByItself = \is_numeric($started) && (int) $started > \time() - 3600;
    }

    protected function prepareAdd(): void
    {
        $overview = Cbx::get(LanguageOverview::class);
        $this->addable = $overview->getAddable();
        $switch = Cbx::get(LanguageSwitch::class);

        foreach ((array) KenedoLanguageHelper::getActiveLanguageTags() as $tag) {
            $this->sources[(string) $tag] = $overview->getName((string) $tag);
        }

        foreach ($this->addable as $tag => $name) {
            if (!$switch->isInWebsite($tag)) {
                $this->notInWebsite[$tag] = $name;
            }
        }

        // The settings of a language that is there already are the same form
        if ($this->language !== null && !$this->language['isMain']) {
            $this->addable = [$this->language['tag'] => $this->language['name']] + $this->addable;
            unset($this->sources[$this->language['tag']]);
        } else {
            $this->language = null;
            $this->plan = new TranslationPlan('', $overview->getMainTag(), Cbx::get(TranslationGroups::class)->getDefault());
        }

        $this->prepareKinds($this->plan ?? throw new \LogicException('No plan'));
        $this->mayConnect = (bool) ConfigboxAssistantApp::isAllowed();
    }

    /**
     * All kinds with what there is to translate, whether they are chosen or not.
     */
    public function prepareKinds(TranslationPlan $plan): void
    {
        $about = [
            TranslationGroups::PRODUCTS => KText::_('CBX_TRANSLATE_ABOUT_PRODUCTS', 'Names, descriptions, details, picture captions'),
            TranslationGroups::QUESTIONS => KText::_('CBX_TRANSLATE_ABOUT_QUESTIONS', 'Names, help texts, units'),
            TranslationGroups::ANSWERS => KText::_('CBX_TRANSLATE_ABOUT_ANSWERS', 'Names and descriptions'),
            TranslationGroups::LISTS => KText::_('CBX_TRANSLATE_ABOUT_LISTS', 'Names and descriptions'),
            TranslationGroups::EMAILS => KText::_('CBX_TRANSLATE_ABOUT_EMAILS', 'Subjects and texts of the messages your shop sends'),
            TranslationGroups::CHECKOUT => KText::_('CBX_TRANSLATE_ABOUT_CHECKOUT', 'Payment and delivery methods, salutations'),
            TranslationGroups::OWN => KText::_('CBX_TRANSLATE_ABOUT_OWN', 'Text fields your shop has added'),
            TranslationGroups::ADDRESSES => KText::_('CBX_TRANSLATE_ABOUT_ADDRESSES', 'Made from the translated names'),
            TranslationGroups::LEGAL => KText::_('CBX_TRANSLATE_ABOUT_LEGAL', 'Terms, privacy, withdrawal. A draft only: have a lawyer check it.'),
        ];
        $titles = Cbx::get(TranslationGroups::class)->getAll();
        $counts = Cbx::get(TranslationQueue::class)->count($plan->with(groups: \array_keys($titles)));

        foreach ($titles as $group => $title) {
            // A store without extensions of its own is not asked about them
            if (($counts[$group]['total'] ?? 0) === 0 && $group !== TranslationGroups::ADDRESSES) {
                continue;
            }

            $this->kinds[] = [
                'group' => $group, 'title' => $title, 'about' => $about[$group] ?? '', 'count' => $counts[$group]['open'] ?? 0, 'characters' => $counts[$group]['characters'] ?? 0,
                'isChosen' => \in_array($group, $plan->groups, true),
            ];
        }
    }

    public function getTokensPerCharacter(): float
    {
        return static::TOKENS_PER_CHARACTER;
    }

    public function prepareProgress(TranslationPlan $plan): void
    {
        $this->prepareModel();
        $overview = Cbx::get(LanguageOverview::class);
        $this->plan = $plan;
        $byGroup = Cbx::get(TranslationQueue::class)->count($plan);
        $this->counts = $overview->sum($byGroup);
        $this->isLive = Cbx::get(LanguageSwitch::class)->isLive($plan->to);
        $isWorking = $plan->status === TranslationPlan::RUNNING;
        $hasStarted = false;

        foreach (Cbx::get(TranslationGroups::class)->getAll() as $group => $title) {
            if (!isset($byGroup[$group])) {
                continue;
            }

            $count = $byGroup[$group];
            $isDone = $count['open'] === 0;
            $this->rows[] = [
                'title' => $title, 'done' => $count['total'] - $count['open'], 'total' => $count['total'],
                'state' => $isDone ? 'done' : (($isWorking && !$hasStarted) ? 'working' : 'waiting'),
            ];
            $hasStarted = $hasStarted || !$isDone;
        }

        $this->percent = ($this->counts['total'] === 0) ? 100 : (int) \floor(($this->counts['total'] - $this->counts['open']) * 100 / $this->counts['total']);
        $worked = Cbx::get(TranslationPlans::class)->getLastWorked($plan->to);
        $seconds = ($worked === '') ? 0 : \max(0, \time() - (int) \strtotime($worked . ' UTC'));
        $this->lastWorked = ($worked === '') ? '' : $this->formatAge($seconds);
        $this->agentIsQuiet = $worked !== '' && $seconds > 900;
        $this->state = match (true) {
            $this->counts['open'] === 0 => 'finished',
            $plan->status === TranslationPlan::PAUSED => 'paused',
            $plan->translator === TranslationPlan::BY_AGENT && $worked === '' => 'waiting',
            default => 'working',
        };
        $this->agentMessage = $this->getAgentMessage($plan);
    }

    /**
     * @return string What the administrator sends to their own agent
     */
    public function getAgentMessage(TranslationPlan $plan): string
    {
        // English is what every agent and every tool name is in; the administrator's language works as well
        if ($this->counts['again'] > 0 && $this->counts['again'] === $this->counts['open']) {
            return \sprintf(
                KText::_('CBX_TRANSLATE_MESSAGE_AGAIN', 'Translate the texts I sent back in %1$s (%2$s) again. Use the CBX tools and begin with cbx_translation_status.'),
                Cbx::get(LanguageOverview::class)->getName($plan->to),
                $plan->to
            );
        }

        return \sprintf(
            KText::_('CBX_TRANSLATE_MESSAGE', 'Translate my store into %1$s (%2$s). Use the CBX tools, begin with cbx_translation_status, and go on until every text is done.'),
            Cbx::get(LanguageOverview::class)->getName($plan->to),
            $plan->to
        );
    }

    protected function prepareAgent(TranslationPlan $plan): void
    {
        $this->prepareProgress($plan);
        $userId = (int) ConfigboxBackOfficeAccounts::getCurrentUserId();
        $this->mayConnect = (bool) ConfigboxAssistantApp::mayConnect($userId);

        if ($this->mayConnect) {
            $this->connectPrompt = (string) ConfigboxAssistantApp::getConnectPrompt();
            $this->connectCommand = (string) ConfigboxAssistantApp::getConnectCommand();
        }

        foreach ((array) ConfigboxAssistantApp::getAllConnections() as $connection) {
            if (\is_object($connection) && !empty($connection->is_working)) {
                $this->agents[] = \is_string($connection->client_name ?? null) ? $connection->client_name : '';
            }
        }

        $this->agents = \array_values(\array_unique($this->agents));
    }

    protected function prepareReview(TranslationPlan $plan): void
    {
        $look = $this->getLookCount($this->counts);
        $this->choice = [
            'show' => (string) KRequest::getKeyword('show', ($look > 0) ? TranslationRecords::LIST_LOOK : TranslationRecords::LIST_UNAPPROVED),
            'group' => (string) KRequest::getKeyword('group', ''),
            'productId' => (int) KRequest::getInt('productId', 0),
            'search' => \trim((string) KRequest::getString('search', '')),
            'start' => \max(0, (int) KRequest::getInt('start', 0)),
        ];
        $unapproved = \max(0, $this->getTranslatedCount($this->counts) - $this->counts['approved']);
        $label = fn (string $text, int $count): string => $text . ' (' . $this->formatNumber($count) . ')';
        $this->shows = [
            TranslationRecords::LIST_LOOK => $label(KText::_('CBX_TRANSLATE_SHOW_LOOK', 'Worth a look'), $look),
            TranslationRecords::LIST_UNAPPROVED => $label(KText::_('CBX_TRANSLATE_SHOW_UNAPPROVED', 'Not approved yet'), $unapproved),
            TranslationRecords::LIST_AGAIN => $label(KText::_('CBX_TRANSLATE_SHOW_AGAIN', 'To be translated again'), $this->counts['again']),
            TranslationRecords::LIST_CHANGED => KText::_('CBX_TRANSLATE_SHOW_CHANGED', 'The original changed later'),
            TranslationRecords::LIST_MISSING => KText::_('CBX_TRANSLATE_SHOW_MISSING', 'Not translated'),
            TranslationRecords::LIST_ALL => $label(KText::_('CBX_TRANSLATE_SHOW_ALL', 'All texts'), $this->counts['total']),
        ];
        $this->groups = \array_diff_key(\array_intersect_key(Cbx::get(TranslationGroups::class)->getAll(), \array_flip($plan->groups)), [TranslationGroups::ADDRESSES => 1]);
        $this->products = Cbx::get(PreviewPlaces::class)->getTitles($plan);
        $found = Cbx::get(ReviewList::class)->find($plan, $this->choice['show'], $this->choice['group'], $this->choice['productId'], $this->choice['search'], static::PAGE, $this->choice['start']);
        $this->texts = $found['texts'];
        $this->total = $found['total'];
    }

    /**
     * @return string The list as it is filtered, from another text on
     */
    public function getPageUrl(int $start): string
    {
        return $this->getUrl('review', $this->plan->to ?? '', '&' . \http_build_query(['start' => $start] + $this->choice));
    }

    public function getPageSize(): int
    {
        return static::PAGE;
    }

    protected function prepareSwitchOn(TranslationPlan $plan): void
    {
        $switch = Cbx::get(LanguageSwitch::class);
        $done = $this->counts['total'] - $this->counts['open'] - $this->counts['failed'];
        $look = $this->getLookCount($this->counts);
        $legal = Cbx::get(TranslationQueue::class)->count($plan->with(groups: [TranslationGroups::LEGAL]))[TranslationGroups::LEGAL] ?? null;
        $this->canSwitchOn = $switch->isInWebsite($plan->to);
        $name = $this->language['name'] ?? $plan->to;
        $source = Cbx::get(LanguageOverview::class)->getName($plan->from);
        $check = static fn (bool $isDone, string $title, string $about, string $url = '', string $action = '', bool $opensShop = false): array => \compact('isDone', 'title', 'about', 'url', 'action', 'opensShop');

        $this->checks = [
            $check(
                $done >= $this->counts['total'],
                ($done >= $this->counts['total']) ? KText::_('CBX_TRANSLATE_CHECK_TRANSLATED', 'The catalogue is translated') : KText::_('CBX_TRANSLATE_CHECK_UNTRANSLATED', 'Some texts are not translated'),
                \sprintf(KText::_('CBX_TRANSLATE_N_OF_N_TEXTS', '%1$s of %2$s texts'), $this->formatNumber($done), $this->formatNumber($this->counts['total'])),
                ($done >= $this->counts['total']) ? '' : $this->getUrl(($plan->translator === TranslationPlan::BY_AGENT) ? 'agent' : 'progress', $plan->to),
                KText::_('CBX_TRANSLATE_SHOW_PROGRESS', 'Show progress')
            ),
            $check(
                $this->canSwitchOn,
                \sprintf($this->canSwitchOn ? KText::_('CBX_TRANSLATE_CHECK_IN_WEBSITE', 'Your website has %s') : KText::_('CBX_TRANSLATE_CHECK_NOT_IN_WEBSITE', 'Your website does not have %s yet'), $name),
                $this->canSwitchOn ? KText::_('CBX_TRANSLATE_CHECK_MENU', 'Its menu and home page in that language are yours to make there') : KText::_('CBX_TRANSLATE_CHECK_INSTALL', 'Install the language in your website first, then come back')
            ),
            $check(
                $this->counts['approved'] >= $this->getTranslatedCount($this->counts),
                \sprintf(KText::_('CBX_TRANSLATE_CHECK_APPROVED', '%1$s of %2$s texts are approved'), $this->formatNumber($this->counts['approved']), $this->formatNumber($this->counts['total'])),
                KText::_('CBX_TRANSLATE_CHECK_APPROVED_HINT', 'You do not have to approve them all'),
                $this->hasPreview ? '#' : $this->getUrl('review', $plan->to, '&show=' . TranslationRecords::LIST_UNAPPROVED),
                $this->hasPreview ? KText::_('CBX_TRANSLATE_IN_SHOP', 'Check it in your shop') : KText::_('CBX_TRANSLATE_CHECK_TEXTS', 'Check the texts'),
                $this->hasPreview
            ),
        ];

        if ($look > 0) {
            $this->checks[] = $check(
                false,
                \sprintf(KText::_('CBX_TRANSLATE_CHECK_LOOK', '%s texts worth a look are still open'), $this->formatNumber($look)),
                KText::_('CBX_TRANSLATE_CHECK_LOOK_HINT', 'You can check them later'),
                $this->getUrl('review', $plan->to, '&show=' . TranslationRecords::LIST_LOOK),
                KText::_('CBX_TRANSLATE_CHECK_TEXTS', 'Check the texts')
            );
        }

        if ($legal !== null && $legal['open'] > 0) {
            $this->checks[] = $check(
                false,
                \sprintf(KText::_('CBX_TRANSLATE_CHECK_LEGAL', 'The legal texts are not in %s'), $name),
                \sprintf(KText::_('CBX_TRANSLATE_CHECK_LEGAL_HINT', 'Customers see them in %s'), $source),
                (string) KLink::getRoute('index.php?option=com_configbox&controller=adminshopdata', false),
                KText::_('CBX_TRANSLATE_OPEN_STORE_INFORMATION', 'Open Store Information')
            );
        }

        if (!$switch->hasInterfaceTexts($plan->to)) {
            $this->checks[] = $check(
                false,
                \sprintf(KText::_('CBX_TRANSLATE_CHECK_INTERFACE', 'Buttons and messages of the shop are not in %s'), $name),
                KText::_('CBX_TRANSLATE_CHECK_INTERFACE_HINT', 'CBX does not come with this language. They stay English.')
            );
        }

        if (\in_array(TranslationGroups::ADDRESSES, $plan->groups, true) && Cbx::get(WebAddresses::class)->countMissing($plan->to) > 0) {
            Cbx::get(WebAddresses::class)->fill($plan->to);
        }
    }

    protected function formatAge(int $seconds): string
    {
        return match (true) {
            $seconds < 90 => \sprintf(KText::_('CBX_TRANSLATE_SECONDS_AGO', '%s seconds ago'), $seconds),
            $seconds < 5400 => \sprintf(KText::_('CBX_TRANSLATE_MINUTES_AGO', '%s minutes ago'), (int) \round($seconds / 60)),
            $seconds < 129600 => \sprintf(KText::_('CBX_TRANSLATE_HOURS_AGO', '%s hours ago'), (int) \round($seconds / 3600)),
            default => \sprintf(KText::_('CBX_TRANSLATE_DAYS_AGO', '%s days ago'), (int) \round($seconds / 86400)),
        };
    }
}

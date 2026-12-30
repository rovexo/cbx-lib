<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation\Agent;

use ConfigboxApiTokenHelper;
use ConfigboxBackOfficePermissions;
use ConfigboxMcpBackOfficeHelper;
use ConfigboxMcpHelper;
use KenedoLanguageHelper;
use Rovexo\CbxCore\Api\Tokens\TokenScopes;
use Rovexo\CbxCore\Catalog\Translation\FixedWords;
use Rovexo\CbxCore\Catalog\Translation\LanguageSwitch;
use Rovexo\CbxCore\Catalog\Translation\TranslationGroups;
use Rovexo\CbxCore\Catalog\Translation\TranslationModel;
use Rovexo\CbxCore\Catalog\Translation\TranslationPlan;
use Rovexo\CbxCore\Catalog\Translation\TranslationPlans;
use Rovexo\CbxCore\Catalog\Translation\TranslationQueue;
use Rovexo\CbxCore\Catalog\Translation\TranslationRecords;
use Rovexo\CbxCore\Catalog\Translation\WebAddresses;
use Rovexo\CbxCore\Framework\Errors\ValidationException;

/**
 * The MCP tools for translating the catalogue with an agent of the store (Claude on a subscription, say): the
 * administrator prepares a language in the back office or has the agent do it, says "translate my catalogue", and
 * the tools lead the agent through. Handing in a portion brings the next one, so there is one call per portion.
 *
 * Part of the catalogue of ConfigboxMcpBackOfficeHelper::getTools(). A connection gets the texts of the areas it may
 * write (products with catalog:manage, e-mails and checkout with settings:manage).
 */
class TranslationTools
{
    public function __construct(
        protected TranslationPlans $plans,
        protected TranslationQueue $queue,
        protected TranslationRecords $records,
        protected TranslationGroups $groups,
        protected FixedWords $words,
        protected LanguageSwitch $switch,
        protected WebAddresses $addresses,
        protected AgentWork $work,
        protected TranslationModel $model
    ) {
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getTools(): array
    {
        $read = ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
        $write = ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
        $language = ['type' => 'string', 'description' => 'Language tag, e.g. "fr-FR".'];

        // One of them: whoever writes neither the catalogue nor the store's own texts has nothing to translate
        $translate = [
            ConfigboxApiTokenHelper::scope(TokenScopes::AREA_CATALOG, TokenScopes::LEVEL_MANAGE),
            ConfigboxApiTokenHelper::scope(TokenScopes::AREA_SETTINGS, TokenScopes::LEVEL_MANAGE),
        ];
        $see = [ConfigboxApiTokenHelper::scope(TokenScopes::AREA_CATALOG, TokenScopes::LEVEL_VIEW), $translate[1]];

        return [
            'cbx_translation_status' => [
                'description' => 'Translating the catalogue into another language - START HERE when asked to translate the store, add a language or bring translations up to date. Says which languages the store has, which are being translated and how many texts wait, and what to do next. Read-only.',
                'parameters' => ['language' => ['type' => 'string', 'description' => 'One language in detail, by kind of text. Omit for all.']],
                'required' => [],
                'scope' => $see,
                'annotations' => $read,
                'run' => $this->runStatus(...),
            ],
            'cbx_translation_setup' => [
                'description' => 'Prepare a language for translation, or change what was set. Creates nothing visible: customers see the language only after cbx_translation_switch. If the administrator prepared it in the back office already, do not call this - go on with cbx_translation_next. Settings you leave out keep their value or get a sensible one.',
                'parameters' => [
                    'language' => $language,
                    'from' => ['type' => 'string', 'description' => 'The language to translate from. Default: the main language. Texts that exist in another language only are taken from there.'],
                    'kinds' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => \array_keys($this->groups->getAll())], 'description' => 'Kinds of texts. Default: all but "legal", which a lawyer should see. "own": fields of the store\'s own extensions; "addresses" are made from the titles.'],
                    'formal' => ['type' => 'boolean', 'description' => 'Address customers formally. Default true.'],
                    'about' => ['type' => 'string', 'description' => 'What the shop sells and to whom, in a sentence or two: it settles the tone and the terms.'],
                    'fixed_terms' => ['type' => 'object', 'additionalProperties' => ['type' => 'string'], 'description' => 'Terms with their fixed translation into this language. A name that stays as it is in every language has itself: {"Fjordholm": "Fjordholm"}.'],
                    'translator' => ['type' => 'string', 'enum' => [TranslationPlan::BY_AGENT, TranslationPlan::BY_CBX], 'description' => '"agent" (default): you translate, at no cost for the store. "cbx": the store\'s own AI model does it, which costs its tokens - only when the administrator asks for that.'],
                ],
                'required' => ['language'],
                'scope' => $translate,
                'annotations' => $write,
                'run' => $this->runSetup(...),
            ],
            'cbx_translation_next' => [
                'description' => 'Get the first portion of texts to translate, with the rules. Translate them yourself and hand them in with cbx_translation_submit, which brings the next portion: this tool is needed once per session (and once per helper, when several work at the same time - each gets texts of its own). Texts are reserved for 10 minutes; what is not handed in by then is given out again, so a session can stop at any time.',
                'parameters' => [
                    'language' => $language,
                    'size' => ['type' => 'integer', 'minimum' => 500, 'maximum' => AgentWork::MOST_CHARACTERS, 'description' => 'Characters of source text per portion. Default ' . AgentWork::CHARACTERS . '.'],
                ],
                'required' => ['language'],
                'scope' => $translate,
                'annotations' => ['idempotentHint' => false] + $write,
                'run' => $this->runNext(...),
            ],
            'cbx_translation_submit' => [
                'description' => 'Hand in translations; the answer has the next portion. Go on until it says `finished`. What comes back under `fix` is sent again with the next call, together with the new texts. Also corrects a translation made before (ids from cbx_translation_review). Texts a person wrote are never replaced.',
                'parameters' => [
                    'language' => $language,
                    'translations' => ['type' => 'object', 'additionalProperties' => ['type' => 'string'], 'description' => 'Id => translation, for all ids of the portion: {"5:12": "Blanc", "11:7.1": "..."}. All pieces of one text (11:7.1, 11:7.2) in one call.'],
                    'notes' => ['type' => 'object', 'additionalProperties' => ['type' => 'string'], 'description' => 'Id => what a person should look at. Only where the meaning was unclear.'],
                    'more' => ['type' => 'boolean', 'description' => 'Whether to get the next portion. Default true.'],
                    'size' => ['type' => 'integer', 'minimum' => 500, 'maximum' => AgentWork::MOST_CHARACTERS, 'description' => 'As for cbx_translation_next.'],
                ],
                'required' => ['language', 'translations'],
                'scope' => $translate,
                'annotations' => $write,
                'run' => $this->runSubmit(...),
            ],
            'cbx_translation_review' => [
                'description' => 'The translations a person should look at: with a note, or left out because they were refused. Go through them with the administrator; correct with cbx_translation_submit, and pass the ids that are good as `accept`. `retry` gives the refused ones out again.',
                'parameters' => [
                    'language' => $language,
                    'accept' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Ids of translations that are good as they are: they count as approved.'],
                    'retry' => ['type' => 'boolean', 'description' => 'Try the refused texts again.'],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'Default 30.'],
                    'offset' => ['type' => 'integer', 'minimum' => 0],
                ],
                'required' => ['language'],
                'scope' => $translate,
                'annotations' => $write,
                'run' => $this->runReview(...),
            ],
            'cbx_translation_switch' => [
                'description' => 'Show a language to customers, or take it out again (its texts stay). Customers see it at once: only on the administrator\'s explicit yes, after you told them what is still open (cbx_translation_status).',
                'parameters' => ['language' => $language, 'live' => ['type' => 'boolean', 'description' => 'true: customers can choose it. false: it is hidden.']],
                'required' => ['language', 'live'],
                'scope' => ConfigboxApiTokenHelper::scope(TokenScopes::AREA_SETTINGS, TokenScopes::LEVEL_MANAGE),
                'annotations' => ['destructiveHint' => true] + $write,
                'run' => $this->runSwitch(...),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function runStatus(array $args): array
    {
        $tag = $this->readText($args, 'language');
        $plans = ($tag === '') ? $this->plans->getAll() : [$tag => $this->getPlan($tag)];
        $languages = [];

        foreach ($plans as $plan) {
            $languages[] = $this->describe($plan, $tag !== '');
        }

        return [
            'mainLanguage' => KenedoLanguageHelper::getMainLanguageTag(),
            'live' => \array_values((array) KenedoLanguageHelper::getActiveLanguageTags()),
            'translated' => $languages,
            'whatNow' => ($languages === [])
                ? 'No language is prepared. Ask which one to add, then cbx_translation_setup.'
                : 'Where `open` is above 0 and `translator` is "agent": cbx_translation_next with that language, and go on until it is finished. `sentBack` are open texts a person did not like.',
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function runSetup(array $args): array
    {
        $this->assertMaySetUp();
        $tag = $this->readText($args, 'language');
        $old = $this->plans->get($tag);
        $from = $this->readText($args, 'from', $old->from ?? (string) KenedoLanguageHelper::getMainLanguageTag());

        if (!\preg_match('/^[a-z]{2}-[A-Z]{2}$/', $tag)) {
            throw new ValidationException('"language" is a tag such as "fr-FR".');
        }

        if ($from === $tag || !\in_array($from, (array) KenedoLanguageHelper::getActiveLanguageTags(), true)) {
            throw new ValidationException('"from" is one of the languages the store has, and not the one that is added.');
        }

        $kinds = $args['kinds'] ?? $old->groups ?? $this->groups->getDefault();
        $kinds = \array_values(\array_filter(\array_keys($this->groups->getAll()), static fn (string $kind): bool => \is_array($kinds) && \in_array($kind, $kinds, true)));

        if ($kinds === []) {
            throw new ValidationException('"kinds" names at least one of: ' . \implode(', ', \array_keys($this->groups->getAll())) . '.');
        }

        $translator = $this->readText($args, 'translator', TranslationPlan::BY_AGENT);
        $plan = new TranslationPlan(
            $tag,
            $from,
            $kinds,
            (bool) ($args['formal'] ?? $old->isFormal ?? true),
            $this->readText($args, 'about', $old->about ?? ''),
            ($translator === TranslationPlan::BY_CBX) ? TranslationPlan::BY_CBX : TranslationPlan::BY_AGENT,
            TranslationPlan::RUNNING
        );
        $this->plans->save($plan);

        foreach ($this->readTexts($args, 'fixed_terms') as $word => $translation) {
            $this->words->set((string) $word, (string) $word === $translation, [$tag => $translation]);
        }

        return $this->describe($plan, true) + ['whatNow' => 'cbx_translation_next with language "' . $tag . '".'];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function runNext(array $args): array
    {
        $plan = $this->getAgentsPlan($this->readText($args, 'language'));

        return ['language' => $plan->to, 'rules' => $this->work->getRules($plan)] + $this->getPortion($plan, $args);
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function runSubmit(array $args): array
    {
        $plan = $this->getPlan($this->readText($args, 'language'));
        $answer = $this->work->take($plan, $this->readTexts($args, 'translations'), $this->readTexts($args, 'notes'), $this->getWorker(), $this->getAreas());

        if (($args['more'] ?? true) === false) {
            return $answer;
        }

        return $answer + $this->getPortion($this->getAgentsPlan($plan->to), $args);
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function runReview(array $args): array
    {
        $plan = $this->getPlan($this->readText($args, 'language'));
        $fields = $this->queue->getFields($plan, $this->getAreas());
        $accepted = 0;

        foreach (\is_array($args['accept'] ?? null) ? $args['accept'] : [] as $id) {
            if (\is_string($id) && \preg_match('/^(\d+):(\d+)$/', $id, $parts) && isset($fields[(int) $parts[1]])) {
                $this->records->approve((int) $parts[1], [(int) $parts[2]], $plan->to);
                $accepted++;
            }
        }

        $retried = empty($args['retry']) ? 0 : $this->records->retryFailed($plan->to);
        $limit = \is_numeric($args['limit'] ?? null) ? \max(1, \min(100, (int) $args['limit'])) : 30;
        $offset = \is_numeric($args['offset'] ?? null) ? \max(0, (int) $args['offset']) : 0;

        return ['accepted' => $accepted, 'givenOutAgain' => $retried, 'texts' => $this->work->getToReview($plan, $limit, $offset, $this->getAreas())];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function runSwitch(array $args): array
    {
        $this->assertMaySetUp();
        $tag = $this->readText($args, 'language');

        if (($args['live'] ?? null) === true) {
            $this->switch->switchOn($tag);
        } else {
            $this->switch->switchOff($tag);
        }

        return ['language' => $tag, 'live' => $this->switch->isLive($tag)];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    protected function getPortion(TranslationPlan $plan, array $args): array
    {
        $size = \is_numeric($args['size'] ?? null) ? (int) $args['size'] : AgentWork::CHARACTERS;
        $portion = $this->work->getPortion($plan, $this->getWorker(), $size, $this->getAreas());

        if ($portion['texts'] !== []) {
            return $portion + ['openTexts' => $this->sum($this->queue->count($plan, $this->getAreas()), 'open')];
        }

        $claimed = $this->records->countClaimed($plan->to);

        if ($claimed > 0) {
            return ['finished' => false, 'whatNow' => 'Every open text is reserved (' . $claimed . '), by you or by a helper. Hand in what you have. What nobody hands in is free again after 10 minutes.'];
        }

        // What this connection may not translate counts for the person, not for the agent
        $counts = $this->queue->count($plan);
        $elsewhere = $this->sum($counts, 'open');
        $review = $this->sum($counts, 'notes') + $this->sum($counts, 'failed');

        return [
            'finished' => true,
            'whatNow' => 'Every text this connection may translate is done.'
                . (($elsewhere > 0) ? ' ' . $elsewhere . ' texts are left that it may not change (e-mails and checkout need settings:manage). Say so.' : '')
                . (($review > 0) ? ' ' . $review . ' are worth a look: cbx_translation_review, with the administrator.' : '')
                . ($this->switch->isLive($plan->to) ? '' : ' Customers do not see the language yet: ask whether to switch it on (cbx_translation_switch).'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function describe(TranslationPlan $plan, bool $byKind): array
    {
        $counts = $this->queue->count($plan, $this->getAreas());

        $language = [
            'language' => $plan->to,
            'from' => $plan->from,
            'live' => $this->switch->isLive($plan->to),
            'translator' => $plan->translator,
            'status' => $plan->status,
            'texts' => $this->sum($counts, 'total'),
            'open' => $this->sum($counts, 'open'),
            'sentBack' => $this->sum($counts, 'again'),
            'approved' => $this->sum($counts, 'approved'),
            'worthALook' => $this->sum($counts, 'notes') + $this->sum($counts, 'failed'),
        ];

        if ($plan->translator === TranslationPlan::BY_CBX) {
            $language += ['model' => $this->model->getName(), 'modelIsReady' => $this->model->isUsable(), 'modelSetting' => $this->model->getSettingsUrl()];
        }

        if (!$byKind) {
            return $language;
        }

        return $language + [
            'formal' => $plan->isFormal,
            'about' => $plan->about,
            'kinds' => \array_map(static fn (array $count): array => \array_filter($count), $counts),
            'addressesMissing' => $this->addresses->countMissing($plan->to),
            'inWebsite' => $this->switch->isInWebsite($plan->to),
            'cbxInterfaceTranslated' => $this->switch->hasInterfaceTexts($plan->to),
        ];
    }

    protected function getPlan(string $tag): TranslationPlan
    {
        $plan = $this->plans->get($tag);

        if ($plan === null) {
            $prepared = \array_keys($this->plans->getAll());

            throw new ValidationException('The language "' . $tag . '" is not prepared.' . (($prepared === []) ? '' : ' Prepared: ' . \implode(', ', $prepared) . '.') . ' cbx_translation_setup prepares one.');
        }

        return $plan;
    }

    protected function getAgentsPlan(string $tag): TranslationPlan
    {
        $plan = $this->getPlan($tag);

        if ($plan->translator !== TranslationPlan::BY_AGENT) {
            throw new ValidationException('CBX translates "' . $tag . '" with the store\'s own AI. If the administrator wants you to do it: cbx_translation_setup with translator "agent".');
        }

        if ($plan->status === TranslationPlan::PAUSED) {
            throw new ValidationException('The administrator paused the translation into "' . $tag . '". They go on with it in the back office, or say so and you call cbx_translation_setup.');
        }

        return $plan;
    }

    /**
     * @return list<string> The areas whose texts this connection may write
     */
    protected function getAreas(): array
    {
        return \array_values(\array_filter(
            [TokenScopes::AREA_CATALOG, TokenScopes::AREA_SETTINGS, TokenScopes::AREA_CUSTOMERS, TokenScopes::AREA_ORDERS],
            static fn (string $area): bool => (bool) ConfigboxMcpHelper::hasGrant(ConfigboxApiTokenHelper::scope($area, TokenScopes::LEVEL_MANAGE))
        ));
    }

    /**
     * An administrator signed in through an app may no more than in the back office.
     */
    protected function assertMaySetUp(): void
    {
        if (ConfigboxMcpBackOfficeHelper::forCurrentUser() && !ConfigboxBackOfficePermissions::canEditSettings()) {
            throw new ValidationException('Only somebody who may change the settings can do this.');
        }
    }

    protected function getWorker(): string
    {
        return 'agent ' . (string) ConfigboxMcpHelper::getCaller();
    }

    /**
     * @param array<string, array<string, int>> $counts
     */
    protected function sum(array $counts, string $name): int
    {
        return \array_sum(\array_column($counts, $name));
    }

    /**
     * @param array<string, mixed> $args
     */
    protected function readText(array $args, string $name, string $default = ''): string
    {
        return \is_string($args[$name] ?? null) ? \trim($args[$name]) : $default;
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, string>
     */
    protected function readTexts(array $args, string $name): array
    {
        $texts = $args[$name] ?? [];

        return \array_filter(\is_object($texts) ? \get_object_vars($texts) : (\is_array($texts) ? $texts : []), 'is_string');
    }
}

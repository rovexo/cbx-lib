<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Finder;

use Exception;
use KenedoModel;
use KLog;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\LooseValue;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The titles of the store's published product lists: the store's own categories are the words a visitor is most
 * likely to use ("the outdoor ones", "pendants"), and a model cannot map an id to anything a person said.
 *
 * WHAT IS REMEMBERED: the titles, once, for as long as this object lives (the request), in the language they
 * were first read in.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Finder\ListTitles` in
 * `<customization>/src/Assistant/Advisor/Finder/`.
 */
class ListTitles
{
    /** @var array<int, string>|null List id => title, once they were read */
    protected ?array $titles = null;

    /**
     * @return array<int, string> Published list id => its title; lists without a title are left out
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getListTitles')]
    public function get(): array
    {
        if ($this->titles !== null) {
            return $this->titles;
        }

        $this->titles = [];

        try {
            // THROUGH THE MODEL, because a list's title is a `translatable` property: it lives in
            // #__cbx_strings keyed by langType and record id, and `#__cbx_lists` has no title column
            foreach (LooseValue::items($this->readLists()) as $record) {
                $record = \is_object($record) ? \get_object_vars($record) : [];

                if (empty($record['id']) || LooseValue::text($record['published'] ?? null) !== '1') {
                    continue;
                }

                $title = isset($record['title']) ? \trim(LooseValue::text($record['title'])) : '';

                if ($title !== '') {
                    $this->titles[LooseValue::number($record['id'])] = $title;
                }
            }
        } catch (Exception $e) {
            KLog::log('Chat advisor could not read list titles: ' . $e->getMessage(), 'warning');
        }

        return $this->titles;
    }

    /**
     * Forgets the titles: the next question reads them again.
     */
    public function forget(): void
    {
        $this->titles = null;
    }

    /**
     * @return mixed The records of the product lists, as the lists' model gives them
     */
    protected function readLists(): mixed
    {
        return KenedoModel::getModel('ConfigboxModelLists')->getRecords();
    }
}

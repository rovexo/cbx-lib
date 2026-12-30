<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\Menu;

use ConfigboxAssistantPages;
use Rovexo\CbxCore\Assistant\Advisor\Journal\JournalAccess;

/**
 * The menu's group "AI Assistant". It is there on every system, also where the host has the checkout: the assistants
 * answer about products and work in the back office, neither of which is about the shop.
 */
class AssistantMenu
{
    public function __construct(protected JournalAccess $journal)
    {
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getItems(): array
    {
        // What each assistant is for, whether it is ready, how to connect and use it. Also without the add-on: the
        // page says so, and how to get it.
        $items = $this->getPages();

        // Shows what visitors wrote, word for word: for who has the area Conversations
        if ($this->journal->currentUserMayView()) {
            $items['adminchatconversations'] = ['title' => ['CHAT_JOURNAL_TITLE', 'Conversations'], 'controller' => 'adminchatconversations'];
        }

        // Work for people: the supervisor, each group's people and whoever one is handed to see theirs. MenuFilter
        // takes the entry away from everybody else.
        $items['adminchatrecommendations'] = ['title' => 'Recommendations', 'controller' => 'adminchatrecommendations'];

        // What AI agents did: customers' own assistants that shop for them, and assistants that work the back office.
        // It shows no conversation, only actions on records the screens show as well.
        $items['agentactivity'] = ['title' => ['AGENTLOG_TITLE', 'Agent activity'], 'controller' => 'agentactivity'];

        return $items;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function getPages(): array
    {
        $items = [];

        foreach (ConfigboxAssistantPages::PAGES as $page => $controller) {
            $items[$controller] = ['title' => ConfigboxAssistantPages::getTitle($page), 'controller' => $controller];
        }

        return $items;
    }
}

<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The languages that are translated by machine (#__cbx_translation_language).
 */
class TranslationPlans
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @return array<string, TranslationPlan> By language tag
     */
    public function getAll(): array
    {
        $plans = [];

        foreach ($this->database->getRows('SELECT * FROM `#__cbx_translation_language` ORDER BY `created`, `language_tag`') as $row) {
            $plan = $this->read($row);
            $plans[$plan->to] = $plan;
        }

        return $plans;
    }

    public function get(string $languageTag): ?TranslationPlan
    {
        $row = $this->database->getRow('SELECT * FROM `#__cbx_translation_language` WHERE `language_tag` = :tag', ['tag' => $languageTag]);

        return ($row === null) ? null : $this->read($row);
    }

    public function save(TranslationPlan $plan): void
    {
        $this->database->run(
            'INSERT INTO `#__cbx_translation_language`
                (`language_tag`, `source_tag`, `text_groups`, `is_formal`, `about`, `translator`, `status`, `message`, `created`)
            VALUES (:to, :from, :groups, :isFormal, :about, :translator, :status, :message, :created)
            ON DUPLICATE KEY UPDATE `source_tag` = VALUES(`source_tag`), `text_groups` = VALUES(`text_groups`), `is_formal` = VALUES(`is_formal`),
                `about` = VALUES(`about`), `translator` = VALUES(`translator`), `status` = VALUES(`status`),
                `message` = VALUES(`message`)',
            [
                'to' => $plan->to,
                'from' => $plan->from,
                'groups' => \implode(',', $plan->groups),
                'isFormal' => $plan->isFormal ? 1 : 0,
                'about' => $plan->about,
                'translator' => $plan->translator,
                'status' => $plan->status,
                'message' => \mb_substr($plan->message, 0, 500),
                'created' => \gmdate('Y-m-d H:i:s'),
            ]
        );
    }

    public function setStatus(string $languageTag, string $status, string $message = ''): void
    {
        $this->database->run(
            'UPDATE `#__cbx_translation_language` SET `status` = :status, `message` = :message WHERE `language_tag` = :tag',
            ['status' => $status, 'message' => \mb_substr($message, 0, 500), 'tag' => $languageTag]
        );
    }

    /**
     * Notes that texts came in: what the screen shows as "last text ... ago".
     */
    public function touch(string $languageTag): void
    {
        $this->database->run('UPDATE `#__cbx_translation_language` SET `worked` = :now WHERE `language_tag` = :tag', ['now' => \gmdate('Y-m-d H:i:s'), 'tag' => $languageTag]);
    }

    /**
     * @return string When the last text came in (UTC), '' for never
     */
    public function getLastWorked(string $languageTag): string
    {
        return (string) $this->database->getValue('SELECT `worked` FROM `#__cbx_translation_language` WHERE `language_tag` = :tag', ['tag' => $languageTag]);
    }

    /**
     * @param array<string, string|null> $row
     */
    protected function read(array $row): TranslationPlan
    {
        return new TranslationPlan(
            (string) $row['language_tag'],
            (string) $row['source_tag'],
            \array_values(\array_filter(\explode(',', (string) $row['text_groups']), static fn (string $group): bool => $group !== '')),
            $row['is_formal'] === '1',
            (string) $row['about'],
            (string) $row['translator'],
            (string) $row['status'],
            (string) $row['message']
        );
    }
}

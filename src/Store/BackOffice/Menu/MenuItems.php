<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\Menu;

use KLink;
use KLog;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The entries of the back-office menu: from what CBX and a store define to what a host shows.
 *
 * An entry needs a `title` and one of `controller`, `url` and `children`. Titles, hints and notes are KText keys or
 * plain text; ['KEY', 'Fallback text'] passes a fallback to KText::_(). A badge of 0 or '' is not shown, so a count
 * can be passed as it is. `ajax` is true by itself for a controller and false for an address; set it to false for a
 * screen that must load as a whole page. The other keys: MenuSections.
 */
class MenuItems
{
    /**
     * Puts an entry into a list right after another one, or at the end when that one is not there. The lists are keyed
     * and PHP has no "insert after a key" of its own. An entry that has the key already moves.
     *
     * @param array<array-key, mixed> $items A section's or a group's entries
     * @param string $id The new entry's key, also its CSS name
     * @param array<string, mixed> $item
     * @param string|null $afterId Key of the entry to follow
     * @return array<array-key, mixed>
     */
    #[LegacyName('ConfigboxAdminMenuHelper::insertItem')]
    public function insertAfter(array $items, string $id, array $item, ?string $afterId = null): array
    {
        unset($items[$id]);

        if ($afterId === null || !\array_key_exists($afterId, $items)) {
            $items[$id] = $item;

            return $items;
        }

        $result = [];

        foreach ($items as $key => $existing) {
            $result[$key] = $existing;

            if ((string) $key === $afterId) {
                $result[$id] = $item;
            }
        }

        return $result;
    }

    /**
     * Turns definitions into what a host shows and leaves out, with a line in the log, what an observer made unusable.
     *
     * @param array<array-key, mixed> $definitions
     * @param string $where For the log: the list the entries came from
     * @return array<string, array<string, mixed>>
     */
    public function resolve(array $definitions, string $where): array
    {
        $items = [];

        foreach ($definitions as $key => $definition) {
            $id = (string) $key;

            if (!\is_array($definition) || empty($definition['title'])) {
                KLog::log('Admin menu: item "' . $id . '" in ' . $where . ' has no title and is left out.', 'warning');
                continue;
            }

            $children = $definition['children'] ?? [];
            $isGroup = !empty($children);
            $children = \is_array($children) ? $this->resolve($children, 'group "' . $id . '"') : [];
            $controller = $this->textOf($definition, 'controller');
            $url = $this->textOf($definition, 'url');
            $type = $this->textOf($definition, 'type') ?: ($isGroup ? 'group' : 'link');

            // A group whose entries are all gated away or taken out is no use as a heading
            if ($type === 'group' && $children === []) {
                continue;
            }

            if ($type !== 'group' && $controller === '' && $url === '') {
                KLog::log('Admin menu: item "' . $id . '" in ' . $where . ' names neither a controller nor a url and is left out.', 'warning');
                continue;
            }

            $badge = $this->textOf($definition, 'badge');

            $items[$id] = [
                'id'         => $id,
                'type'       => $type,
                'title'      => $this->translate($definition['title']),
                'controller' => $controller,
                'url'        => ($type === 'group') ? '' : ($url ?: $this->getAddress($controller)),
                'ajax'       => isset($definition['ajax']) ? (bool) $definition['ajax'] : ($controller !== '' && $url === ''),
                'cssName'    => $this->textOf($definition, 'cssName') ?: $id,
                'cssClasses' => \trim($this->textOf($definition, 'cssClasses')),
                'hint'       => $this->translate($definition['hint'] ?? ''),
                'note'       => $this->translate($definition['note'] ?? ''),
                'muted'      => !empty($definition['muted']),
                'badge'      => ($badge === '0') ? '' : $badge,
                'badgeStyle' => $this->textOf($definition, 'badgeStyle') ?: 'warning',
                'open'       => ($type === 'group' && !empty($definition['open'])),
                'children'   => $children,
            ];
        }

        return $items;
    }

    protected function getAddress(string $controller): string
    {
        return KLink::getRoute('index.php?option=com_configbox&controller=' . \rawurlencode($controller), false);
    }

    /**
     * @param array<array-key, mixed> $definition
     */
    protected function textOf(array $definition, string $key): string
    {
        $value = $definition[$key] ?? '';

        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param mixed $text A KText key or plain text, or [key, fallback]
     */
    protected function translate(mixed $text): string
    {
        $parts = \is_array($text) ? \array_values($text) : [$text];
        $key = $parts[0] ?? '';
        $fallback = $parts[1] ?? null;

        if (!\is_scalar($key) || (string) $key === '') {
            return '';
        }

        return (string) KText::_((string) $key, \is_scalar($fallback) ? (string) $fallback : null);
    }
}

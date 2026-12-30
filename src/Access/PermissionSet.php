<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access;

/**
 * What somebody or something may do: a set of permissions, and the one place that says what a set covers.
 *
 * A set never changes. A key and its owner together may do intersect() of both sets; two roles give with().
 */
class PermissionSet
{
    /** @var array<string, true> */
    protected array $permissions = [];

    /**
     * @param iterable<string> $permissions
     * @param bool $everything Whether the set covers every permission there is or will be
     */
    public function __construct(iterable $permissions = [], protected bool $everything = false)
    {
        foreach ($permissions as $permission) {
            $this->permissions[$permission] = true;
        }
    }

    public static function everything(): self
    {
        return new self([], true);
    }

    public static function none(): self
    {
        return new self();
    }

    /**
     * Whether the set covers a permission: it holds it, or the area at `manage` when `view` is asked.
     */
    public function covers(string $permission): bool
    {
        $parsed = Permissions::parse($permission);

        if ($parsed === null) {
            return false;
        }

        if ($this->everything || isset($this->permissions[$permission])) {
            return true;
        }

        [$area, $level] = $parsed;

        return $level === Permissions::LEVEL_VIEW && isset($this->permissions[$area . Permissions::SEPARATOR . Permissions::LEVEL_MANAGE]);
    }

    /**
     * @param list<string> $permissions
     */
    public function coversAnyOf(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->covers($permission)) {
                return true;
            }
        }

        return false;
    }

    public function isEverything(): bool
    {
        return $this->everything;
    }

    public function isEmpty(): bool
    {
        return !$this->everything && $this->permissions === [];
    }

    /**
     * What both sets cover. `manage` here and `view` there is `view`.
     */
    public function intersect(self $other): self
    {
        if ($this->everything) {
            return $other;
        }

        if ($other->everything) {
            return $this;
        }

        $both = [];

        foreach ([[$this, $other], [$other, $this]] as [$one, $two]) {
            foreach ($one->toList() as $permission) {
                if ($two->covers($permission)) {
                    $both[] = $permission;
                    continue;
                }

                $parsed = Permissions::parse($permission);

                if ($parsed !== null && $parsed[1] === Permissions::LEVEL_MANAGE) {
                    $view = $parsed[0] . Permissions::SEPARATOR . Permissions::LEVEL_VIEW;

                    if ($two->covers($view)) {
                        $both[] = $view;
                    }
                }
            }
        }

        return new self($both);
    }

    public function with(self $other): self
    {
        return new self(\array_merge($this->toList(), $other->toList()), $this->everything || $other->everything);
    }

    /**
     * @param list<string> $permissions
     */
    public function without(array $permissions, Permissions $all): self
    {
        $kept = $this->everything ? $all->getAll() : $this->toList();

        return new self(\array_diff($kept, $permissions));
    }

    /**
     * @return list<string> What the set holds; empty for the set that covers everything (isEverything())
     */
    public function toList(): array
    {
        return \array_keys($this->permissions);
    }
}

<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Definitions;

/**
 * What the API says about the fields that mean the same on every record, where a definition says nothing.
 *
 * It is short on purpose: only what the framework itself gives a meaning. `title` or `name` mean something else on a
 * product than on a tax class, so their definitions say it.
 */
class StructuralFields
{
    protected const DESCRIPTIONS = [
        'id' => 'Primary key. Assigned on create; send it only in the URL of a read, update or delete.',
        'ordering' => 'Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.',
        'published' => 'Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront.',
        'created_at' => 'When this record was first written. Set once, on insert, and maintained automatically - never send it.',
        'updated_at' => 'When this record was last written. Maintained automatically - never send it.',
    ];

    /**
     * @return string '' for any other field
     */
    public function describe(string $fieldName): string
    {
        return static::DESCRIPTIONS[$fieldName] ?? '';
    }
}

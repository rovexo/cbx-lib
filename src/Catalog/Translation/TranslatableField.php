<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

/**
 * A field whose texts are kept per language: one of CBX's own or one a store added.
 */
class TranslatableField
{
    /** What people may write into it */
    public const PLAIN = 'plain';
    public const HTML = 'html';
    /** Anything, as in the bodies of e-mails */
    public const RAW = 'raw';

    /**
     * @param int    $type      The kind of text, the property's langType
     * @param string $model     Short name of the model (`answers`)
     * @param string $table     The model's table, `#__...`
     * @param string $keyColumn Its primary key
     * @param string $property  The property's name
     * @param string $label     The field's label in the back office
     * @param string $group     One of TranslationGroups::getAll()
     * @param string $area      Area of the store for keys and connections (EntityAreas)
     * @param string $hint      What a translator should know about it, '' for nothing
     * @param string $input     PLAIN, HTML or RAW
     */
    public function __construct(
        public readonly int $type,
        public readonly string $model,
        public readonly string $table,
        public readonly string $keyColumn,
        public readonly string $property,
        public readonly string $label,
        public readonly string $group,
        public readonly string $area,
        public readonly string $hint = '',
        public readonly string $input = self::PLAIN
    ) {
    }
}

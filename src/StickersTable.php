<?php

namespace ErnestDefoe\StickerBook;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

/**
 * Where the stickers are stored. Up to 1.1.1 the table was called `stickers`,
 * a name ramon/stickers uses too, so neither could be installed beside the
 * other. 🚨 A table called `stickers` is ours only if it has our columns.
 */
final class StickersTable
{
    public const NAME = 'sticker_book_stickers';

    private const OLD_NAME = 'stickers';

    /** The table our stickers are in now, for a rollback on a forum the move never ran on. */
    public static function current(Builder $schema): ?string
    {
        if ($schema->hasTable(self::NAME)) { // standards-ok: only migrations call this, never a request
            return self::NAME;
        }

        return self::oldTableIsOurs($schema) ? self::OLD_NAME : null;
    }

    /** A rename keeps every row and id, and the foreign keys pointing at the table follow it. */
    public static function move(Builder $schema): void
    {
        if ($schema->hasTable(self::NAME) || ! self::oldTableIsOurs($schema)) { // standards-ok: only migrations call this, never a request
            return;
        }

        $schema->rename(self::OLD_NAME, self::NAME);
        self::restoreRamonStickers($schema);
    }

    private static function oldTableIsOurs(Builder $schema): bool
    {
        return $schema->hasColumns(self::OLD_NAME, ['set_id', 'rarity']);
    }

    /**
     * ramon/stickers skips creating its table when one named `stickers` is
     * there, and still records the migration as run. If it did that because of
     * our table, it would now have no table and never make one, and posts
     * could not be rendered while it is enabled. Give it the empty table its
     * migration describes.
     */
    private static function restoreRamonStickers(Builder $schema): void
    {
        $skipped = $schema->getConnection()->table('migrations')
            ->where('extension', 'ramon-stickers')
            ->where('migration', '2024_01_27_000001_create_stickers_table')
            ->exists();

        if ($skipped) {
            $schema->create(self::OLD_NAME, function (Blueprint $table) {
                $table->increments('id');
                $table->string('category')->nullable();
                $table->string('category_name')->nullable();
                $table->string('title')->nullable();
                $table->string('text_to_replace')->nullable();
                $table->string('path');
            });
        }
    }
}

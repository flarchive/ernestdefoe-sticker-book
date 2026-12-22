<?php

use ErnestDefoe\StickerBook\StickersTable;
use Illuminate\Database\Schema\Builder;

/*
 * Forums from before 1.1.2 have our stickers in `stickers`: give that table
 * its own name. The date is old on purpose. This file sorts right after the
 * create migration, so on a forum that is behind or half installed the table
 * has its new name before any later migration uses it.
 */
return [
    'up' => fn (Builder $schema) => StickersTable::move($schema),
    // Nothing to undo: the create migration's down finds the table under either name.
    'down' => fn (Builder $schema) => null,
];

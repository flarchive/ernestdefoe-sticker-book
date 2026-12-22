<?php

use ErnestDefoe\StickerBook\StickersTable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

// A starter sticker's set slug and sticker slug, so its name comes from the locale files (StarterText).
return [
    'up' => function (Builder $schema) {
        $schema->table(StickersTable::NAME, function (Blueprint $table) {
            $table->string('starter_key', 80)->nullable();
        });
    },
    'down' => function (Builder $schema) {
        if ($table = StickersTable::current($schema)) {
            $schema->table($table, function (Blueprint $table) {
                $table->dropColumn('starter_key');
            });
        }
    },
];

<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

// What this migration does in every ramon/stickers release up to 2.1.0.
return [
    'up' => function (Builder $schema) {
        if ($schema->hasTable('stickers')) {
            return;
        }

        $schema->create('stickers', function (Blueprint $table) {
            $table->increments('id');
            $table->string('category')->nullable();
            $table->string('category_name')->nullable();
            $table->string('title')->nullable();
            $table->string('text_to_replace')->nullable();
            $table->string('path');
        });
    },
    'down' => fn (Builder $schema) => $schema->dropIfExists('stickers'),
];

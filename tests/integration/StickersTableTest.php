<?php

namespace ErnestDefoe\StickerBook\Tests\integration;

use ErnestDefoe\StickerBook\StickersTable;
use Flarum\Database\DatabaseMigrationRepository;
use Flarum\Database\Migrator;
use Flarum\Extension\Extension;
use Flarum\Testing\integration\TestCase;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\Test;

/**
 * The stickers live in `sticker_book_stickers`; up to 1.1.1 they lived in
 * `stickers`, which ramon/stickers uses too. Each test runs the real
 * migrations through core's migrator, in tables of its own (another prefix,
 * or another file on SQLite), so nothing here touches the test forum.
 */
class StickersTableTest extends TestCase
{
    private const FOREIGN_ROW = ['id' => 7, 'category' => 'cats', 'category_name' => 'Cats', 'title' => 'Wave', 'text_to_replace' => ':wave:', 'path' => '/assets/stickers/wave.png'];

    private const TABLES = [
        'sticker_reactions', 'sticker_like_credits', 'sticker_completions', 'sticker_owned', 'sticker_packs', 'sticker_trades', 'sticker_collectors',
        'sticker_book_stickers', 'stickers', 'sticker_sets', 'group_permission', 'groups', 'posts', 'users', 'migrations',
    ];

    private Connection $db;

    private Builder $schema;

    private Migrator $migrator;

    private ?string $file = null;

    protected function setUp(): void
    {
        parent::setUp();

        $manager = $this->app()->getContainer()->make(Manager::class);
        $config = $manager->getConnection('flarum')->getConfig();
        if ($config['driver'] === 'sqlite') {
            $config['database'] = $this->file = tempnam(sys_get_temp_dir(), 'stickers');
        }
        $config['prefix'] .= 'mig_';
        $manager->addConnection($config, 'stickers_table_test');
        $manager->getDatabaseManager()->purge('stickers_table_test');

        $this->db = $manager->getConnection('stickers_table_test');
        $this->schema = $this->db->getSchemaBuilder();
        $this->dropTables();

        $repository = new DatabaseMigrationRepository($this->db, 'migrations');
        $repository->createRepository();
        $this->migrator = new Migrator($repository, $this->db, new Filesystem());

        // What our migrations need from core.
        foreach (['users', 'posts', 'groups'] as $table) {
            $this->schema->create($table, fn (Blueprint $table) => $table->increments('id'));
        }
        $this->schema->create('group_permission', function (Blueprint $table) {
            $table->unsignedInteger('group_id');
            $table->string('permission');
        });
        $this->db->table('users')->insert(['id' => 1]);
        $this->db->table('posts')->insert(['id' => 1]);
    }

    protected function tearDown(): void
    {
        $this->dropTables();
        $this->db->disconnect();
        if ($this->file) {
            unlink($this->file);
        }

        parent::tearDown();
    }

    private function dropTables(): void
    {
        foreach (self::TABLES as $table) {
            $this->schema->dropIfExists($table);
        }
    }

    private function now(): Extension
    {
        return new Extension(dirname(__DIR__, 2), ['name' => 'ernestdefoe/sticker-book']);
    }

    private function before(): Extension
    {
        return new Extension(dirname(__DIR__).'/fixtures/sticker-book-1.1.1', ['name' => 'ernestdefoe/sticker-book']);
    }

    private function ramon(): Extension
    {
        return new Extension(dirname(__DIR__).'/fixtures/ramon-stickers', ['name' => 'ramon/stickers']);
    }

    private function up(Extension $extension): void
    {
        $extension->migrate($this->migrator);
    }

    private function purge(Extension $extension): void
    {
        $extension->migrate($this->migrator, 'down');
    }

    private function addForeignRow(): void
    {
        $this->db->table('stickers')->insert(self::FOREIGN_ROW);
    }

    private function assertForeignTableUntouched(): void
    {
        $this->assertEqualsCanonicalizing(array_keys(self::FOREIGN_ROW), $this->schema->getColumnListing('stickers'));
        $this->assertEquals([(object) self::FOREIGN_ROW], $this->db->table('stickers')->get()->all());
    }

    /** Two stickers (with a gap in the ids), one owned and put on a post. */
    private function fill(string $table): void
    {
        $this->db->table('sticker_sets')->insert(['id' => 4, 'name' => 'Forest Friends']);
        $this->db->table($table)->insert([
            ['id' => 3, 'set_id' => 4, 'name' => 'Fox', 'rarity' => 3, 'image' => '{"full":"a.webp"}', 'position' => 1],
            ['id' => 9, 'set_id' => 4, 'name' => 'Our own', 'rarity' => 0, 'image' => null, 'position' => 2],
        ]);
        $this->db->table('sticker_owned')->insert(['user_id' => 1, 'sticker_id' => 9, 'count' => 5, 'first_at' => '2026-12-01 10:00:00']);
        $this->db->table('sticker_reactions')->insert(['post_id' => 1, 'user_id' => 1, 'sticker_id' => 9, 'created_at' => '2026-12-01 10:00:00']);
    }

    /** Every row and id is there, and the foreign keys point at the table under its new name. */
    private function assertStickersMoved(array $before): void
    {
        $after = $this->db->table(StickersTable::NAME)->orderBy('id')->get(['id', 'set_id', 'name', 'rarity', 'image', 'position'])->all();
        $this->assertEquals($before, $after);
        $this->assertSame(5, (int) $this->db->table('sticker_owned')->where('sticker_id', 9)->value('count'));
        $this->assertSame(1, $this->db->table('sticker_reactions')->where('sticker_id', 9)->count());

        foreach (['sticker_owned', 'sticker_reactions'] as $table) {
            $targets = array_column($this->schema->getForeignKeys($table), 'foreign_table');
            $this->assertContains($this->db->getTablePrefix().StickersTable::NAME, $targets);
        }

        try {
            $this->db->table('sticker_owned')->insert(['user_id' => 1, 'sticker_id' => 999, 'count' => 1, 'first_at' => '2026-12-01 10:00:00']);
            $this->fail('A copy of a sticker that does not exist was accepted.');
        } catch (QueryException) {
            $this->assertSame(1, $this->db->table('sticker_owned')->count());
        }

        $this->db->table(StickersTable::NAME)->where('id', 9)->delete();
        $this->assertSame(0, $this->db->table('sticker_owned')->count());
        $this->assertSame(0, $this->db->table('sticker_reactions')->count());
    }

    private function stickers(string $table): array
    {
        return $this->db->table($table)->orderBy('id')->get(['id', 'set_id', 'name', 'rarity', 'image', 'position'])->all();
    }

    private function assertAllOursGone(): void
    {
        foreach (self::TABLES as $table) {
            if (str_starts_with($table, 'sticker_')) {
                $this->assertFalse($this->schema->hasTable($table), $table);
            }
        }
        $this->assertSame(0, $this->db->table('migrations')->where('extension', 'ernestdefoe-sticker-book')->count());
    }

    #[Test]
    public function a_new_forum_gets_our_own_table_and_no_other(): void
    {
        $this->up($this->now());

        $this->assertTrue($this->schema->hasColumns(StickersTable::NAME, ['set_id', 'rarity', 'starter_key']));
        $this->assertFalse($this->schema->hasTable('stickers'));

        $this->purge($this->now());
        $this->assertAllOursGone();
    }

    #[Test]
    public function an_existing_forum_keeps_every_sticker_id_and_foreign_key(): void
    {
        $this->up($this->before());
        $this->fill('stickers');
        $before = $this->stickers('stickers');

        $this->up($this->now());

        $this->assertFalse($this->schema->hasTable('stickers'));
        // New stickers still get ids of their own.
        $id = $this->db->table(StickersTable::NAME)->insertGetId(['set_id' => 4, 'name' => 'New']);
        $this->assertNotContains($id, [3, 9]);
        $this->db->table(StickersTable::NAME)->where('id', $id)->delete();
        $this->assertStickersMoved($before);

        $this->purge($this->now());
        $this->assertAllOursGone();
    }

    #[Test]
    public function a_forum_still_on_1_0_0_moves_first_and_then_gets_its_starter_keys(): void
    {
        $files = array_filter($this->migrator->getMigrationFiles($this->before()->getPath().'/migrations'), fn ($file) => $file < '2026_11_25');
        $this->migrator->runMigrationList($this->before()->getPath().'/migrations', $files, $this->before());
        $this->fill('stickers');
        $before = $this->stickers('stickers');

        $this->up($this->now());

        $this->assertSame('forest-friends.fox', $this->db->table(StickersTable::NAME)->where('id', 3)->value('starter_key'));
        $this->assertStickersMoved($before);
    }

    #[Test]
    public function another_extensions_stickers_table_is_left_alone(): void
    {
        $this->up($this->ramon());
        $this->addForeignRow();

        $this->up($this->now());
        $this->assertTrue($this->schema->hasTable(StickersTable::NAME));
        $this->assertForeignTableUntouched();

        $this->purge($this->now());
        $this->assertAllOursGone();
        $this->assertForeignTableUntouched();
    }

    #[Test]
    public function a_forum_where_enabling_1_1_1_failed_can_enable_or_purge(): void
    {
        $this->up($this->ramon());
        $this->addForeignRow();

        foreach ([true, false] as $enableAgain) {
            try {
                $this->up($this->before());
                $this->fail('1.1.1 was expected to fail on the other table.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('stickers', $e->getMessage());
            }

            if ($enableAgain) {
                $this->up($this->now());
                $this->assertTrue($this->schema->hasTable(StickersTable::NAME));
                $this->assertForeignTableUntouched();
            }

            $this->purge($this->now());
            $this->assertAllOursGone();
            $this->assertForeignTableUntouched();
        }
    }

    #[Test]
    public function the_other_extension_can_come_second_and_leave_first(): void
    {
        $this->up($this->now());
        $this->fill(StickersTable::NAME);
        $before = $this->stickers(StickersTable::NAME);

        $this->up($this->ramon());
        $this->addForeignRow();
        $this->assertForeignTableUntouched();

        $this->purge($this->ramon());
        $this->assertFalse($this->schema->hasTable('stickers'));
        $this->assertStickersMoved($before);
    }

    #[Test]
    public function the_other_extension_gets_the_table_it_skipped_because_of_ours(): void
    {
        $this->up($this->before());
        $this->fill('stickers');
        $before = $this->stickers('stickers');
        // Its migration finds our table, makes none and is recorded as run.
        $this->up($this->ramon());
        $this->assertFalse($this->schema->hasColumn('stickers', 'path'));

        $this->up($this->now());

        $this->addForeignRow();
        $this->assertForeignTableUntouched();
        $this->assertStickersMoved($before);

        $this->purge($this->now());
        $this->assertForeignTableUntouched();
    }

    /** Our create migration is recorded, but `stickers` has since become the other extension's: only its columns can tell. */
    #[Test]
    public function a_stickers_table_that_is_no_longer_ours_is_neither_taken_nor_dropped(): void
    {
        $this->up($this->before());
        foreach (['sticker_reactions', 'sticker_owned', 'stickers'] as $table) {
            $this->schema->drop($table);
        }
        $this->up($this->ramon());
        $this->addForeignRow();

        $this->up($this->now());
        $this->assertForeignTableUntouched();

        $this->db->table('migrations')->whereIn('migration', ['2026_11_10_000003_create_sticker_owned_table', '2026_11_10_000007_create_sticker_reactions_table'])->delete();
        $this->purge($this->now());
        $this->assertAllOursGone();
        $this->assertForeignTableUntouched();
    }

    #[Test]
    public function a_disabled_forum_that_never_ran_the_move_can_still_purge(): void
    {
        $this->up($this->before());
        $this->fill('stickers');

        $this->purge($this->now());

        $this->assertAllOursGone();
        $this->assertFalse($this->schema->hasTable('stickers'));
    }
}

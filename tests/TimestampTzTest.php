<?php

declare(strict_types=1);

namespace Vaslv\FilamentTopbarMenu\Tests;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use Vaslv\FilamentTopbarMenu\Models\TopbarMenuItem;
use Vaslv\FilamentTopbarMenu\Support\MenuTableSchema;

/**
 * `created_at` / `updated_at` as `timestamptz` on PostgreSQL, and the upgrade
 * of tables created naive by earlier versions. The subject is PostgreSQL's
 * type system, so the class is the `pgsql` group, run by the PostgreSQL leg.
 */
#[Group('pgsql')]
class TimestampTzTest extends TestCase
{
    private const TABLE = 'filament_topbar_menu_items';

    private string $phpTimezone;

    public function test_a_dedicated_connection_is_converted_by_the_migration_and_the_command(): void
    {
        // A second connection to the same server stands in for the shared menu
        // database. Its table is separate from the default one: the default
        // connection holds RefreshDatabase's transaction, and a lock taken
        // there would block the dedicated connection's ALTER.
        config()->set('database.connections.menu', config('database.connections.'.config('database.default')));
        config()->set('filament-topbar-menu.connection', 'menu');
        config()->set('filament-topbar-menu.table_name', 'topbar_tz_dedicated');
        $menu = DB::connection('menu');
        $menu->statement('DROP TABLE IF EXISTS topbar_tz_dedicated');

        try {
            (new MenuTableSchema)->ensure();
            $this->assertSame('timestamp(0) with time zone', $this->formattedTypes('topbar_tz_dedicated', 'menu')['created_at']);

            foreach (['migration', 'command'] as $route) {
                $this->makeNaive('topbar_tz_dedicated', 'menu');
                $menu->table('topbar_tz_dedicated')->delete();
                $this->insertNaive('topbar_tz_dedicated', '2026-03-01 12:00:00', 'menu');

                if ($route === 'migration') {
                    config()->set('filament-topbar-menu.stored_timezone', 'Europe/Moscow');
                    $this->runConversionMigration();
                    config()->set('filament-topbar-menu.stored_timezone', null);
                } else {
                    $this->artisan('filament-topbar-menu:create-table', ['--stored-timezone' => 'Europe/Moscow'])
                        ->expectsOutputToContain('timestamptz')
                        ->assertSuccessful();
                }

                $this->assertSame('timestamp(0) with time zone', $this->formattedTypes('topbar_tz_dedicated', 'menu')['created_at'], $route);
                $this->assertSame(
                    Carbon::parse('2026-03-01 09:00:00', 'UTC')->getTimestamp(),
                    $this->storedEpoch('topbar_tz_dedicated', 'menu'),
                    $route,
                );
            }

            // Already converted: the command, kept in deploy scripts, is a no-op.
            $this->artisan('filament-topbar-menu:create-table')
                ->doesntExpectOutputToContain('timestamptz')
                ->assertSuccessful();
        } finally {
            $menu->statement('DROP TABLE IF EXISTS topbar_tz_dedicated');
        }
    }

    public function test_a_fresh_install_creates_timestamptz_columns(): void
    {
        $this->assertSame([
            'created_at' => 'timestamp(0) with time zone',
            'updated_at' => 'timestamp(0) with time zone',
        ], $this->formattedTypes(self::TABLE));
    }

    public function test_a_naive_table_written_in_moscow_keeps_its_moments(): void
    {
        $this->makeNaive(self::TABLE);
        $this->useAppTimezone('Europe/Moscow');

        // Written the way every earlier version wrote it: Eloquent formats the
        // moment in app.timezone and stores the bare wall time.
        Carbon::setTestNow(Carbon::parse('2026-03-01 09:00:00', 'UTC'));
        $item = TopbarMenuItem::create(['label' => 'Docs', 'url' => 'https://docs.example.com']);

        $this->assertSame('2026-03-01 12:00:00', DB::scalar('SELECT created_at::text FROM '.self::TABLE.' WHERE id = ?', [$item->id]));

        $this->runConversionMigration();

        $this->assertSame([
            'created_at' => 'timestamp(0) with time zone',
            'updated_at' => 'timestamp(0) with time zone',
        ], $this->formattedTypes(self::TABLE));
        $this->assertSame(
            Carbon::parse('2026-03-01 09:00:00', 'UTC')->getTimestamp(),
            (int) DB::scalar('SELECT extract(epoch FROM created_at) FROM '.self::TABLE.' WHERE id = ?', [$item->id]),
        );

        $fresh = TopbarMenuItem::findOrFail($item->id);
        $this->assertTrue($fresh->created_at->equalTo(Carbon::parse('2026-03-01 09:00:00', 'UTC')));
        $this->assertSame('Europe/Moscow', $fresh->created_at->getTimezone()->getName());
    }

    public function test_an_already_timestamptz_table_is_left_alone(): void
    {
        // A table an application converted itself, at a different precision
        // than the package creates: neither type nor values may change.
        DB::statement('ALTER TABLE '.self::TABLE.' ALTER COLUMN created_at TYPE timestamptz, ALTER COLUMN updated_at TYPE timestamptz');
        $this->insertNaive(self::TABLE, '2026-03-01 12:00:00+00');
        $before = $this->storedEpoch(self::TABLE);

        $this->assertSame([], (new MenuTableSchema)->convertTimestampsToTz('Europe/Moscow'));
        $this->runConversionMigration();

        $this->assertSame([
            'created_at' => 'timestamp with time zone',
            'updated_at' => 'timestamp with time zone',
        ], $this->formattedTypes(self::TABLE));
        $this->assertSame($before, $this->storedEpoch(self::TABLE));
    }

    public function test_an_unknown_zone_is_refused_before_anything_changes(): void
    {
        $this->makeNaive(self::TABLE);

        try {
            (new MenuTableSchema)->convertTimestampsToTz("Mars/Olympus'; DROP TABLE x; --");
            $this->fail('An unknown zone must be refused.');
        } catch (InvalidArgumentException) {
            // expected
        }

        $this->assertSame('timestamp(0) without time zone', $this->formattedTypes(self::TABLE)['created_at']);
    }

    public function test_only_the_naive_column_is_converted(): void
    {
        DB::statement('ALTER TABLE '.self::TABLE.' ALTER COLUMN updated_at TYPE timestamp(0) without time zone');

        $this->assertSame(['updated_at'], (new MenuTableSchema)->convertTimestampsToTz('UTC'));
        $this->assertSame([
            'created_at' => 'timestamp(0) with time zone',
            'updated_at' => 'timestamp(0) with time zone',
        ], $this->formattedTypes(self::TABLE));
    }

    public function test_rollback_restores_the_naive_wall_time(): void
    {
        $this->makeNaive(self::TABLE);
        $this->insertNaive(self::TABLE, '2026-03-01 12:00:00');
        config()->set('filament-topbar-menu.stored_timezone', 'Europe/Moscow');

        $migration = $this->conversionMigration();
        $migration->up();
        $migration->down();

        $this->assertSame([
            'created_at' => 'timestamp(0) without time zone',
            'updated_at' => 'timestamp(0) without time zone',
        ], $this->formattedTypes(self::TABLE));
        $this->assertSame('2026-03-01 12:00:00', DB::scalar('SELECT created_at::text FROM '.self::TABLE));
    }

    public function test_rollback_spares_a_shared_menu(): void
    {
        config()->set('filament-topbar-menu.connection', config('database.default'));

        $this->conversionMigration()->down();

        $this->assertSame('timestamp(0) with time zone', $this->formattedTypes(self::TABLE)['created_at']);
    }

    public function test_the_session_time_zone_does_not_change_the_result(): void
    {
        foreach (['Europe/Moscow', 'UTC'] as $storedTimezone) {
            $this->makeNaive(self::TABLE);
            DB::table(self::TABLE)->delete();
            $this->insertNaive(self::TABLE, '2026-03-01 12:00:00');

            // A session zone that is neither the stored one nor UTC: neither
            // the USING path nor the UTC fast path may read through it.
            DB::statement("SET TIME ZONE 'America/New_York'");

            (new MenuTableSchema)->convertTimestampsToTz($storedTimezone);

            $this->assertSame(
                Carbon::parse('2026-03-01 12:00:00', $storedTimezone)->getTimestamp(),
                $this->storedEpoch(self::TABLE),
                "stored zone {$storedTimezone}",
            );
        }
    }

    public function test_the_stored_timezone_option_wins_over_app_timezone(): void
    {
        $this->makeNaive(self::TABLE);
        $this->insertNaive(self::TABLE, '2026-03-01 12:00:00');

        // The table was written while the app ran on Moscow time; the app has
        // since moved to UTC. Only the explicit option knows that.
        $this->useAppTimezone('UTC');
        config()->set('filament-topbar-menu.stored_timezone', 'Europe/Moscow');

        $this->runConversionMigration();

        $this->assertSame(
            Carbon::parse('2026-03-01 09:00:00', 'UTC')->getTimestamp(),
            $this->storedEpoch(self::TABLE),
        );
    }

    public function test_writes_after_the_conversion_do_not_depend_on_the_session_time_zone(): void
    {
        $this->useAppTimezone('Europe/Moscow');

        // The session zone of a connection with no `timezone` config is the
        // server's, which rarely matches app.timezone. A bare wall time would
        // be read in it; the model writes the offset instead.
        DB::statement("SET TIME ZONE 'UTC'");
        Carbon::setTestNow(Carbon::parse('2026-03-01 09:00:00', 'UTC'));

        $item = TopbarMenuItem::create(['label' => 'Docs', 'url' => 'https://docs.example.com']);

        $this->assertSame(
            Carbon::parse('2026-03-01 09:00:00', 'UTC')->getTimestamp(),
            $this->storedEpoch(self::TABLE),
        );
        $this->assertSame('2026-03-01 12:00:00', TopbarMenuItem::findOrFail($item->id)->created_at->format('Y-m-d H:i:s'));
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->requiresPostgres();
        $this->phpTimezone = date_default_timezone_get();
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->phpTimezone);
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function conversionMigration(): object
    {
        return include __DIR__.'/../database/migrations/convert_filament_topbar_menu_items_timestamps_to_timestamptz.php';
    }

    /**
     * @return array<string, string>
     */
    private function formattedTypes(string $table, ?string $connection = null): array
    {
        $rows = DB::connection($connection)->select(
            "SELECT attname, format_type(atttypid, atttypmod) AS type
               FROM pg_attribute
              WHERE attrelid = to_regclass(?) AND attname IN ('created_at', 'updated_at')
              ORDER BY attname",
            [$table],
        );

        $types = [];

        foreach ($rows as $row) {
            $types[$row->attname] = $row->type;
        }

        return $types;
    }

    private function insertNaive(string $table, string $value, ?string $connection = null): void
    {
        DB::connection($connection)->table($table)->insert([
            'label' => 'Legacy',
            'url' => 'https://legacy.example.com',
            'created_at' => $value,
            'updated_at' => $value,
        ]);
    }

    /**
     * Put the moment columns back to what versions before 1.13.0 created.
     */
    private function makeNaive(string $table, ?string $connection = null): void
    {
        DB::connection($connection)->statement(
            "ALTER TABLE {$table} ALTER COLUMN created_at TYPE timestamp(0) without time zone USING created_at AT TIME ZONE 'UTC', "
            ."ALTER COLUMN updated_at TYPE timestamp(0) without time zone USING updated_at AT TIME ZONE 'UTC'"
        );
    }

    private function runConversionMigration(): void
    {
        $this->conversionMigration()->up();
    }

    private function storedEpoch(string $table, ?string $connection = null): int
    {
        return (int) DB::connection($connection)->scalar("SELECT extract(epoch FROM created_at) FROM {$table} ORDER BY id DESC LIMIT 1");
    }

    private function useAppTimezone(string $timezone): void
    {
        config()->set('app.timezone', $timezone);
        date_default_timezone_set($timezone);
    }
}

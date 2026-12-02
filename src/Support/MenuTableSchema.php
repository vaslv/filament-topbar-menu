<?php

namespace Vaslv\FilamentTopbarMenu\Support;

use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;

/**
 * The single source of the menu items table schema, shared by the package
 * migration and the create-table command so both produce an identical table.
 * The command exists because switching an existing install to a dedicated
 * connection leaves the migration recorded in the app's own migrations table —
 * plain `migrate` skips it and the table never appears on the new connection.
 */
class MenuTableSchema
{
    /**
     * The moment columns of the menu table.
     */
    public const TIMESTAMP_COLUMNS = ['created_at', 'updated_at'];

    /**
     * The budget for the timestamp conversion, both for acquiring the table
     * lock and for the ALTER itself. The menu table is a handful of rows, so a
     * conversion that needs longer is waiting on someone else's lock: failing
     * fast and re-running the deploy beats queueing every menu read behind it.
     */
    private const CONVERSION_TIMEOUT = '5s';

    /**
     * The connection the menu table lives on. Null means the application's
     * default connection (see the `connection` config option).
     */
    public function connection(): ?string
    {
        return config('filament-topbar-menu.connection');
    }

    public function table(): string
    {
        return config('filament-topbar-menu.table_name', 'filament_topbar_menu_items');
    }

    /**
     * Whether the menu table exists on the configured connection.
     */
    public function exists(): bool
    {
        return Schema::connection($this->connection())->hasTable($this->table());
    }

    /**
     * Whether a menu table (still) exists on the application's default
     * connection — the copy source when an install switches to a dedicated
     * connection.
     */
    public function existsOnDefaultConnection(): bool
    {
        return Schema::connection(null)->hasTable($this->table());
    }

    /**
     * Create the menu table on the configured connection unless it already
     * exists. Returns true when this call created it.
     */
    public function ensure(): bool
    {
        $tableName = $this->table();
        $schema = Schema::connection($this->connection());

        if ($schema->hasTable($tableName)) {
            return false;
        }

        try {
            $schema->create($tableName, function (Blueprint $table) use ($tableName) {
                $table->id();
                $table->foreignId('parent_id')
                    ->nullable()
                    ->constrained($tableName)
                    ->cascadeOnDelete();
                $table->string('label');
                $table->string('type')->default('url');
                $table->string('url')->nullable();
                $table->string('route')->nullable();
                $table->json('route_parameters')->nullable();
                $table->string('target')->default('_self');
                $table->string('icon')->nullable();
                $table->string('favicon_url')->nullable();
                // The icon's own bytes as a `data:` URI, for menus whose links
                // the visitor's browser cannot fetch — see addFaviconData().
                // mediumText, not text: base64 inflates by a third, and MySQL's
                // TEXT tops out at 64 KB, right where the byte cap sits.
                $table->mediumText('favicon_data')->nullable();
                $table->boolean('is_active')->default(true);
                $table->integer('sort')->default(0);
                $table->json('visibility')->nullable();
                // timestamptz on PostgreSQL: a moment stored without its zone is
                // read back through whatever the session zone happens to be.
                // MySQL maps this to the same TIMESTAMP as timestamps().
                $table->timestampsTz();

                $table->index(['parent_id', 'is_active', 'sort']);
            });
        } catch (QueryException $e) {
            // Two apps sharing one menu database can race between hasTable()
            // and create() on their first deploy. The loser's "table already
            // exists" error means the table is there — the desired end state —
            // so only rethrow when the table genuinely failed to appear. The
            // re-check uses a fresh builder: the earlier hasTable() answer is
            // stale by definition here.
            if (Schema::connection($this->connection())->hasTable($tableName)) {
                return false;
            }

            throw $e;
        }

        return true;
    }

    /**
     * Add the `favicon_data` column to an existing menu table. Returns true when
     * this call added it.
     *
     * Separate from ensure() because that one only ever creates a whole table:
     * on an install that already has the menu, `hasTable()` is true and nothing
     * inside the closure runs. Both the column's own migration and the
     * create-table command call this, so a table created fresh and one upgraded
     * in place end up with the same columns and types — the same contract
     * ensure() has with that command. (Only the ordinal position can differ:
     * `after()` is a MySQL-only modifier, so on PostgreSQL and SQLite an
     * upgraded table carries the column last. Nothing here reads by position.)
     *
     * Idempotent by the same reasoning ensure() is: several apps may share one
     * menu database and each records the migration separately.
     */
    public function addFaviconData(): bool
    {
        $tableName = $this->table();
        $schema = Schema::connection($this->connection());

        if (! $schema->hasTable($tableName) || $schema->hasColumn($tableName, 'favicon_data')) {
            return false;
        }

        try {
            $schema->table($tableName, function (Blueprint $table): void {
                $table->mediumText('favicon_data')->nullable()->after('favicon_url');
            });
        } catch (QueryException $e) {
            // Lost a race with a sibling app against the same shared database.
            // The column being there is the desired end state, so only a column
            // that genuinely failed to appear is an error worth rethrowing.
            if (Schema::connection($this->connection())->hasColumn($tableName, 'favicon_data')) {
                return false;
            }

            throw $e;
        }

        return true;
    }

    /**
     * The zone the naive `created_at` / `updated_at` values were written in.
     *
     * Eloquent writes a naive column as a bare `Y-m-d H:i:s` string in PHP's
     * default zone — Laravel's `app.timezone` — at the time of the write. The
     * package cannot see that history, so the zone is taken from the
     * `stored_timezone` option and only falls back to today's `app.timezone`.
     */
    public function storedTimezone(): string
    {
        $timezone = config('filament-topbar-menu.stored_timezone') ?: config('app.timezone') ?: 'UTC';

        if (! is_string($timezone)) {
            throw new InvalidArgumentException('filament-topbar-menu.stored_timezone must be a time zone name.');
        }

        return $timezone;
    }

    /**
     * Convert the naive (`timestamp without time zone`) moment columns of an
     * existing menu table to `timestamptz`, reading each stored value as wall
     * time in $timezone (default: storedTimezone()). Returns the converted
     * columns; empty when there was nothing to do.
     *
     * PostgreSQL only — MySQL has no zoned type and its TIMESTAMP is what both
     * timestamps() and timestampsTz() create, SQLite has no types at all.
     * Columns that are already `timestamptz` are left alone, so the call is
     * idempotent: several apps sharing one menu database each record the
     * migration separately, and an app may have converted the table with a
     * migration of its own. The check runs under the table lock, so two apps
     * migrating at once cannot both convert (and shift) the same column.
     *
     * @return list<string>
     */
    public function convertTimestampsToTz(?string $timezone = null): array
    {
        return $this->alterTimestampColumns(
            from: 'timestamp without time zone',
            to: 'timestamp(0) with time zone',
            timezone: $timezone ?? $this->storedTimezone(),
        );
    }

    /**
     * The reverse of convertTimestampsToTz(): back to `timestamp(0) without
     * time zone`, writing each moment as wall time in $timezone — the same
     * zone the conversion used, so a round trip returns the original values.
     *
     * @return list<string>
     */
    public function revertTimestampsToNaive(?string $timezone = null): array
    {
        return $this->alterTimestampColumns(
            from: 'timestamp with time zone',
            to: 'timestamp(0) without time zone',
            timezone: $timezone ?? $this->storedTimezone(),
        );
    }

    /**
     * The data types of the moment columns, as information_schema reports them
     * (`timestamp with time zone`, …), keyed by column. Empty when the table is
     * missing or the driver is not PostgreSQL.
     *
     * @return array<string, string>
     */
    public function timestampColumnTypes(): array
    {
        $connection = DB::connection($this->connection());

        if ($connection->getDriverName() !== 'pgsql' || ! $this->exists()) {
            return [];
        }

        return $this->readTimestampColumnTypes($connection);
    }

    /**
     * @return list<string>
     */
    private function alterTimestampColumns(string $from, string $to, string $timezone): array
    {
        $connection = DB::connection($this->connection());

        if ($connection->getDriverName() !== 'pgsql' || ! $this->exists()) {
            return [];
        }

        $this->assertKnownTimezone($connection, $timezone);

        $table = $connection->getQueryGrammar()->wrapTable($this->table());
        $isUtc = $timezone === 'UTC';
        $toZoned = $from === 'timestamp without time zone';

        $columns = $connection->transaction(function () use ($connection, $table, $from, $to, $timezone, $isUtc, $toZoned): array {
            $connection->statement("SET LOCAL lock_timeout = '".self::CONVERSION_TIMEOUT."'");
            $connection->statement("SET LOCAL statement_timeout = '".self::CONVERSION_TIMEOUT."'");

            // Take the lock BEFORE looking at the types: the ALTER needs it
            // anyway, and holding it makes check-then-alter one step, so an
            // app racing this one on a shared database sees the converted
            // types once it gets the lock, and converts nothing.
            $connection->statement("LOCK TABLE {$table} IN ACCESS EXCLUSIVE MODE");

            $columns = array_keys(array_filter(
                $this->readTimestampColumnTypes($connection),
                fn (string $type): bool => $type === $from,
            ));

            if ($columns === []) {
                return [];
            }

            if ($isUtc && $toZoned) {
                // A naive value written in UTC needs no arithmetic: under a UTC
                // session the cast reads it as UTC, and PostgreSQL 12+ skips
                // the table rewrite. Refuse if the zone did not take, since
                // the cast would then silently read it in another zone.
                $connection->statement("SET LOCAL TIME ZONE 'UTC'");

                if ($connection->scalar("SELECT current_setting('TimeZone')") !== 'UTC') {
                    throw new RuntimeException('Could not set the session time zone to UTC for the timestamp conversion.');
                }
            }

            $zone = $connection->getPdo()->quote($timezone);

            $clauses = array_map(function (string $column) use ($connection, $to, $zone, $isUtc, $toZoned): string {
                $wrapped = $connection->getQueryGrammar()->wrap($column);

                return "ALTER COLUMN {$wrapped} TYPE {$to}"
                    .($isUtc && $toZoned ? '' : " USING {$wrapped} AT TIME ZONE {$zone}");
            }, $columns);

            $connection->statement("ALTER TABLE {$table} ".implode(', ', $clauses));

            $expected = $toZoned ? 'timestamp with time zone' : 'timestamp without time zone';
            $types = $this->readTimestampColumnTypes($connection);

            foreach ($columns as $column) {
                if (($types[$column] ?? null) !== $expected) {
                    throw new RuntimeException("Column {$column} is ".($types[$column] ?? 'missing')." after the conversion, expected {$expected}.");
                }
            }

            return $columns;
        });

        if ($columns !== []) {
            Log::info(
                $toZoned
                    ? 'filament-topbar-menu: converted timestamp columns to timestamptz'
                    : 'filament-topbar-menu: reverted timestamp columns to timestamp without time zone',
                [
                    'connection' => $connection->getName(),
                    'table' => $this->table(),
                    'columns' => $columns,
                    'stored_timezone' => $timezone,
                ],
            );
        }

        return $columns;
    }

    /**
     * @return array<string, string>
     */
    private function readTimestampColumnTypes(Connection $connection): array
    {
        // Resolve the schema the same way the ALTER resolves the table name
        // (search_path, prefix, quoting), rather than assuming `public`.
        $rows = $connection->select(
            'SELECT c.column_name, c.data_type
               FROM information_schema.columns c
               JOIN pg_class t ON t.oid = to_regclass(?)
               JOIN pg_namespace n ON n.oid = t.relnamespace
              WHERE c.table_schema = n.nspname
                AND c.table_name = t.relname
                AND c.column_name IN (?, ?)',
            [$connection->getQueryGrammar()->wrapTable($this->table()), ...self::TIMESTAMP_COLUMNS],
        );

        $types = [];

        foreach ($rows as $row) {
            $types[$row->column_name] = $row->data_type;
        }

        return $types;
    }

    private function assertKnownTimezone(Connection $connection, string $timezone): void
    {
        // The zone ends up in DDL, where PostgreSQL takes no bound parameters;
        // only a name both PHP and the server know gets that far.
        $known = in_array($timezone, timezone_identifiers_list(), true)
            && (bool) $connection->scalar('SELECT EXISTS (SELECT 1 FROM pg_timezone_names WHERE name = ?)', [$timezone]);

        if (! $known) {
            throw new InvalidArgumentException("Unknown time zone [{$timezone}] for the menu timestamp conversion; set filament-topbar-menu.stored_timezone to a zone name such as Europe/Moscow.");
        }
    }
}

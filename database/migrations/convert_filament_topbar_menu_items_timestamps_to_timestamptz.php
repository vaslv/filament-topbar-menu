<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Vaslv\FilamentTopbarMenu\Support\MenuTableSchema;

return new class extends Migration
{
    /**
     * The conversion runs in a transaction of its own — it needs `SET LOCAL`
     * for the lock and statement timeouts and the table lock held across the
     * type check and the ALTER — so the migrator's wrapping one would only
     * turn it into a savepoint.
     */
    public $withinTransaction = false;

    public function up(): void
    {
        // Moves `created_at` / `updated_at` of an existing PostgreSQL menu table
        // from `timestamp without time zone` to `timestamptz`, reading the
        // stored values as wall time in `filament-topbar-menu.stored_timezone`
        // (default: `app.timezone`). Columns already `timestamptz` are left
        // alone, so this is a no-op on a fresh install (the create migration
        // ships `timestamptz`; by name this one even runs first, against no
        // table), on a table an app converted itself, and for every app but the
        // first one sharing a menu database. MySQL and SQLite: no-op.
        (new MenuTableSchema)->convertTimestampsToTz();
    }

    public function down(): void
    {
        // Same reasoning as the create migration's down(): a dedicated
        // connection may be a menu shared by several apps, each recording this
        // migration in its own migrations table, so a routine rollback in one
        // of them must not change column types the others rely on.
        if (config('filament-topbar-menu.connection') !== null) {
            return;
        }

        (new MenuTableSchema)->revertTimestampsToNaive();
    }

    /**
     * The connection the menu table lives on — see the create migration.
     */
    public function getConnection(): ?string
    {
        return config('filament-topbar-menu.connection');
    }
};

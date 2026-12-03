<?php

declare(strict_types=1);

namespace Vaslv\FilamentTopbarMenu\Tests;

use Illuminate\Support\Facades\Schema;

/**
 * database/schema/mysql-schema.sql is what Larastan reads the model's columns
 * from, since the table is built in MenuTableSchema. A column added there and
 * not to the dump would leave static analysis typing a property that does not
 * exist, or missing one that does.
 */
class SchemaDumpTest extends TestCase
{
    public function test_the_static_analysis_dump_lists_the_columns_the_table_has(): void
    {
        $dump = (string) file_get_contents(__DIR__.'/../database/schema/mysql-schema.sql');

        preg_match_all('/^\s+`([a-z_]+)`\s/m', $dump, $matches);

        $expected = Schema::getColumnListing('filament_topbar_menu_items');
        sort($expected);
        $dumped = $matches[1];
        sort($dumped);

        $this->assertSame($expected, $dumped);
    }
}

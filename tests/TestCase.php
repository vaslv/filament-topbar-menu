<?php

declare(strict_types=1);

namespace Vaslv\FilamentTopbarMenu\Tests;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Support\SupportServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Vaslv\FilamentTopbarMenu\TopbarMenuServiceProvider;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    /**
     * A 1×1 PNG — the smallest input that is a real image to every sniffer.
     * Shared here because five test classes embed favicons and all of them
     * need real image bytes, not a string that merely claims to be one.
     */
    protected const PNG = "\x89PNG\r\n\x1a\n\x00\x00\x00\x0dIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x06\x00\x00\x00\x1f\x15\xc4\x89\x00\x00\x00\x0dIDATx\xda c\xfc\x0f\x00\x02\x05\x01\x01\x84\xa9\x8c!\x00\x00\x00\x00IEND\xaeB`\x82";

    /**
     * Make the given URL the current request — the visibility and isActive
     * logic read the request host/port/path through the container binding.
     */
    protected function bindRequest(string $url): void
    {
        $this->app->instance('request', Request::create($url));
    }

    protected function defineEnvironment($app): void
    {
        // The driver under test. Testbench's in-memory SQLite by default, which
        // is what a local run uses; CI's database matrix points this at a real
        // MySQL and PostgreSQL, where the hand-written ORDER BY of
        // scopeTreeOrdered() and the migrations' driver-specific behaviour
        // (`after()`, the aborted-transaction recovery, `mediumText`) actually
        // execute. SQLite tolerates shapes MySQL rejects, so a green run here
        // is not a green run there.
        $app['config']->set('database.default', env('TOPBAR_TEST_DB', 'testing'));
        $app['config']->set('cache.default', 'array');
        $app['config']->set('app.url', 'https://myapp.test');
    }

    protected function getPackageProviders($app): array
    {
        return [
            LivewireServiceProvider::class,
            BladeIconsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            SupportServiceProvider::class,
            TopbarMenuServiceProvider::class,
        ];
    }

    /**
     * A real 16×16 ICO wrapping a BMP — the format `favicon.ico` actually is,
     * and the one the conventional probe tries first. PHP reports it as
     * `image/vnd.microsoft.icon`, not `image/x-icon`.
     */
    protected static function ico(): string
    {
        $width = 16;
        $height = 16;
        $pixels = str_repeat("\x00\x00\xff\xff", $width * $height);
        $mask = str_repeat("\x00", intdiv($width, 8) * $height);
        $dib = pack('VVVvvVVVVVV', 40, $width, $height * 2, 1, 32, 0, strlen($pixels) + strlen($mask), 0, 0, 0, 0);
        $image = $dib.$pixels.$mask;

        return pack('vvv', 0, 1, 1)
            .pack('CCCCvvVV', $width, $height, 0, 0, 1, 32, strlen($image), 22)
            .$image;
    }

    /**
     * Guard of the `pgsql` group, which the PostgreSQL leg selects.
     */
    protected function requiresPostgres(): void
    {
        if (config('database.connections.'.config('database.default').'.driver') !== 'pgsql') {
            $this->fail('The pgsql group needs TOPBAR_TEST_DB=pgsql; exclude it with --exclude-group pgsql on other databases.');
        }
    }

    /**
     * Guard of the `sqlite-fixture` group: tests whose FIXTURE is SQLite rather
     * than whose SUBJECT is — a second `:memory:` connection standing in for a
     * shared menu database, which RefreshDatabase only keeps alive while it is
     * the app default, and a dropped table queried inside the wrapping
     * transaction, which PostgreSQL answers by aborting the transaction rather
     * than by failing one statement.
     *
     * The group is selected per database (the CI matrix excludes it on the
     * MySQL and PostgreSQL legs), so a run that lands here on another database
     * is misconfigured and fails instead of skipping.
     */
    protected function requiresTheDefaultSqliteConnection(): void
    {
        if (config('database.default') !== 'testing') {
            $this->fail('The sqlite-fixture group needs the in-memory SQLite default connection; exclude it with --exclude-group sqlite-fixture on other databases.');
        }
    }

    /**
     * An SVG shaped like one a design tool exports: an XML declaration, a
     * generator comment and a DOCTYPE ahead of the root element, which is what
     * pushes `<svg>` past the first kilobyte of the file.
     */
    protected static function svgWithLongPreamble(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<!-- '.str_repeat('Generator: Adobe Illustrator 28.0.0, SVG Export Plug-In. ', 20).' -->'."\n"
            .'<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd">'."\n"
            .'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16"><rect width="16" height="16"/></svg>';
    }
}

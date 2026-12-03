<?php

declare(strict_types=1);

namespace Vaslv\FilamentTopbarMenu\Models;

use BladeUI\Icons\Exceptions\SvgNotFound;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Expression;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Vaslv\FilamentTopbarMenu\Support\MenuTableSchema;
use Vaslv\FilamentTopbarMenu\TopbarMenu;

class TopbarMenuItem extends Model
{
    /**
     * The image types an embedded favicon may carry. A stored `data:` URI is
     * rendered as `<img src>` in every panel page, so the type is a whitelist
     * rather than anything the source host happened to send.
     *
     * `image/svg+xml` is on the list, and deliberately: an SVG referenced by an
     * `<img>` is a passive image — scripts in it do not run and it cannot reach
     * the embedding document — which is what makes the format safe here while
     * it is not safe inline. Everything else is a raster format with no
     * scripting model at all.
     *
     * @var list<string>
     */
    public const FAVICON_DATA_TYPES = [
        'image/png',
        'image/jpeg',
        'image/gif',
        'image/webp',
        'image/avif',
        'image/svg+xml',
        'image/x-icon',
        'image/vnd.microsoft.icon',
        'image/bmp',
    ];

    /**
     * Default byte cap for an embedded favicon. One constant rather than a
     * literal repeated at each fallback, so a missing config value and an
     * unusable one cannot drift to different caps.
     */
    public const FAVICON_MAX_BYTES_DEFAULT = 65536;

    /**
     * The URL schemes a menu link may carry.
     *
     * An allowlist, not a `javascript:` denylist: the point of failure is a
     * scheme a browser treats as executable, and enumerating those is a losing
     * game (case, obsolete `vbscript:`, whatever the next engine ships) while
     * enumerating the ones a menu link legitimately uses is not. `mailto:` and
     * `tel:` are on it because a menu item pointing at either is an ordinary
     * thing to want — pointsAtCurrentHost() already reasons about them.
     *
     * A link with NO scheme is renderable too, and is not on this list because
     * it has nothing to match: a relative URL is same-origin by construction,
     * and this package's own seeder ships two of them (`/telescope`,
     * `/horizon`).
     *
     * @var list<string>
     */
    public const LINK_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /**
     * The bounds of the 32-bit `sort` column, so the import refuses a value
     * the database would reject (or, on non-strict MySQL, silently clamp).
     */
    public const SORT_MAX = 2147483647;

    public const SORT_MIN = -2147483648;

    public const TARGET_BLANK = '_blank';

    public const TARGET_SELF = '_self';

    public const TYPE_ROUTE = 'route';

    public const TYPE_URL = 'url';

    /**
     * The length of every VARCHAR column holding a link or a name — `label`,
     * `url`, `route`, `icon`, `favicon_url`. One constant because the form, the
     * import and the favicon resolver all have to agree with the schema, and
     * three spellings of 255 is how they stop agreeing.
     */
    public const URL_MAX_LENGTH = 255;

    /**
     * Audience modes of applyVisibilityMode() and visibilityModeFromArray(),
     * each the name of the `visibility` flag it sets.
     */
    public const VISIBILITY_AUTH = 'auth';

    public const VISIBILITY_GUEST = 'guest';

    /**
     * Headroom for the `data:<type>;base64,` prefix in the O(1) length check.
     * The longest whitelisted type is `image/vnd.microsoft.icon` (24 chars),
     * so 64 leaves room without needing to be exact — the real check follows.
     */
    protected const FAVICON_DATA_PREFIX_BUDGET = 64;

    /**
     * Largest cap the storage can honour, in DECODED bytes: `favicon_data` is
     * a mediumText column (16,777,215 bytes) holding base64, which inflates by
     * four thirds. Past this, MySQL silently truncates the icon in non-strict
     * mode and throws a raw driver error in strict mode — neither of which the
     * config's author asked for by typing a larger number.
     */
    protected const FAVICON_MAX_BYTES_CEILING = 12582911;

    /**
     * How far into a document to look for an `<svg>` root — see sniffImageType().
     */
    protected const SVG_SNIFF_BYTES = 8192;

    protected $attributes = [
        'type' => self::TYPE_URL,
        'target' => self::TARGET_SELF,
        'is_active' => true,
        'sort' => 0,
    ];

    protected $fillable = [
        'parent_id',
        'label',
        'type',
        'url',
        'route',
        'route_parameters',
        'target',
        'icon',
        'favicon_url',
        'favicon_data',
        'is_active',
        'sort',
        'visibility',
    ];

    /** @var array{0: ?string, 1: bool}|null */
    private ?array $faviconDataMemo = null;

    /** @var array{0: Request, 1: bool}|null */
    private ?array $isActiveMemo = null;

    /**
     * Per-instance memos for the derived values the render path asks for
     * repeatedly.
     *
     * The menu renders twice on every panel page (the desktop copy and the
     * mobile one), and within each copy a dropdown group is asked about several
     * times over: `visibleChildren()` five times per group, `displayIcon()`
     * once per copy, `isActive()` once per item plus once per child through
     * `isBranchActive()`. Every one of those is a pure function of the model and
     * the request, so recomputing it can only produce the same answer — after a
     * base64 decode of up to 64 KB, or two ICU calls, or both.
     *
     * The request-dependent memos carry the Request OBJECT they were computed
     * for, and the value-dependent ones carry the value, so a memo can never
     * answer for inputs it was not computed from. Holding the request itself
     * rather than an id is deliberate: an id can be reused once the object it
     * named is collected, and these answers decide what a menu shows.
     *
     * @var array{0: Request, 1: bool}|null
     */
    private ?array $pointsAtCurrentHostMemo = null;

    /** @var array{0: ?string, 1: ?string}|null */
    private ?array $safeIconMemo = null;

    /** @var array{0: Request, 1: string, 2: Collection<int, TopbarMenuItem>}|null */
    private ?array $visibleChildrenMemo = null;

    /**
     * @return HasMany<TopbarMenuItem, $this>
     */
    public function activeChildren(): HasMany
    {
        return $this->children()->active()->ordered();
    }

    /**
     * Apply the "hide on current domain" toggle onto an existing visibility
     * array, preserving every other key. Callers chain this over the result of
     * applyVisibilityMode() — never over the original array independently, or
     * the second helper would clobber the first one's result. Returns null when
     * the resulting array is empty.
     *
     * @param  array<array-key, mixed>|null  $current
     * @return array<array-key, mixed>|null
     */
    public static function applyHideOnCurrentDomain(?array $current, bool $enabled): ?array
    {
        $visibility = $current ?? [];

        if ($enabled) {
            $visibility['hide_on_current_domain'] = true;
        } else {
            unset($visibility['hide_on_current_domain']);
        }

        return $visibility === [] ? null : $visibility;
    }

    /**
     * Apply an audience mode ('auth' | 'guest' | null) onto an existing
     * visibility array, preserving every other key (notably `roles`) so that
     * editing an item through the form never silently drops role restrictions.
     * Returns null when the resulting array is empty.
     *
     * @param  array<array-key, mixed>|null  $current
     * @return array<array-key, mixed>|null
     *
     * @throws InvalidArgumentException for a mode other than the VISIBILITY_* constants or null
     */
    public static function applyVisibilityMode(?array $current, ?string $mode): ?array
    {
        if ($mode !== null && $mode !== self::VISIBILITY_AUTH && $mode !== self::VISIBILITY_GUEST) {
            // Treating an unknown mode like null would clear the audience
            // restriction and publish the item to everyone.
            throw new InvalidArgumentException("Unknown visibility mode [{$mode}].");
        }

        $visibility = $current ?? [];

        unset($visibility[self::VISIBILITY_AUTH], $visibility[self::VISIBILITY_GUEST]);

        if ($mode !== null) {
            $visibility[$mode] = true;
        }

        return $visibility === [] ? null : $visibility;
    }

    /**
     * @return HasMany<TopbarMenuItem, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * The visual marker of the item exactly as the topbar renders it: the
     * embedded favicon when one is stored, else the favicon URL when one is set
     * AND URL-shaped (Filament renders only slash-containing strings as an
     * <img>; see below), else the validated icon name — so a favicon always
     * replaces the icon. Shared by every surface that shows the marker — the
     * topbar, its dropdowns, the admin table and the View page — so none of them
     * can disagree with the rendered menu.
     */
    public function displayIcon(): ?string
    {
        // The embedded copy wins: it was stored precisely because the remote URL
        // is not reachable from every visitor's browser (a host behind auth, an
        // internal-only service), so preferring the link would put back the
        // broken image the embedding exists to avoid. It is validated on the way
        // out, not trusted: the column may hold anything on a fleet-shared menu
        // table, and this value goes straight into an <img src>.
        if ($this->hasStorableFaviconData()) {
            return $this->favicon_data;
        }

        // The link is validated on the way out too, and against the same rule
        // the resolver and the import enforce on the way in — not merely tested
        // for the slash that makes Filament render it as an <img> at all.
        //
        // A slash alone was never a safety property. It let `/admin/users/1/delete`
        // through, which is an authenticated same-origin GET fired from every
        // panel page of every user, and it let an arbitrary third-party URL
        // through as a beacon. Neither is script execution — Filament escapes
        // the attribute (`$icon = e($icon)`) — and neither is something this
        // package should be emitting either.
        if (static::isStorableFaviconUrl($this->favicon_url)) {
            return $this->favicon_url;
        }

        return $this->safeIcon();
    }

    /**
     * Build an embedded favicon value from raw image bytes, or null when the
     * bytes are not a whitelisted image or exceed the cap.
     *
     * The type is taken from the bytes themselves rather than from a header or
     * a file name: a `Content-Type` is the remote host's claim about a response
     * this package is about to persist and render, and an upload's reported type
     * is the browser's. SVG has no magic number, so it is recognised by its
     * markup — after the raster sniff, so a file that is really a PNG is never
     * relabelled by a stray "<svg" inside it.
     */
    public static function faviconDataFromBytes(string $bytes): ?string
    {
        if ($bytes === '' || strlen($bytes) > static::faviconMaxBytes()) {
            return null;
        }

        $type = static::sniffImageType($bytes);

        if ($type === null) {
            return null;
        }

        return 'data:'.$type.';base64,'.base64_encode($bytes);
    }

    /**
     * The byte cap for an embedded favicon, applied to the DECODED image. The
     * cap protects the menu cache more than the database: the snapshot holds
     * every item's raw attributes and is written to and read from the cache
     * store on every miss, so an oversized icon is paid for on each rebuild.
     */
    public static function faviconMaxBytes(): int
    {
        $configured = config('filament-topbar-menu.favicon_max_bytes', self::FAVICON_MAX_BYTES_DEFAULT);

        if (! is_numeric($configured) || (int) $configured <= 0) {
            return self::FAVICON_MAX_BYTES_DEFAULT;
        }

        return min((int) $configured, self::FAVICON_MAX_BYTES_CEILING);
    }

    public function getConnectionName(): ?string
    {
        // An explicitly assigned connection (Model::on(), setConnection() — as
        // used by tenancy or maintenance code) always wins. Otherwise the
        // configured value routes every menu query to a dedicated connection,
        // which lets several apps share one menu database (see the `connection`
        // config option); null falls through to the app's default connection.
        return parent::getConnectionName() ?? (new MenuTableSchema)->connection();
    }

    /**
     * On PostgreSQL the moment columns are `timestamptz`, which reads a bare
     * `Y-m-d H:i:s` in the SESSION zone — not `app.timezone`, the zone Carbon
     * formatted it in. Writing the offset makes the stored moment independent
     * of the session. On a not-yet-converted naive column PostgreSQL ignores
     * the offset and stores the same wall time as before, so the format is
     * safe on either side of the upgrade migration.
     */
    public function getDateFormat(): string
    {
        if ($this->dateFormat === null && $this->getConnection()->getDriverName() === 'pgsql') {
            return 'Y-m-d H:i:sP';
        }

        return parent::getDateFormat();
    }

    public function getTable(): string
    {
        return (new MenuTableSchema)->table();
    }

    /**
     * Whether this item points at the page currently being viewed, so the menu
     * can highlight it the same way Filament highlights its own active items.
     * Route items match by route name; URL items match by normalized path.
     */
    public function isActive(): bool
    {
        $request = request();

        if ($this->isActiveMemo !== null && $this->isActiveMemo[0] === $request) {
            return $this->isActiveMemo[1];
        }

        $verdict = $this->determineIsActive();

        $this->isActiveMemo = [$request, $verdict];

        return $verdict;
    }

    /**
     * Whether this item or any of its visible children is active — used to mark
     * a dropdown group active when one of its links is the current page.
     */
    public function isBranchActive(?Authenticatable $user = null): bool
    {
        if ($this->isActive()) {
            return true;
        }

        return $this->visibleChildren($user)->contains(fn (self $child): bool => $child->isActive());
    }

    /**
     * Whether the item is hidden on the host serving the current request: the
     * `hide_on_current_domain` visibility flag is set AND the item's URL points
     * at that host. Shared by isVisibleTo() and the admin table's
     * "hidden on this domain" badge so the two never disagree.
     */
    public function isHiddenOnCurrentDomain(): bool
    {
        return (bool) ($this->visibility['hide_on_current_domain'] ?? false)
            && $this->pointsAtCurrentHost();
    }

    /**
     * Whether a value is a link this package is willing to put in an `href`.
     *
     * See LINK_SCHEMES for why the scheme test is an allowlist.
     */
    public static function isRenderableUrl(?string $url): bool
    {
        if (blank($url)) {
            return false;
        }

        // Control characters are refused outright, before the scheme is read.
        // A browser strips tab, newline and carriage return from a URL BEFORE
        // it parses the scheme, so a `javascript:` spelled with a newline in
        // the middle of the word navigates exactly like the plain one, while
        // parse_url() reads it as a path with no scheme at all. The two
        // disagreeing is the whole bypass, and no legitimate menu link carries
        // those bytes.
        if (preg_match('/[\x00-\x20\x7f]/', $url) === 1) {
            return false;
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);

        // parse_url() answers false for a string it cannot parse at all.
        if ($scheme === false) {
            return false;
        }

        if ($scheme === null) {
            // A relative reference. Same-origin by construction, and what this
            // package's own seeder writes.
            return true;
        }

        $scheme = strtolower($scheme);

        if (! in_array($scheme, self::LINK_SCHEMES, true)) {
            return false;
        }

        // An http(s) URL must name a host. `http:favicon.ico` parses as
        // scheme+path, so a scheme-only test would pass it while a browser
        // reads the href differently than PHP does — and hide_on_current_domain
        // could never match it. `mailto:`/`tel:` have no host by nature.
        return ! in_array($scheme, ['http', 'https'], true)
            || filled(parse_url($url, PHP_URL_HOST));
    }

    /**
     * Whether a value is an embedded favicon this package is willing to render:
     * a base64 `data:` URI of a whitelisted image type, decodable, non-empty and
     * within the configured byte cap.
     *
     * Everything here is checked at RENDER time, not only when writing. The
     * column is as untrusted as `favicon_url` is — a sibling app on a shared
     * menu database, a seeder or hand-written SQL can put anything in it — and
     * the value is interpolated into an `<img src>` on every panel page. Only
     * the base64 form is accepted: percent-encoded `data:` payloads may contain
     * quotes and angle brackets, and nothing this package writes needs them.
     */
    public static function isStorableFaviconData(?string $value): bool
    {
        if (blank($value)) {
            return false;
        }

        // Length first, before the regex touches the string. This runs on every
        // render of every item, on a mediumText column the docblock above calls
        // untrusted — so an oversized value must cost O(1), not a full anchored
        // scan plus a decode of megabytes. base64 is 4 characters per 3 bytes,
        // plus the `data:<type>;base64,` prefix.
        if (strlen($value) > self::FAVICON_DATA_PREFIX_BUDGET + (int) ceil(static::faviconMaxBytes() / 3) * 4) {
            return false;
        }

        // `\z` rather than `$`: PCRE's `$` also matches before a trailing
        // newline, which would let "…;base64,AAAA\n" through the gate and into
        // an `<img src>` / CSS `url('…')` sink that has no use for it.
        if (preg_match('#^data:([a-z0-9.+-]+/[a-z0-9.+-]+);base64,([A-Za-z0-9+/]+={0,2})\z#i', $value, $match) !== 1) {
            return false;
        }

        if (! in_array(strtolower($match[1]), self::FAVICON_DATA_TYPES, true)) {
            return false;
        }

        $bytes = base64_decode($match[2], true);

        return $bytes !== false
            && $bytes !== ''
            && strlen($bytes) <= static::faviconMaxBytes();
    }

    /**
     * Whether a value is a favicon LINK this package is willing to store and
     * render: a plain http(s) URL naming a host, within the column limit, with
     * no character that could break out of an HTML attribute or a CSS `url()`.
     *
     * Absolute, unlike a menu link: this value is fetched by every visitor's
     * browser as an `<img src>` on every panel page, so a relative path here is
     * an unattended same-origin GET rather than a favicon, and a `mailto:` is
     * not an image at all.
     *
     * The single definition of the rule. The favicon resolver applies it to
     * what it fetches, the import applies it to an uploaded file, displayIcon()
     * applies it to what it is about to render — and before this method existed
     * the three copies had already drifted: one required a host, one did not,
     * and the length bound was spelled twice with two different literals.
     */
    public static function isStorableFaviconUrl(?string $url): bool
    {
        if (blank($url) || strlen($url) > self::URL_MAX_LENGTH) {
            return false;
        }

        if (! in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            return false;
        }

        // The scheme alone is not enough: `http:favicon.ico` parses as
        // scheme+path with no host, so it would pass a scheme-only check while
        // browsers read it differently than PHP does.
        if (blank(parse_url($url, PHP_URL_HOST))) {
            return false;
        }

        return preg_match('/[\s"\'<>\\\\]/', $url) === 0;
    }

    /**
     * The `visibility` JSON column supports the following keys:
     *
     * - `auth`  (bool)  — only show to authenticated users
     * - `guest` (bool)  — only show to guests
     * - `roles` (array) — only show to users with any of the given roles
     *                     (requires a `hasAnyRole()` method on the user model,
     *                     e.g. from spatie/laravel-permission)
     * - `hide_on_current_domain` (bool) — hide the item when its URL points at
     *                     the host serving the current request. Lets one shared
     *                     menu database serve a fleet of apps where each app
     *                     hides its own link. URL items only; the key is
     *                     ignored on route items (see pointsAtCurrentHost()).
     *
     * Decision tree (keep in sync when editing this method):
     *
     *   isVisibleTo(user):
     *     visibility empty? ──────────→ SHOW
     *     auth=true and guest? ───────→ HIDE
     *     guest=true and logged in? ──→ HIDE
     *     hide_on_current_domain
     *       and pointsAtCurrentHost()?→ HIDE   ← strictly BEFORE roles: the
     *                                            roles branch ends in an early
     *                                            return, so a later check would
     *                                            be unreachable for role-
     *                                            restricted items
     *     roles set? ─→ hasAnyRole ───→ RESULT (early return)
     *     otherwise ──────────────────→ SHOW
     */
    public function isVisibleTo(?Authenticatable $user): bool
    {
        $visibility = $this->visibility;

        if (blank($visibility)) {
            return true;
        }

        if (($visibility['auth'] ?? false) && $user === null) {
            return false;
        }

        if (($visibility['guest'] ?? false) && $user !== null) {
            return false;
        }

        if ($this->isHiddenOnCurrentDomain()) {
            return false;
        }

        $roles = $visibility['roles'] ?? [];

        if (filled($roles)) {
            // Fail closed: a role restriction we cannot evaluate — no user, or a
            // user model without hasAnyRole() (e.g. spatie/laravel-permission not
            // installed) — hides the item rather than silently showing a
            // role-restricted link to everyone.
            if ($user === null || ! method_exists($user, 'hasAnyRole')) {
                return false;
            }

            return (bool) $user->hasAnyRole($roles);
        }

        return true;
    }

    /**
     * Whether the link opens in a new tab — resolveTarget() as the views need it.
     */
    public function opensInNewTab(): bool
    {
        return $this->resolveTarget() === self::TARGET_BLANK;
    }

    /**
     * @return BelongsTo<TopbarMenuItem, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * Whether the item's URL points at the host serving the current request.
     *
     * Decision tree (keep in sync when editing this method):
     *
     *   pointsAtCurrentHost():
     *     type = route? ─────────────→ false (the rule is for external links
     *                                         only — never route items)
     *     resolveUrl() blank? ───────→ false (nothing to compare; a URL-less
     *                                         dropdown group still renders)
     *     parse_url() === false? ────→ false (an undeterminable domain is not
     *                                         a match — show, don't hide)
     *     has a host? ───────────────→ normalizeHost(item) == normalizeHost(request)
     *     no host, no scheme? ───────→ true  (a relative URL is, by
     *                                         definition, the current domain)
     *     no host, has a scheme? ────→ false (mailto:/tel: — not a domain)
     *
     * The no-host branches are defensive only: the form (`->url()` requires
     * `://`) and the import (http(s) URLs with a host only) never store such
     * values, so they can only arrive via a seeder or manual SQL.
     *
     * Outside an HTTP context (artisan, queues) the request host falls back to
     * the app's configured URL, so the comparison stays deterministic.
     */
    public function pointsAtCurrentHost(): bool
    {
        $request = request();

        if ($this->pointsAtCurrentHostMemo !== null && $this->pointsAtCurrentHostMemo[0] === $request) {
            return $this->pointsAtCurrentHostMemo[1];
        }

        $verdict = $this->determinePointsAtCurrentHost();

        $this->pointsAtCurrentHostMemo = [$request, $verdict];

        return $verdict;
    }

    /**
     * The link target. The per-item choice is authoritative: "Same tab"
     * (_self) always opens in the same tab and "New tab" (_blank) always opens
     * in a new one. The `open_external_links_in_new_tab` config only sets the
     * default value of the target field for newly created items (see the
     * resource form); it never overrides an explicit choice at render time.
     */
    public function resolveTarget(): string
    {
        return $this->target === self::TARGET_BLANK
            ? self::TARGET_BLANK
            : self::TARGET_SELF;
    }

    /**
     * Build the final URL of the item, depending on its type.
     */
    public function resolveUrl(): ?string
    {
        if ($this->type === self::TYPE_ROUTE) {
            if (blank($this->route) || ! Route::has($this->route)) {
                return null;
            }

            try {
                return route($this->route, $this->route_parameters ?? []);
            } catch (\Throwable) {
                // A required route parameter is missing or invalid (a missing
                // one throws UrlGenerationException; a non-scalar value throws a
                // stringification ErrorException). Skip the item instead of
                // throwing — the menu renders on every panel page, so a single
                // bad item would otherwise 500 the whole panel.
                return null;
            }
        }

        // Validated on the way out, the way `favicon_data` and `icon` are. The
        // form and the import both refuse a scheme a browser would execute, but
        // they are not the only writers this column has: the docblocks on
        // isStorableFaviconData() and displayIcon() already name the others — a
        // sibling app on a fleet-shared menu table, a seeder, hand-written SQL —
        // and this value goes straight into an anchor `href` on every panel
        // page. Escaping does not help there: `javascript:` survives e() intact
        // and runs same-origin on click.
        return static::isRenderableUrl($this->url) ? $this->url : null;
    }

    /**
     * Validate a free-text icon name before handing it to Filament. An unknown
     * name would otherwise throw SvgNotFound and 500 the page, so callers get
     * null instead and can fall back to no icon. Favicons are images and never
     * go through here.
     */
    public static function safeIconName(?string $icon): ?string
    {
        if (blank($icon)) {
            return null;
        }

        // Filament renders any string containing "/" as an <img src="...">
        // instead of an SVG icon (generate_icon_html), so a free-text or
        // imported "icon" holding a URL would load an arbitrary external image
        // in every visitor's browser. Images belong in favicon_url; this field
        // only accepts registered icon names, which never contain slashes.
        if (str_contains($icon, '/')) {
            return null;
        }

        try {
            \Filament\Support\generate_icon_html($icon);

            return $icon;
        } catch (SvgNotFound) {
            // Expected for a typo in the free-text field: no icon, no 500.
            return null;
        } catch (\Throwable $e) {
            // Anything else (misregistered icon set, broken blade-icons cache,
            // filesystem permissions) is a real fault — keep the page alive but
            // surface it instead of silently blanking every icon.
            report($e);

            return null;
        }
    }

    /**
     * @param  Builder<TopbarMenuItem>  $query
     * @return Builder<TopbarMenuItem>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<TopbarMenuItem>  $query
     * @return Builder<TopbarMenuItem>
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort')->orderBy('id');
    }

    /**
     * @param  Builder<TopbarMenuItem>  $query
     * @return Builder<TopbarMenuItem>
     */
    public function scopeRoot(Builder $query): Builder
    {
        return $query->whereNull('parent_id');
    }

    /**
     * Order a flat result set the way the rendered menu reads it: every root at
     * its own position, its children immediately after it, each level by the
     * `sort`/`id` keys ordered() applies within one level.
     *
     * `sort` is a position among SIBLINGS, not a rank across the whole table,
     * so ordering flat by that column drops one group's children between
     * another group's roots. The group a row belongs to therefore sorts by its
     * root's position first, and only then does the row sort within its group.
     *
     * Two levels are what the menu renders, but the table lists a third when
     * one exists — giving a group a parent of its own keeps the rows and drops
     * them off the menu, and this table is where an admin goes to find them. So
     * the group is keyed by the row's ROOT ancestor, up to two hops away, and a
     * third-level row sits under the second-level one it hangs off instead of
     * being scattered among unrelated roots by its parent's `sort`. Deeper than
     * that the grouping degrades to the same interleaving, which is no worse
     * than not looking up ancestors at all.
     *
     * The ancestor lookups are correlated subqueries rather than a self-join on
     * purpose: this runs on the admin table, which also searches and sorts on
     * columns of this same table — and on `parent.label`, for which Filament
     * adds a join of its own. More copies of the table in the FROM clause would
     * make those references ambiguous. The cost is a handful of lookups per
     * row, which a menu-sized table can afford; the render path keeps using
     * ordered() per level and never runs this.
     *
     * @param  Builder<TopbarMenuItem>  $query
     * @return Builder<TopbarMenuItem>
     */
    public function scopeTreeOrdered(Builder $query): Builder
    {
        $grammar = $query->getQuery()->getGrammar();

        $table = $grammar->wrapTable($this->getTable());
        $parent = $grammar->wrapTable('topbar_menu_parent');
        $grandparent = $grammar->wrapTable('topbar_menu_grandparent');

        $own = fn (string $column): string => $table.'.'.$grammar->wrap($column);

        // The value `$column` has on the row's parent, or null for a root.
        $ofParent = fn (string $column): string => sprintf(
            '(select %s.%s from %s as %s where %s.%s = %s)',
            $parent,
            $grammar->wrap($column),
            $table,
            $parent,
            $parent,
            $grammar->wrap('id'),
            $own('parent_id'),
        );

        // Null unless the row is a third level: what its parent hangs off.
        $grandparentId = $ofParent('parent_id');

        $ofGrandparent = fn (string $column): string => sprintf(
            '(select %s.%s from %s as %s where %s.%s = %s)',
            $grandparent,
            $grammar->wrap($column),
            $table,
            $grandparent,
            $grandparent,
            $grammar->wrap('id'),
            $grandparentId,
        );

        // The row's root ancestor — itself, its parent or its grandparent.
        // coalesce(), not a nulls-first assumption: the lookups are null above
        // the row's own depth, and where a null sorts differs between databases.
        $rootKey = fn (string $column): string => sprintf(
            'coalesce(%s, %s, %s)',
            $ofGrandparent($column),
            $ofParent($column),
            $own($column),
        );

        // The second-level item the row belongs to: itself when the row is one,
        // its parent when the row is a third level. Roots never reach this key,
        // the depth marker before it having already placed them.
        $branchKey = fn (string $column): string => sprintf(
            'case when %s is null then %s else %s end',
            $grandparentId,
            $own($column),
            $ofParent($column),
        );

        $isBelow = fn (string $expression): string => sprintf(
            'case when %s is null then 0 else 1 end',
            $expression,
        );

        return $query
            ->orderBy(self::orderExpression($rootKey('sort')))
            ->orderBy(self::orderExpression($rootKey('id')))
            // Within a group the root comes before everything under it,
            ->orderBy(self::orderExpression($isBelow($own('parent_id'))))
            // its second-level items follow in their own order,
            ->orderBy(self::orderExpression($branchKey('sort')))
            ->orderBy(self::orderExpression($branchKey('id')))
            // and each of those comes before the rows hanging off it.
            ->orderBy(self::orderExpression($isBelow($grandparentId)))
            ->orderBy($this->qualifyColumn('sort'))
            ->orderBy($this->qualifyColumn('id'));
    }

    /**
     * The audience mode ('auth' | 'guest' | null) represented by a visibility
     * array. Used by the resource form's visibility Select. Keys other than
     * `auth`/`guest` (e.g. `roles`) do not map to a mode and are ignored here.
     *
     * @param  array<array-key, mixed>|null  $visibility
     */
    public static function visibilityModeFromArray(?array $visibility): ?string
    {
        return match (true) {
            ($visibility['auth'] ?? false) === true => self::VISIBILITY_AUTH,
            ($visibility['guest'] ?? false) === true => self::VISIBILITY_GUEST,
            default => null,
        };
    }

    /**
     * @return Collection<int, TopbarMenuItem>
     */
    public function visibleChildren(?Authenticatable $user = null): Collection
    {
        // Keyed by the request AND the user: `activeChildren` is a fixed
        // hydrated relation by the time any of this runs, but isVisibleTo()
        // reads both — `hide_on_current_domain` compares against the request's
        // host. One slot is enough for the render path, which asks the same
        // group about the same user five times over.
        $request = request();
        $identifier = $user?->getAuthIdentifier();
        $key = match (true) {
            $user === null => 'guest',
            is_int($identifier), is_string($identifier) => 'user:'.$identifier,
            default => 'user-object:'.spl_object_id($user),
        };

        if ($this->visibleChildrenMemo !== null
            && $this->visibleChildrenMemo[0] === $request
            && $this->visibleChildrenMemo[1] === $key) {
            return $this->visibleChildrenMemo[2];
        }

        $visible = $this->activeChildren
            ->filter(fn (self $child): bool => $child->isVisibleTo($user))
            ->values();

        $this->visibleChildrenMemo = [$request, $key, $visible];

        return $visible;
    }

    /**
     * A `timestamptz` value comes back in the session zone; hand it out in
     * PHP's default zone (`app.timezone`), the way a naive column always did.
     *
     * CarbonInterface, not Carbon: an app may switch the Date factory to
     * CarbonImmutable.
     */
    protected function asDateTime(mixed $value): CarbonInterface
    {
        return parent::asDateTime($value)->setTimezone(date_default_timezone_get());
    }

    protected static function booted(): void
    {
        $flushCache = fn () => app(TopbarMenu::class)->flushCache();

        static::saved($flushCache);
        static::deleted($flushCache);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'route_parameters' => 'array',
            'visibility' => 'array',
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /**
     * A path reduced to what "the same page" means: no trailing slash, and the
     * root spelled one way.
     *
     * The two sides used to be a stored URL and `request()->url()` compared
     * whole, which meant a relative link could never match an absolute request
     * URL — and this package's own seeder writes two of them (`/telescope`,
     * `/horizon`), so the demo menu never highlighted anything. Comparing paths
     * also drops the differences that are not differences: a fragment (which
     * `strtok($url, '?')` never removed), a host spelled in another case, an
     * explicit `:443`, and http against https.
     *
     * The request side comes from getRequestUri() rather than getPathInfo()
     * because an app served from a sub-directory has that prefix in its URLs,
     * and therefore in the stored link too.
     */
    protected static function comparablePath(string $path): string
    {
        $path = rtrim($path, '/');

        return $path === '' ? '/' : $path;
    }

    protected function determineIsActive(): bool
    {
        if ($this->type === self::TYPE_ROUTE) {
            return filled($this->route)
                && Route::has($this->route)
                && request()->routeIs($this->route);
        }

        $url = $this->resolveUrl();

        if ($url === null) {
            return false;
        }

        // The host half of the question is pointsAtCurrentHost()'s, so the two
        // cannot disagree about the same item — they used to. It answers true
        // for a relative URL (same origin by construction), false for a link to
        // another host, and false for `mailto:`/`tel:`, which are not pages.
        if (! $this->pointsAtCurrentHost()) {
            return false;
        }

        $parts = parse_url($url);

        if ($parts === false) {
            return false;
        }

        return static::comparablePath($parts['path'] ?? '')
            === static::comparablePath((string) parse_url(request()->getRequestUri(), PHP_URL_PATH));
    }

    /**
     * The uncached answer — see pointsAtCurrentHost() for the decision tree.
     */
    protected function determinePointsAtCurrentHost(): bool
    {
        // An explicit type guard, not a side effect of route() generating
        // current-host URLs: hiding a route item must never happen, even when
        // the key was planted on one through a seeder or import.
        if ($this->type === self::TYPE_ROUTE) {
            return false;
        }

        $url = $this->resolveUrl();

        if (blank($url)) {
            return false;
        }

        $parts = parse_url((string) $url);

        if ($parts === false) {
            return false;
        }

        $host = $parts['host'] ?? null;

        if ($host !== null) {
            $request = request();

            return static::normalizeHost($host, $parts['port'] ?? null)
                === static::normalizeHost($request->getHost(), (int) $request->getPort() ?: null);
        }

        return ! isset($parts['scheme']);
    }

    /**
     * isStorableFaviconData() for THIS record's stored value, computed once.
     *
     * That check is an anchored regex plus a base64 decode over a column that
     * holds up to `favicon_max_bytes` of image — 87 KB of base64 at the default
     * cap — and it ran on every render of every item, twice per page because the
     * menu renders twice. The memo carries the value it judged, so changing the
     * attribute invalidates it.
     */
    protected function hasStorableFaviconData(): bool
    {
        $value = $this->favicon_data;

        if ($this->faviconDataMemo !== null && $this->faviconDataMemo[0] === $value) {
            return $this->faviconDataMemo[1];
        }

        $verdict = static::isStorableFaviconData($value);

        $this->faviconDataMemo = [$value, $verdict];

        return $verdict;
    }

    /**
     * Normalize a host for the current-domain comparison: hosts differing only
     * in case, a trailing dot, a `www.` prefix, punycode vs unicode spelling,
     * or IPv6 zero-compression identify the same service. Subdomains stay
     * significant. The port is part of the identity only when it is
     * non-standard — 80/443 and an absent port are equivalent, while
     * localhost:8000 and localhost:8001 are two different services (a dev
     * fleet on ports of one host must not all hide).
     */
    protected static function normalizeHost(string $host, ?int $port): string
    {
        $host = rtrim(strtolower($host), '.');

        // An IPv6 literal (bracketed by parse_url and Request::getHost alike)
        // spells one address many ways — `[::1]` vs `[0:0:0:0:0:0:0:1]` — so
        // canonicalize through the binary form. A colon never appears in a
        // DNS name, so this branch and the name logic below are disjoint.
        $bare = trim($host, '[]');

        if (str_contains($bare, ':') && filter_var($bare, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $host = '['.inet_ntop((string) inet_pton($bare)).']';
        } else {
            // Non-transitional UTS #46, matching how browsers resolve the host
            // (WHATWG URL): deviation characters like `ß` keep their punycode
            // identity instead of being folded to `ss`. Explicit flags pin this
            // across the ICU builds consumers run on. idn_to_ascii() always
            // exists: without ext-intl it is symfony/polyfill-intl-idn, which
            // laravel/framework installs through symfony/mime.
            $ascii = idn_to_ascii($host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);

            // Fail open: a host idn_to_ascii cannot convert is compared as-is
            // rather than breaking the whole visibility check.
            if (is_string($ascii) && $ascii !== '') {
                $host = $ascii;
            }

            if (str_starts_with($host, 'www.')) {
                $host = substr($host, 4);
            }
        }

        if ($port !== null && $port !== 80 && $port !== 443) {
            $host .= ':'.$port;
        }

        return $host;
    }

    /**
     * safeIconName() for THIS record's stored value, computed once.
     *
     * Validating a name means asking blade-icons to render it, which reaches the
     * icon-set resolver and the filesystem behind it.
     */
    protected function safeIcon(): ?string
    {
        $value = $this->icon;

        if ($this->safeIconMemo !== null && $this->safeIconMemo[0] === $value) {
            return $this->safeIconMemo[1];
        }

        $name = static::safeIconName($value);

        $this->safeIconMemo = [$value, $name];

        return $name;
    }

    /**
     * The image type of a byte string, by content: magic numbers for the raster
     * formats, markup for SVG. Null for anything not on FAVICON_DATA_TYPES.
     */
    protected static function sniffImageType(string $bytes): ?string
    {
        // getimagesizefromstring() covers the raster formats portably: it reads
        // the header only and lives in ext/standard, so unlike finfo it needs no
        // extension at all.
        $size = @getimagesizefromstring($bytes);

        if (is_array($size)) {
            $type = strtolower($size['mime']);

            if (in_array($type, self::FAVICON_DATA_TYPES, true)) {
                return $type;
            }
        }

        // Container signatures for files getimagesizefromstring() recognises
        // only when it can read their dimensions: AVIF (detected since PHP 8.1,
        // but not every encoder's box layout) and WebP variants it does not
        // know fall through to here. RIFF….WEBP, and an ISO-BMFF box whose
        // brand is `avif`.
        if (str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP') {
            return 'image/webp';
        }

        if (substr($bytes, 4, 4) === 'ftyp' && in_array(substr($bytes, 8, 4), ['avif', 'avis'], true)) {
            return 'image/avif';
        }

        // SVG: XML with an <svg> root. The check is on the element name, so a
        // text file merely mentioning "svg" is not accepted.
        //
        // The window has to clear the preamble a real icon carries, not just an
        // XML declaration: an SVG exported from Illustrator or Figma leads with
        // a generator comment and a DOCTYPE, which routinely pushes `<svg>` past
        // the first kilobyte — and that file is exactly the `favicon.svg` this
        // whole feature exists to store. Bounded rather than unbounded so a
        // multi-megabyte document is still not fully scanned.
        if (preg_match('/<svg[\s>]/i', substr($bytes, 0, self::SVG_SNIFF_BYTES)) === 1) {
            return 'image/svg+xml';
        }

        return null;
    }

    /**
     * Wrap a CASE expression of scopeTreeOrdered() for orderBy(). Laravel types
     * raw SQL as literal-string so that input cannot reach it; these strings
     * are assembled from the grammar's own wrap() of fixed column names, which
     * no static analyser can see as literal.
     *
     * @return Expression<float|int|literal-string>
     */
    private static function orderExpression(string $sql): Expression
    {
        // @phpstan-ignore argument.type (identifiers come from Grammar::wrap(), never from input)
        return new Expression($sql);
    }
}

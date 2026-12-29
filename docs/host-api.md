# RetroBB plugin API reference

Short map of the host APIs this plugin uses. Host core lives in `../RetroBB`; the full cookbook is
`../RetroBB/plugins/hello-world/bootstrap.php`.

## Install and lifecycle

- A plugin directory lives at `plugins/<id>/`; `plugin.json` must be a JSON object whose `id` equals the folder name, and `bootstrap.php` must exist. Core skips invalid folders.
- Tables come from `migrations/*.sql` (MySQL 8 syntax), applied by `bin/migrate.php` and tracked per plugin in `plugin_migrations`. Keep the bootstrap non-fatal with a `try { ... } catch (\Throwable $t) { error_log(...); }` wrapper.
- Settings keys are namespaced `<plugin-id>.<key>`; read them with `plugin_setting('<id>', '<key>', $default)` or `setting('<id>.<key>')`.
- Lifecycle actions: `plugin_enabled`, `plugin_disabled`, `plugin_uninstalled` (each receives the plugin name).

## Routing and hooks

```php
use RetroBB\Core\Hooks;
Hooks::add_action('routes', [MyPlugin::class, 'registerRoutes']);
Hooks::add_template_hook('nav_links', __DIR__ . '/views/nav.php');
```

- `routes` passes the core `Router`; register with `$router->get('#^/path$#', $handler)` / `->post(...)`. Routes run after core routes, so core wins collisions. Regex captures become handler arguments.
- Template hooks: `nav_links`, `userbox`, `profile_after`, `postbit_user`, `admin_nav`, `admin_dashboard`. Partials receive variables via `extract()` and can use global helpers such as `e()`, `url()`, `username_html()`, `time_html()`, `board_name()`.
- Filters: `post_username_html` (username output everywhere), `post_body_html` (after BBCode rendering).
- `page_users` action fires once per page with `($context, $userIds)` for batch-loading per-user plugin data.

## Request gates and CSRF

- `Auth::user()`, `Auth::check()`, `Auth::isAdmin()`, `Auth::isMod()`, `Auth::isVerified()`.
- `Guard::requireLogin($next)` redirects guests to `/login?next=...`.
- `Guard::csrf($cancel)` checks the posted `csrf` token; call it first in every POST handler. The form emits `Csrf::field()`.
- `Guard::requireVerified()` enforces confirmed email, then MFA enrollment when the board policy names the account. This is the same gate forum posting uses.
- `Guard::requireModerator()`, `requireAdmin()`, `requireSuper()`; `Guard::forbidden($message)`, `Guard::notFound($path)`, `Guard::flashThenReturn($path, $message)`. Guard ends the request itself; don't write status codes or `exit` in plugin controllers.

## BBCode, database and throttle

- Render on write with `PostBody::render($bbcode)` and store the result in `body_html`; display on read with `PostBody::display($bbcode, $html)`. Core handles escaping, link allowlist, mentions and the `post_body_html` filter.
- `Db::pdo()` returns the shared PDO (prepared statements, utf8mb4). `Db::transact(fn)` commits its own transaction or joins an active one.
- `Settings::int('flood_seconds')` reads the board-wide throttle. `RetroBB\Models\Topic::floodWait($userId, Auth::isMod())` applies it against forum posts; `Post::secondsSinceLastPost($userId)` is the raw timestamp lookup. Staff (`mod`/`admin`) bypass it.
- `Settings::int()` and `setting()` read board settings; feature flags use `feature($name)`.

## Rendering plugin pages

Core `View::render()` resolves only core `views/`. A plugin page helper buffers its own view and includes the core layout:

```php
ob_start();
require PLUGIN_DIR . '/views/' . $view . '.php';
$content = (string) ob_get_clean();
$pageTitle = $title . ' — ' . board_name();
$layout = PLUGIN_ROOT . '/views/layout.php';
if (is_file($layout)) {
    require $layout;
} else {
    echo $content; // stub test harness has no core layout
}
```

`PLUGIN_ROOT` is `dirname(__DIR__, 2)` from `plugins/<id>/bootstrap.php`. The layout expects `$content` and `$pageTitle` (optional `$metaDesc`, `$canonical`). Use `RetroBB\Core\View::partial('partials/bbtoolbar')` for the BBCode composer toolbar.

## Testing

- `tests/smoke.php` stubs the core classes on SQLite, loads the real `bootstrap.php`, applies `migrations/*.sql` (translating `INT AUTO_INCREMENT PRIMARY KEY` to SQLite), and drives routes and views. Run via `scripts/check.sh`.
- `scripts/live-smoke.sh` creates a disposable RetroBB worktree from `origin/main`, starts a real MySQL test board with `scripts/testenv.sh`, installs this plugin at `plugins/<id>`, runs `tests/live.py` over HTTP using `_webtest.py`, and tears everything down.
- Seed login on the live test board: `admin / admin123` (super admin); members `dialup_dan`, `Guest_2003` with `password123`.

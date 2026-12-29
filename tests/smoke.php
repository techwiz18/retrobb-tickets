<?php
declare(strict_types=1);

// tickets smoke test: stub RetroBB core, back Db with SQLite, drive the REAL
// bootstrap wiring (hooks + routes), migration SQL and views. Run:
// docker run --rm -v $PWD:/p -w /p composer:2 php tests/smoke.php

namespace {
    class TestRedirect extends \Exception {
        public function __construct(public string $to) { parent::__construct('redirect:' . $to); }
    }
    class TestRefused extends \Exception {}
    class TestForbidden extends \Exception {}
    class TestNotFound extends \Exception {}
}

namespace RetroBB\Core {
    class Hooks
    {
        /** @var array<string,callable[]> */
        public static array $actions = [];
        /** @var array<string,string[]> */
        public static array $templates = [];
        /** @var array<string,callable[]> */
        public static array $filters = [];
        public static function add_action(string $h, callable $cb, int $p = 10): void { self::$actions[$h][] = $cb; }
        public static function add_filter(string $h, callable $cb, int $p = 10): void { self::$filters[$h][] = $cb; }
        public static function add_template_hook(string $loc, string $file): void { self::$templates[$loc][] = $file; }
        public static function do_action(string $h, ...$args): void { foreach (self::$actions[$h] ?? [] as $cb) { $cb(...$args); } }
        public static function apply_filters(string $h, mixed $v, ...$args): mixed { foreach (self::$filters[$h] ?? [] as $cb) { $v = $cb($v, ...$args); } return $v; }
        public static function render_template_hook(string $loc, array $vars = []): void
        {
            foreach (self::$templates[$loc] ?? [] as $f) { extract($vars, EXTR_SKIP); require $f; }
        }
    }
    class Db
    {
        public static ?\PDO $pdo = null;
        public static function pdo(): \PDO { return self::$pdo; }
        public static function transact(callable $fn): mixed
        {
            $pdo = self::pdo();
            if ($pdo->inTransaction()) { return $fn(); }
            $pdo->beginTransaction();
            try { $r = $fn(); $pdo->commit(); return $r; }
            catch (\Throwable $t) { if ($pdo->inTransaction()) { $pdo->rollBack(); } throw $t; }
        }
    }
    class Auth
    {
        public static ?array $user = null;
        public static function startSession(bool $c = true): bool { return true; }
        public static function user(): ?array { return self::$user; }
        public static function check(): bool { return self::$user !== null; }
        public static function isAdmin(): bool { return (self::$user['user_group'] ?? '') === 'admin'; }
        public static function isMod(): bool { return in_array(self::$user['user_group'] ?? '', ['admin', 'mod'], true); }
        public static function isVerified(): bool { return self::$user !== null && (int) (self::$user['email_verified'] ?? 1) === 1; }
    }
    class Csrf
    {
        public static string $token = 't';
        public static function field(): string { return '<input type="hidden" name="csrf" value="' . self::$token . '">'; }
        public static function verify(?string $t): bool { return $t !== null && hash_equals(self::$token, $t); }
    }
    class Router
    {
        public static string $path = '/';
        public static function currentPath(): string { return self::$path; }
    }
    class Settings
    {
        /** @var array<string,int> */
        public static array $values = ['flood_seconds' => 0];
        public static function int(string $key): int { return (int) (self::$values[$key] ?? 0); }
    }
    class View
    {
        public static function partial(string $t, array $v = []): void
        {
            if ($t === 'partials/bbtoolbar') { echo '<div class="bbtoolbar"></div>'; }
        }
        public static function render(string $t, array $v = [], ?string $l = 'layout'): void {}
    }
    class BBCode
    {
        public static function toHtml(string $bbcode): string
        {
            $html = htmlspecialchars($bbcode, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html = (string) preg_replace('/\[b\](.*?)\[\/b\]/is', '<strong>$1</strong>', $html);
            $html = (string) preg_replace('/\[i\](.*?)\[\/i\]/is', '<em>$1</em>', $html);
            return '<p>' . nl2br($html) . '</p>';
        }
    }
    class PostBody
    {
        public static int $renderCalls = 0;
        public static int $displayCalls = 0;
        public static function render(string $bbcode): string { self::$renderCalls++; return BBCode::toHtml($bbcode); }
        public static function display(string $bbcode, string $html): string
        {
            self::$displayCalls++;
            return $html !== '' ? $html : self::render($bbcode);
        }
    }
    class Guard
    {
        public static function requireLogin(string $next = ''): void
        {
            if (Auth::check()) { return; }
            $to = self::localPath($next !== '' ? $next : Router::currentPath());
            throw new \TestRedirect('/login?next=' . rawurlencode($to));
        }
        public static function requireVerified(): void
        {
            if (!Auth::isVerified()) {
                $_SESSION['flash_error'] = 'Verify your email address before posting. Request a new link below.';
                throw new \TestRedirect('/verify-email');
            }
            if (\RetroBB\Models\Mfa::enrollmentRequired(Auth::user())) {
                throw new \TestRedirect('/settings/security');
            }
        }
        public static function csrf(string $cancel = '/'): void
        {
            $token = $_POST['csrf'] ?? null;
            if (!Csrf::verify(is_string($token) ? $token : null)) {
                throw new \TestRefused('CSRF mismatch');
            }
        }
        public static function forbidden(string $message = ''): never { throw new \TestForbidden($message); }
        public static function notFound(string $path = ''): never { throw new \TestNotFound($path); }
        public static function flashThenReturn(string $path, string $message, bool $ok = false): never
        {
            $_SESSION[$ok ? 'flash_ok' : 'flash_error'] = $message;
            throw new \TestRedirect(self::localPath($path));
        }
        public static function localPath(?string $path, string $fallback = '/'): string
        {
            foreach ([$path, $fallback, '/'] as $candidate) {
                if (is_string($candidate) && $candidate !== '' && $candidate[0] === '/' && !str_starts_with($candidate, '//')) {
                    return $candidate;
                }
            }
            return '/';
        }
    }
}

namespace RetroBB\Models {
    class Post
    {
        public static function secondsSinceLastPost(int $userId): ?int
        {
            $st = \RetroBB\Core\Db::pdo()->prepare('SELECT created_at FROM posts WHERE user_id=? ORDER BY id DESC LIMIT 1');
            $st->execute([$userId]);
            $row = $st->fetch();
            if (!$row) { return null; }
            try { return max(0, time() - (new \DateTime((string) $row['created_at']))->getTimestamp()); }
            catch (\Throwable) { return null; }
        }
    }
    class Topic
    {
        public static function floodWait(int $userId, bool $isMod): int
        {
            if ($isMod) { return 0; }
            $secs = \RetroBB\Core\Settings::int('flood_seconds');
            if ($secs === 0) { return 0; }
            $since = Post::secondsSinceLastPost($userId);
            if ($since === null) { return 0; }
            return max(0, $secs - $since);
        }
    }
    class Mfa
    {
        public static string $policy = 'off';
        public static function enrollmentRequired(?array $user): bool
        {
            if (!$user) { return false; }
            $group = (string) ($user['user_group'] ?? '');
            return match (self::$policy) {
                'everyone' => true,
                'staff' => in_array($group, ['mod', 'admin'], true),
                'admins' => $group === 'admin',
                default => false,
            };
        }
    }
}

namespace {
    use Tickets\Ticket;
    use RetroBB\Core\Auth;
    use RetroBB\Core\Db;
    use RetroBB\Core\Hooks;
    use RetroBB\Core\PostBody;
    use RetroBB\Core\Router;
    use RetroBB\Core\Settings;
    use RetroBB\Models\Mfa;

    function e(?string $s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    function url(string $p): string { return $p; }
    function board_name(): string { return 'TestBB'; }
    function time_html(string $datetime): string { return e($datetime); }
    function username_html(array $user, bool $link = true): string { return e((string) ($user['username'] ?? '?')); }
    function redirect(string $u, int $c = 302): void { throw new TestRedirect($u); }

    class FakeRouter
    {
        /** @var array<int,array{0:string,1:string,2:callable}> */
        public array $routes = [];
        public function get(string $p, callable $h): void { $this->routes[] = ['GET', $p, $h]; }
        public function post(string $p, callable $h): void { $this->routes[] = ['POST', $p, $h]; }
        public function dispatch(string $method, string $path): void
        {
            foreach ($this->routes as [$m, $pattern, $handler]) {
                if ($m !== $method) { continue; }
                if (preg_match($pattern, $path, $matches)) {
                    array_shift($matches);
                    $handler(...array_values($matches));
                    return;
                }
            }
            throw new \RuntimeException("No route for $method $path");
        }
    }

    $fail = 0;
    function check(string $name, bool $cond): void
    {
        global $fail;
        echo ($cond ? 'PASS' : 'FAIL') . " $name\n";
        if (!$cond) { $fail++; }
    }
    function route(FakeRouter $router, string $method, string $path): array
    {
        Router::$path = $path;
        ob_start();
        try {
            $router->dispatch($method, $path);
            $out = (string) ob_get_clean();
            return ['out' => $out, 'ex' => null];
        } catch (\Throwable $e) {
            $out = (string) ob_get_clean();
            return ['out' => $out, 'ex' => $e];
        }
    }
    function postTicket(FakeRouter $router, string $subject, string $body, string $csrf = 't'): array
    {
        $_POST = ['csrf' => $csrf, 'subject' => $subject, 'body' => $body];
        return route($router, 'POST', '/support/new');
    }
    function ticketCount(): int
    {
        return (int) Db::pdo()->query('SELECT COUNT(*) FROM tickets')->fetchColumn();
    }
    function messageCount(): int
    {
        return (int) Db::pdo()->query('SELECT COUNT(*) FROM ticket_messages')->fetchColumn();
    }

    if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
    $_SESSION = [];

    // --- fixture setup: SQLite + real core tables needed by joins/flood ---
    $pdo = new \PDO('sqlite::memory:', null, null, [
        \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
        \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
    ]);
    Db::$pdo = $pdo;
    $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, username VARCHAR(50), user_group VARCHAR(20) DEFAULT \'member\', email_verified INT DEFAULT 1)');
    $pdo->exec('CREATE TABLE posts (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, created_at VARCHAR(32))');
    $pdo->exec('CREATE TABLE settings (`key` VARCHAR(100) PRIMARY KEY, `value` TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE plugin_migrations (`plugin` VARCHAR(100) NOT NULL, `file` VARCHAR(190) NOT NULL, PRIMARY KEY (`plugin`, `file`))');
    $pdo->exec("INSERT INTO users (id, username, user_group, email_verified) VALUES
        (1,'alice','member',1),(2,'bob','member',1),(3,'root','admin',1),
        (4,'mod','mod',1),(5,'una','member',0),(6,'fresh','member',1)");

    // --- real plugin migrations, tracked like RetroBB's Migrator ---
    $migrationFiles = glob(dirname(__DIR__) . '/migrations/*.sql') ?: [];
    sort($migrationFiles);
    $applied = 0;
    foreach ($migrationFiles as $file) {
        $stmtLines = array_filter(explode("\n", (string) file_get_contents($file)), fn($l) => !str_starts_with(trim($l), '--'));
        foreach (explode(';', implode("\n", $stmtLines)) as $stmt) {
            $stmt = trim($stmt);
            if ($stmt === '') { continue; }
            // MySQL AUTO_INCREMENT has no SQLite equivalent; translate it.
            $stmt = str_replace('INT AUTO_INCREMENT PRIMARY KEY', 'INTEGER PRIMARY KEY AUTOINCREMENT', $stmt);
            $pdo->exec($stmt);
        }
        $pdo->prepare('INSERT INTO plugin_migrations (`plugin`, `file`) VALUES (?, ?)')->execute(['tickets', basename($file)]);
        $applied++;
    }
    check('migrations exist and apply cleanly', $applied >= 1 && count($migrationFiles) === $applied);
    check('migration markers recorded once', (int) $pdo->query("SELECT COUNT(*) FROM plugin_migrations WHERE plugin='tickets'")->fetchColumn() === $applied);
    check('ticket tables created', (int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name IN ('tickets','ticket_messages')")->fetchColumn() === 2);

    require dirname(__DIR__) . '/bootstrap.php';

    // --- manifest + wiring ---
    $manifest = json_decode((string) file_get_contents(dirname(__DIR__) . '/plugin.json'));
    check('plugin.json is a JSON object', $manifest instanceof \stdClass);
    check('manifest identity is tickets', ($manifest->id ?? null) === 'tickets' && ($manifest->name ?? null) === 'tickets');
    check('manifest version is set', is_string($manifest->version ?? null) && $manifest->version !== '');
    check('bootstrap file exists', is_file(dirname(__DIR__) . '/bootstrap.php'));
    check('routes hook registered', isset(Hooks::$actions['routes'][0]));
    check('nav_links template hook registered', isset(Hooks::$templates['nav_links']));

    $router = new FakeRouter();
    Hooks::do_action('routes', $router);
    $patterns = array_map(fn($r) => $r[0] . ' ' . $r[1], $router->routes);
    check('support routes registered', in_array('GET #^/support$#', $patterns, true)
        && in_array('GET #^/support/new$#', $patterns, true)
        && in_array('POST #^/support/new$#', $patterns, true)
        && in_array('GET #^/support/(\\d+)$#', $patterns, true));
    $postRoutes = array_filter($router->routes, fn($r) => $r[0] === 'POST');
    check('the only POST route is opening a ticket', count($postRoutes) === 1 && $postRoutes[array_key_first($postRoutes)][1] === '#^/support/new$#');

    // --- navigation link ---
    Auth::$user = null;
    ob_start();
    Hooks::render_template_hook('nav_links', []);
    $guestNav = (string) ob_get_clean();
    check('nav hides Support from guests', !str_contains($guestNav, '/support'));
    $alice = ['id' => 1, 'username' => 'alice', 'user_group' => 'member', 'email_verified' => 1];
    $bob = ['id' => 2, 'username' => 'bob', 'user_group' => 'member', 'email_verified' => 1];
    $mod = ['id' => 4, 'username' => 'mod', 'user_group' => 'mod', 'email_verified' => 1];
    $root = ['id' => 3, 'username' => 'root', 'user_group' => 'admin', 'email_verified' => 1];
    $una = ['id' => 5, 'username' => 'una', 'user_group' => 'member', 'email_verified' => 0];
    $fresh = ['id' => 6, 'username' => 'fresh', 'user_group' => 'member', 'email_verified' => 1];
    Auth::$user = $alice;
    ob_start();
    Hooks::render_template_hook('nav_links', []);
    $memberNav = (string) ob_get_clean();
    check('nav shows Support to signed-in Members', str_contains($memberNav, 'href="/support"') && str_contains($memberNav, '>Support<'));

    // --- guest is sent to login ---
    Auth::$user = null;
    $r = route($router, 'GET', '/support');
    check('guest list redirects to login', $r['ex'] instanceof TestRedirect && str_starts_with($r['ex']->to, '/login?next='));
    $r = route($router, 'GET', '/support/new');
    check('guest form redirects to login', $r['ex'] instanceof TestRedirect && str_starts_with($r['ex']->to, '/login?next='));

    // --- validation: invalid input refused with an error, nothing saved ---
    Auth::$user = $alice;
    Settings::$values['flood_seconds'] = 0;
    Mfa::$policy = 'off';
    $invalid = [
        'subject too short' => ['ab', 'hello', 'Subject must be 3–120 characters.'],
        'subject too long' => [str_repeat('a', 121), 'hello', 'Subject must be 3–120 characters.'],
        'message too short' => ['Valid subject', 'x', 'Ticket message must be 2–20000 characters.'],
        'message too long' => ['Valid subject', str_repeat('x', 20001), 'Ticket message must be 2–20000 characters.'],
        'blank input' => ['   ', '   ', 'Subject must be 3–120 characters.'],
    ];
    foreach ($invalid as $label => [$subject, $body, $expectedError]) {
        $beforeT = ticketCount();
        $beforeM = messageCount();
        $r = postTicket($router, $subject, $body);
        check("$label refused with error, nothing saved",
            $r['ex'] === null
            && str_contains($r['out'], $expectedError)
            && ticketCount() === $beforeT
            && messageCount() === $beforeM);
    }

    // --- non-string POST fields are refused, not cast to "Array" ---
    $beforeT = ticketCount();
    $beforeM = messageCount();
    $_POST = ['csrf' => 't', 'subject' => ['Array'], 'body' => ['Array']];
    $r = route($router, 'POST', '/support/new');
    check('array POST fields refused, nothing saved',
        $r['ex'] === null
        && str_contains($r['out'], 'Subject must be 3–120 characters.')
        && ticketCount() === $beforeT
        && messageCount() === $beforeM);

    // --- CSRF refusal on the POST route ---
    $beforeT = ticketCount();
    $beforeM = messageCount();
    $r = postTicket($router, 'CSRF ticket', 'Should not save', 'bad');
    check('bad CSRF token refused, nothing saved',
        $r['ex'] instanceof TestRefused
        && ticketCount() === $beforeT
        && messageCount() === $beforeM);

    // --- verification gate: confirmed email ---
    Auth::$user = $una;
    $_SESSION = [];
    $beforeT = ticketCount();
    $beforeM = messageCount();
    $r = postTicket($router, 'Unverified ticket', 'Should not save');
    check('unverified Member redirected to verify-email, nothing saved',
        $r['ex'] instanceof TestRedirect
        && $r['ex']->to === '/verify-email'
        && stripos((string) ($_SESSION['flash_error'] ?? ''), 'verify') !== false
        && ticketCount() === $beforeT
        && messageCount() === $beforeM);

    // --- verification gate: MFA enrollment policy names the account ---
    Auth::$user = $alice;
    Mfa::$policy = 'everyone';
    $beforeT = ticketCount();
    $beforeM = messageCount();
    $r = postTicket($router, 'MFA member ticket', 'Should not save');
    check('MFA-policy Member sent to enrollment, nothing saved',
        $r['ex'] instanceof TestRedirect
        && $r['ex']->to === '/settings/security'
        && ticketCount() === $beforeT
        && messageCount() === $beforeM);
    Auth::$user = $root;
    Mfa::$policy = 'admins';
    $beforeT = ticketCount();
    $r = postTicket($router, 'MFA admin ticket', 'Should not save');
    check('MFA-policy admin sent to enrollment, nothing saved',
        $r['ex'] instanceof TestRedirect
        && $r['ex']->to === '/settings/security'
        && ticketCount() === $beforeT);
    Mfa::$policy = 'off';
    Auth::$user = $alice;

    // --- GET form renders the composer ---
    $r = route($router, 'GET', '/support/new');
    check('new ticket form renders fields and CSRF',
        $r['ex'] === null
        && str_contains($r['out'], 'Open a ticket')
        && str_contains($r['out'], 'name="subject"')
        && str_contains($r['out'], 'name="body"')
        && str_contains($r['out'], 'name="csrf"')
        && str_contains($r['out'], 'Open ticket'));

    // --- valid opening: saved, BBCode rendered, redirect to Ticket page ---
    $renderBefore = PostBody::$renderCalls;
    $body = 'Hello [b]world[/b] <script>alert(1)</script>';
    $r = postTicket($router, 'Cannot log in', $body);
    $aliceTicketId = (int) $pdo->query('SELECT MAX(id) FROM tickets')->fetchColumn();
    $ticketRow = $pdo->query('SELECT * FROM tickets WHERE id=' . $aliceTicketId)->fetch();
    $messageRow = $pdo->query('SELECT * FROM ticket_messages WHERE ticket_id=' . $aliceTicketId)->fetch();
    check('valid opening redirects to the Ticket', $r['ex'] instanceof TestRedirect && $r['ex']->to === '/support/' . $aliceTicketId);
    check('Ticket row saved for Opener', $ticketRow && (int) $ticketRow['user_id'] === 1 && $ticketRow['subject'] === 'Cannot log in');
    check('opening Ticket message saved through BBCode pipeline',
        $messageRow
        && (int) $messageRow['user_id'] === 1
        && $messageRow['body_bbcode'] === $body
        && str_contains((string) $messageRow['body_html'], '<strong>world</strong>')
        && str_contains((string) $messageRow['body_html'], '&lt;script&gt;')
        && !str_contains((string) $messageRow['body_html'], '<script>')
        && PostBody::$renderCalls > $renderBefore);
    check('success flash set', ($_SESSION['flash_ok'] ?? '') === 'Ticket opened.');
    unset($_SESSION['flash_ok']);

    // --- Member list shows own Tickets only ---
    Auth::$user = $bob;
    $r = postTicket($router, 'Bob private ticket', 'Bob secret body');
    $bobTicketId = (int) $pdo->query('SELECT MAX(id) FROM tickets')->fetchColumn();
    check('second Member opens their own Ticket', $r['ex'] instanceof TestRedirect && $r['ex']->to === '/support/' . $bobTicketId);

    Auth::$user = $alice;
    $r = route($router, 'GET', '/support');
    check('list shows own Ticket and link',
        $r['ex'] === null
        && str_contains($r['out'], 'Cannot log in')
        && str_contains($r['out'], '/support/' . $aliceTicketId)
        && str_contains($r['out'], '/support/new'));
    check('list hides another Member\'s Ticket', !str_contains($r['out'], 'Bob private ticket'));

    Auth::$user = $bob;
    $r = route($router, 'GET', '/support');
    check('other Member list shows their own Ticket only',
        $r['ex'] === null
        && str_contains($r['out'], 'Bob private ticket')
        && !str_contains($r['out'], 'Cannot log in'));

    // --- view a Ticket: Subject + opening Ticket message rendered ---
    Auth::$user = $alice;
    $displayBefore = PostBody::$displayCalls;
    $r = route($router, 'GET', '/support/' . $aliceTicketId);
    check('Ticket page shows Subject and rendered opening message',
        $r['ex'] === null
        && str_contains($r['out'], 'Cannot log in')
        && str_contains($r['out'], '<strong>world</strong>')
        && str_contains($r['out'], '&lt;script&gt;')
        && !str_contains($r['out'], '<script>')
        && PostBody::$displayCalls > $displayBefore);

    Auth::$user = $bob;
    $r = route($router, 'GET', '/support/' . $bobTicketId);
    check('Opener views their own Ticket', $r['ex'] === null && str_contains($r['out'], 'Bob secret body'));

    // --- another Member cannot view a Ticket they did not open ---
    Auth::$user = $alice;
    $r = route($router, 'GET', '/support/' . $bobTicketId);
    check('non-Opener Member refused another Ticket',
        $r['ex'] instanceof TestNotFound && !str_contains($r['out'], 'Bob private ticket') && !str_contains($r['out'], 'Bob secret body'));
    Auth::$user = $bob;
    $r = route($router, 'GET', '/support/' . $aliceTicketId);
    check('non-Opener Member refused the reverse direction',
        $r['ex'] instanceof TestNotFound && !str_contains($r['out'], 'Cannot log in'));

    // --- guest sent to login on a Ticket page ---
    Auth::$user = null;
    $r = route($router, 'GET', '/support/' . $aliceTicketId);
    check('guest Ticket page redirects to login', $r['ex'] instanceof TestRedirect && str_starts_with($r['ex']->to, '/login?next='));

    // --- flood throttle: shared board setting + posts, Staff bypass ---
    Auth::$user = $fresh;
    Settings::$values['flood_seconds'] = 30;
    $beforeThrottle = ticketCount();
    $pdo->prepare('INSERT INTO posts (user_id, created_at) VALUES (?, ?)')->execute([6, date('Y-m-d H:i:s')]);
    $r = postTicket($router, 'Blocked by recent post', 'Should not save');
    check('recent forum post throttles opening a Ticket',
        $r['ex'] === null
        && str_contains($r['out'], 'Slow down')
        && ticketCount() === $beforeThrottle);
    $pdo->exec('DELETE FROM posts WHERE user_id=6');

    $r = postTicket($router, 'Fresh first ticket', 'First message');
    $freshTicketId = (int) $pdo->query('SELECT MAX(id) FROM tickets')->fetchColumn();
    check('first Ticket unthrottled when no recent post', $r['ex'] instanceof TestRedirect && $r['ex']->to === '/support/' . $freshTicketId);
    $countAfterFirst = ticketCount();
    $r = postTicket($router, 'Fresh second ticket', 'Second message');
    check('second Ticket within flood window refused',
        $r['ex'] === null
        && str_contains($r['out'], 'Slow down')
        && ticketCount() === $countAfterFirst);

    // Staff bypasses the same throttle (recent post and recent Ticket message).
    Auth::$user = $root;
    $pdo->prepare('INSERT INTO posts (user_id, created_at) VALUES (?, ?)')->execute([3, date('Y-m-d H:i:s')]);
    $beforeStaff = ticketCount();
    $r1 = postTicket($router, 'Staff ticket one', 'First staff message');
    $r2 = postTicket($router, 'Staff ticket two', 'Second staff message');
    check('Staff bypass flood throttle',
        $r1['ex'] instanceof TestRedirect
        && $r2['ex'] instanceof TestRedirect
        && ticketCount() === $beforeStaff + 2);
    Auth::$user = $mod;
    $r1 = postTicket($router, 'Mod ticket one', 'First mod message');
    $r2 = postTicket($router, 'Mod ticket two', 'Second mod message');
    check('Moderator bypass flood throttle',
        $r1['ex'] instanceof TestRedirect
        && $r2['ex'] instanceof TestRedirect
        && ticketCount() === $beforeStaff + 4);
    Settings::$values['flood_seconds'] = 0;
    $pdo->exec('DELETE FROM posts');

    // --- length boundaries accepted ---
    Auth::$user = $fresh;
    $r = postTicket($router, 'abc', 'hi');
    check('minimum Subject and Ticket message accepted', $r['ex'] instanceof TestRedirect);
    $maxBody = str_repeat('z', 20000);
    $r = postTicket($router, str_repeat('s', 120), $maxBody);
    $maxId = (int) $pdo->query('SELECT MAX(id) FROM tickets')->fetchColumn();
    $maxRow = $pdo->query('SELECT * FROM ticket_messages WHERE ticket_id=' . $maxId)->fetch();
    check('maximum Subject and Ticket message accepted', $r['ex'] instanceof TestRedirect && strlen((string) $maxRow['body_bbcode']) === 20000);

    echo $fail === 0 ? "ALL PASS\n" : "$fail FAILURES\n";
    exit($fail === 0 ? 0 : 1);
}

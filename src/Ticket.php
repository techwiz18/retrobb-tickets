<?php
declare(strict_types=1);

namespace Tickets;

use RetroBB\Core\Auth;
use RetroBB\Core\Db;
use RetroBB\Core\Guard;
use RetroBB\Core\PostBody;

/**
 * Support tickets: a private conversation between its Opener and Staff.
 * Issue #1 slice: open a Ticket, list your own Tickets, view one.
 */
class Ticket
{
    /** How many characters a Subject and a Ticket message may carry. */
    public const SUBJECT_MIN = 3;
    public const SUBJECT_MAX = 120;
    public const MESSAGE_MIN = 2;
    public const MESSAGE_MAX = 20000;

    public static function registerRoutes(object $r): void
    {
        $r->get('#^/support$#', function () { self::indexPage(); });
        $r->get('#^/support/new$#', function () { self::newForm(); });
        $r->post('#^/support/new$#', function () { self::newSubmit(); });
        $r->get('#^/support/(\d+)$#', function ($id) { self::showPage((int) $id); });
    }

    public static function indexPage(): void
    {
        Guard::requireLogin('/support');
        $me = Auth::user();
        self::page('index', [
            'tickets' => self::listFor((int) $me['id']),
        ], 'Support');
    }

    public static function newForm(): void
    {
        Guard::requireLogin('/support/new');
        self::renderForm('', '', null);
    }

    public static function newSubmit(): void
    {
        Guard::requireLogin('/support/new');
        Guard::csrf('/support/new');
        Guard::requireVerified();
        $me = Auth::user();
        $subject = is_string($_POST['subject'] ?? null) ? $_POST['subject'] : '';
        $body = is_string($_POST['body'] ?? null) ? $_POST['body'] : '';
        $res = self::create((int) $me['id'], $subject, $body);
        if (!$res['ok']) {
            self::renderForm($subject, $body, $res['error']);
            return;
        }
        $_SESSION['flash_ok'] = 'Ticket opened.';
        redirect(url('/support/' . (int) $res['id']));
    }

    public static function showPage(int $id): void
    {
        Guard::requireLogin('/support/' . $id);
        $me = Auth::user();
        $ticket = self::findFor($id, (int) $me['id']);
        if (!$ticket) {
            Guard::notFound('/support/' . $id);
        }
        self::page('show', [
            'ticket' => $ticket,
            'messages' => self::messages($id),
        ], $ticket['subject'] . ' — Support');
    }

    /**
     * Open a Ticket and its opening Ticket message.
     *
     * @return array{ok:bool,id?:int,error?:string}
     */
    public static function create(int $userId, string $subject, string $body): array
    {
        if ($userId <= 0) {
            return ['ok' => false, 'error' => 'Not logged in.'];
        }
        $subject = trim($subject);
        $body = trim($body);
        if (mb_strlen($subject) < self::SUBJECT_MIN || mb_strlen($subject) > self::SUBJECT_MAX) {
            return ['ok' => false, 'error' => sprintf('Subject must be %d–%d characters.', self::SUBJECT_MIN, self::SUBJECT_MAX)];
        }
        if (mb_strlen($body) < self::MESSAGE_MIN || mb_strlen($body) > self::MESSAGE_MAX) {
            return ['ok' => false, 'error' => sprintf('Ticket message must be %d–%d characters.', self::MESSAGE_MIN, self::MESSAGE_MAX)];
        }
        $wait = self::floodWait($userId);
        if ($wait > 0) {
            return ['ok' => false, 'error' => "Slow down — please wait $wait more second(s)."];
        }
        $pdo = Db::pdo();
        return Db::transact(function () use ($pdo, $userId, $subject, $body): array {
            $now = date('Y-m-d H:i:s');
            $pdo->prepare('INSERT INTO tickets (user_id, subject, created_at) VALUES (?,?,?)')
                ->execute([$userId, $subject, $now]);
            $tid = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO ticket_messages (ticket_id, user_id, body_bbcode, body_html, created_at) VALUES (?,?,?,?,?)')
                ->execute([$tid, $userId, $body, PostBody::render($body), $now]);
            return ['ok' => true, 'id' => $tid];
        });
    }

    /** Tickets opened by one Member, newest first. @return array<int,array> */
    public static function listFor(int $userId): array
    {
        $st = Db::pdo()->prepare('SELECT * FROM tickets WHERE user_id=? ORDER BY id DESC');
        $st->execute([$userId]);
        return $st->fetchAll();
    }

    /** One Ticket only when this Member is its Opener. */
    public static function findFor(int $id, int $userId): ?array
    {
        $st = Db::pdo()->prepare(
            'SELECT t.*, u.username AS opener FROM tickets t JOIN users u ON u.id=t.user_id WHERE t.id=? AND t.user_id=? LIMIT 1'
        );
        $st->execute([$id, $userId]);
        $row = $st->fetch();
        return $row ?: null;
    }

    /** @return array<int,array> Ticket messages in chronological order. */
    public static function messages(int $ticketId): array
    {
        $st = Db::pdo()->prepare(
            'SELECT m.*, u.username FROM ticket_messages m JOIN users u ON u.id=m.user_id WHERE m.ticket_id=? ORDER BY m.id ASC'
        );
        $st->execute([$ticketId]);
        return $st->fetchAll();
    }

    /**
     * Seconds this Member must still wait before opening a Ticket (0 = ok).
     * Shares the board's flood throttle (flood_seconds + recent forum posts)
     * and also counts the Member's own ticket messages. Staff bypass it.
     */
    public static function floodWait(int $userId): int
    {
        if (Auth::isMod()) {
            return 0;
        }
        $wait = \RetroBB\Models\Topic::floodWait($userId, false);
        $secs = \RetroBB\Core\Settings::int('flood_seconds');
        if ($secs <= 0) {
            return max(0, $wait);
        }
        try {
            $st = Db::pdo()->prepare('SELECT created_at FROM ticket_messages WHERE user_id=? ORDER BY id DESC LIMIT 1');
            $st->execute([$userId]);
            $last = $st->fetch();
        } catch (\Throwable $t) {
            error_log('tickets flood lookup failed: ' . $t->getMessage());
            // Cannot tell when the last message was: fail closed for the window.
            return max(0, $wait, $secs);
        }
        if ($last) {
            try {
                $since = max(0, time() - (new \DateTime((string) $last['created_at']))->getTimestamp());
                $wait = max($wait, $secs - $since);
            } catch (\Throwable $t) {
                error_log('tickets flood timestamp unreadable: ' . $t->getMessage());
                $wait = max($wait, $secs);
            }
        }
        return max(0, $wait);
    }

    private static function renderForm(string $subject, string $body, ?string $error): void
    {
        self::page('new', [
            'subject' => $subject,
            'body' => $body,
            'error' => $error,
        ], 'Open a ticket');
    }

    /** Render a plugin view inside the board chrome when core is available. */
    private static function page(string $view, array $vars, string $title): void
    {
        extract($vars, EXTR_SKIP);
        ob_start();
        require TICKETS_DIR . '/views/' . $view . '.php';
        $content = (string) ob_get_clean();
        $pageTitle = $title . ' — ' . board_name();
        $layout = TICKETS_ROOT . '/views/layout.php';
        if (is_file($layout)) {
            require $layout;
        } else {
            echo $content;
        }
    }
}

<?php
declare(strict_types=1);

// tickets bootstrap — loaded by RetroBB's plugin loader (core/Plugins.php).
// Tables come from migrations/*.sql (bin/migrate.php). Never fatal: a broken
// tickets plugin must not whitescreen the board.

namespace Tickets;

use RetroBB\Core\Hooks;

define('TICKETS_DIR', __DIR__);
define('TICKETS_ROOT', dirname(__DIR__, 2));

require_once __DIR__ . '/src/Ticket.php';

try {
    Hooks::add_action('routes', [Ticket::class, 'registerRoutes']);
    Hooks::add_template_hook('nav_links', __DIR__ . '/views/nav.php');
} catch (\Throwable $t) {
    error_log('tickets bootstrap failed: ' . $t->getMessage());
}

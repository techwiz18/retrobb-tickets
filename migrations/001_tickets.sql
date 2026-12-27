-- tickets tables. Applied once via bin/migrate.php, tracked in
-- plugin_migrations. Portable to SQLite (the smoke harness translates the
-- one MySQL-only auto-increment spelling).
CREATE TABLE IF NOT EXISTS tickets (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  subject VARCHAR(120) NOT NULL,
  created_at VARCHAR(32) NOT NULL
);
CREATE TABLE IF NOT EXISTS ticket_messages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT NOT NULL,
  user_id INT NOT NULL,
  body_bbcode MEDIUMTEXT NOT NULL,
  body_html MEDIUMTEXT NOT NULL,
  created_at VARCHAR(32) NOT NULL
);
CREATE INDEX idx_tickets_user ON tickets (user_id, id);
CREATE INDEX idx_ticket_messages_ticket ON ticket_messages (ticket_id, id);
CREATE INDEX idx_ticket_messages_user ON ticket_messages (user_id, id);

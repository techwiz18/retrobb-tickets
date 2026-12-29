#!/usr/bin/env python3
"""Live HTTP checks against a disposable RetroBB test board.

Run through scripts/live-smoke.sh (it builds the board from origin/main, copies
this plugin to plugins/<id>, sources storage/test.env, then calls this script
from the RetroBB worktree root).
"""
import json
import os
import re
import sys

sys.path.insert(0, os.path.join(os.getcwd(), 'scripts'))
from _webtest import session, get, post, request, csrf, login, sql  # noqa: E402

MANIFEST = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'plugin.json')
PLUGIN_ID = json.load(open(MANIFEST, encoding='utf-8'))['id']
if not re.fullmatch(r'[A-Za-z0-9_-]+', PLUGIN_ID):
    raise SystemExit('live: invalid plugin id %r' % PLUGIN_ID)

fails = 0


def check(name, cond, detail=''):
    global fails
    print(('PASS' if cond else 'FAIL') + ' ' + name + ((' :: ' + str(detail)) if (detail and not cond) else ''))
    if not cond:
        fails += 1


def one(query):
    out = sql(query)
    return out.splitlines()[0] if out else ''


def count(table):
    return int(one('SELECT COUNT(*) FROM ' + table))


# Real MySQL migration + schema.
check('migration recorded in plugin_migrations',
      int(one("SELECT COUNT(*) FROM plugin_migrations WHERE plugin='%s'" % PLUGIN_ID)) >= 1)
check('ticket tables exist in MySQL',
      one("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() "
          "AND table_name IN ('tickets','ticket_messages')") == '2')

# Real AdminCP enable path if the fresh board left the plugin staged off.
admin = session()
login(admin, 'admin', 'admin123')
if one("SELECT enabled FROM plugins WHERE name='%s'" % PLUGIN_ID) != '1':
    _, _, plugins_page = get(admin, '/admin/plugins')
    post(admin, '/admin/plugin/' + PLUGIN_ID, {'csrf': csrf(plugins_page)})
check('plugin is enabled', one("SELECT enabled FROM plugins WHERE name='%s'" % PLUGIN_ID) == '1')
st, _, plugins_page = get(admin, '/admin/plugins')
check('AdminCP Plugins lists this plugin as enabled',
      st == 200 and ('<b>%s</b>' % PLUGIN_ID) in plugins_page and '[on]' in plugins_page)
st, _, home = get(admin, '/')
check('signed-in nav shows Support link', st == 200 and 'href="/support"' in home and '>Support<' in home)

# Guests go to login.
guest = session(follow=False)
st, hdr, _ = request(guest, '/support')
check('guest /support redirects to login', st in (301, 302) and '/login?next=%2Fsupport' in hdr.get('Location', ''))
st, hdr, _ = request(guest, '/support/1')
check('guest /support/1 redirects to login', st in (301, 302) and '/login?next=%2Fsupport%2F1' in hdr.get('Location', ''))

# Deterministic member flow (flood and MFA policy off).
sql("UPDATE settings SET `value`='0' WHERE `key`='flood_seconds'")
sql("UPDATE settings SET `value`='off' WHERE `key`='mfa_policy'")
dan = session()
login(dan, 'dialup_dan', 'password123')
check('member login works', 'Log out' in get(dan, '/')[2])

st, _, form = get(dan, '/support/new')
check('new ticket form renders', st == 200 and 'name="subject"' in form and 'name="body"' in form and 'name="csrf"' in form)
tok = csrf(form)

before = count('tickets')
_, html = post(dan, '/support/new', {'csrf': tok, 'subject': 'ab', 'body': 'hello'})
check('short Subject refused with error, nothing saved',
      'Subject must be 3–120 characters.' in html and count('tickets') == before)
_, html = post(dan, '/support/new', {'csrf': tok, 'subject': 'x' * 121, 'body': 'hello'})
check('long Subject refused with error, nothing saved',
      'Subject must be 3–120 characters.' in html and count('tickets') == before)
_, html = post(dan, '/support/new', {'csrf': tok, 'subject': 'Valid subject', 'body': 'x'})
check('short Ticket message refused with error, nothing saved',
      'Ticket message must be 2–20000 characters.' in html and count('tickets') == before)
_, html = post(dan, '/support/new', {'csrf': 'bad', 'subject': 'CSRF test', 'body': 'hello'})
check('bad CSRF refused, nothing saved',
      ('Session expired' in html or 'security token expired' in html) and count('tickets') == before)

body_bb = 'Hello [b]live[/b] <script>alert(1)</script>\n\n[quote]quoted[/quote]'
url, html = post(dan, '/support/new', {'csrf': tok, 'subject': 'Live board ticket', 'body': body_bb})
match = re.search(r'/support/(\d+)$', url)
tid = match.group(1) if match else ''
check('valid Ticket redirects to its page', bool(tid) and 'Live board ticket' in html, url)
check('Ticket page renders BBCode and escapes script',
      'Live board ticket' in html and '<strong>live</strong>' in html and 'bbcode-quote' in html
      and '&lt;script&gt;' in html and '<script>alert(1)</script>' not in html)
row = one("SELECT t.subject, u.username, m.body_html FROM tickets t JOIN users u ON u.id=t.user_id "
          "JOIN ticket_messages m ON m.ticket_id=t.id WHERE t.id=%s" % tid).split('\t')
check('DB row belongs to Opener and stores rendered HTML',
      len(row) == 3 and row[0] == 'Live board ticket' and row[1] == 'dialup_dan'
      and '<strong>live</strong>' in row[2] and 'bbcode-quote' in row[2], row)

st, _, html = get(dan, '/support')
check('list shows own Ticket only', st == 200 and 'Live board ticket' in html and ('/support/' + tid) in html)
st, _, page = get(dan, '/support/' + tid)
check('Opener can view Ticket page', st == 200 and 'Live board ticket' in page and '<strong>live</strong>' in page)

# Other Member cannot list or view it.
bob = session()
login(bob, 'Guest_2003', 'password123')
st, _, html = get(bob, '/support')
check('other Member list hides ticket', st == 200 and 'Live board ticket' not in html)
st, _, html = get(bob, '/support/' + tid)
check('other Member cannot view Ticket (404)',
      st == 404 and 'Live board ticket' not in html and 'alert(1)' not in html and 'quoted' not in html, st)

# Verification gate: confirmed email.
sql("UPDATE users SET email_verified=0 WHERE username='Guest_2003'")
tokb = csrf(get(bob, '/support/new')[2])
before = count('tickets')
url, html = post(bob, '/support/new', {'csrf': tokb, 'subject': 'Unverified ticket', 'body': 'hello'})
check('unverified Member sent to verify-email, nothing saved',
      '/verify-email' in url and 'Verify your email' in html and count('tickets') == before, url)
sql("UPDATE users SET email_verified=1 WHERE username='Guest_2003'")

# Verification gate: MFA enrollment policy names the account.
sql("UPDATE settings SET `value`='everyone' WHERE `key`='mfa_policy'")
tokd = csrf(get(dan, '/support/new')[2])
before = count('tickets')
url, html = post(dan, '/support/new', {'csrf': tokd, 'subject': 'MFA ticket', 'body': 'hello'})
check('MFA-policy Member sent to enrollment, nothing saved',
      '/settings/security' in url and count('tickets') == before, url)
sql("UPDATE settings SET `value`='off' WHERE `key`='mfa_policy'")

# Flood throttle shared with forum posts; Staff bypass.
sql("INSERT INTO users (username,email,password_hash,user_group,email_verified,created_at) "
    "SELECT 'floody','floody@example.com',password_hash,'member',1,NOW() FROM users WHERE username='dialup_dan'")
fid = int(one("SELECT id FROM users WHERE username='floody'"))
flood = session()
login(flood, 'floody', 'password123')
tokf = csrf(get(flood, '/support/new')[2])
sql("UPDATE settings SET `value`='30' WHERE `key`='flood_seconds'")
sql("INSERT INTO posts (topic_id,user_id,body_bbcode,body_html,created_at) "
    "VALUES (1,%d,'flood probe','<p>flood probe</p>',NOW())" % fid)
before = count('tickets')
_, html = post(flood, '/support/new', {'csrf': tokf, 'subject': 'Blocked by post', 'body': 'hello'})
check('recent forum post throttles opening Ticket', 'Slow down' in html and count('tickets') == before)
sql("DELETE FROM posts WHERE user_id=%d" % fid)
url, html = post(flood, '/support/new', {'csrf': tokf, 'subject': 'Flood first', 'body': 'hello'})
check('first Ticket opens when unthrottled', '/support/' in url and count('tickets') == before + 1, url)
_, html = post(flood, '/support/new', {'csrf': tokf, 'subject': 'Flood second', 'body': 'hello'})
check('second Ticket within window throttled', 'Slow down' in html and count('tickets') == before + 1)

toka = csrf(get(admin, '/support/new')[2])
before = count('tickets')
url1, _ = post(admin, '/support/new', {'csrf': toka, 'subject': 'Staff ticket one', 'body': 'hello'})
url2, _ = post(admin, '/support/new', {'csrf': toka, 'subject': 'Staff ticket two', 'body': 'hello'})
check('Staff bypasses flood throttle',
      '/support/' in url1 and '/support/' in url2 and count('tickets') == before + 2, (url1, url2))
sql("UPDATE settings SET `value`='0' WHERE `key`='flood_seconds'")

print('ALL PASS' if fails == 0 else ('%d FAILURES' % fails))
sys.exit(0 if fails == 0 else 1)

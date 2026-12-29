# Coding standards

Review rules for this plugin. Mechanical checks (lint + smoke) live in `scripts/check.sh` and CI; these are judgement calls.

## Failures leave a trace

A `catch` or `@` that degrades a feature must log the cause with `error_log(...)`. Security checks fail closed: when a throttle or permission lookup cannot read its source, refuse rather than bypass.

## Tests observe behaviour

Assert what a user sees or what is stored: visible text, fields, redirects, saved rows, rendered BBCode. Don't lock CSS class names or exact attribute serialisation. Static seam guards are the exception: name the token being forbidden and the seam it guards.

## Plugin boundaries

Use core's gates and pipelines instead of copying them: `Guard` for login, CSRF, verification and refusals, `PostBody` for BBCode, `Auth` for Staff checks, `Hooks` for routing and display. Keep tables in `migrations/*.sql` and write `body_bbcode` and `body_html` together. Match the conventions in `../retrobb-forum-shop` and `../RetroBB/CODING_STANDARDS.md`.

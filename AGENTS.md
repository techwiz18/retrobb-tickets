## Host board

This repo is a RetroBB plugin installed under its manifest id (`plugins/tickets`; see `plugin.json`).
Host core: `../RetroBB`; plugin API cookbook: `../RetroBB/plugins/hello-world/bootstrap.php`;
reference plugin: `../retrobb-forum-shop`. Plugin API summary: `docs/host-api.md`.
Review standards: `CODING_STANDARDS.md` (host judgement rules: `../RetroBB/CODING_STANDARDS.md`).

## Checks

- Lint + SQLite smoke suite: `sh scripts/check.sh` (Docker; no host PHP needed).
- Real board + MySQL HTTP check: `sh scripts/live-smoke.sh` (defaults to `../RetroBB`, disposable board).

## Agent skills

### Issue tracker

Issues live in this repo's GitHub Issues via `gh`. See `docs/agents/issue-tracker.md`.

### Triage labels

Canonical five: needs-triage, needs-info, ready-for-agent, ready-for-human, wontfix. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context layout (`GLOSSARY.md` + `docs/adr/`). See `docs/agents/domain.md`.

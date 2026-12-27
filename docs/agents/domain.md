# Domain Documentation

This directory contains documentation for understanding and working with the system's domain concepts.

## Layout

### Single-Context Layout

For most repos, use a single context:

- `GLOSSARY.md` at repo root: defines all domain terms and concepts
- `docs/adr/`: Architectural Decision Records (ADRs) for design decisions

### Multi-Context Layout

For complex systems with multiple bounded contexts, use:

- `GLOSSARY-MAP.md` at repo root: maps terms to their bounded contexts
- `docs/agents/`: per-context glossaries and ADRs
- Each bounded context gets its own folder with `GLOSSARY.md` and `docs/adr/`

## Consumer Rules

### Reading GLOSSARY.md

1. Look up terms alphabetically or by category
2. Each term entry includes:
   - Definition
   - Related terms
   - Usage examples
   - When to use/not use

### Reading ADRs

Each ADR follows the standard format:

```markdown
# [Title]

## Context

Why this decision was needed.

## Decision

The actual decision made.

## Consequences

Positive and negative consequences of the decision.
```

### Reading docs/agents/

This folder documents:
- `issue-tracker.md`: How to create and manage issues
- `domain.md`: This file - how to read domain docs
- `triage-labels.md`: Label vocabulary (if triage skill is used)
- Additional files as needed for specific skills

## Bounded Contexts

If your system has multiple bounded contexts (Domain-Driven Design):

1. Create a subfolder per context under `docs/agents/`
2. Each context folder contains:
   - `GLOSSARY.md`: Terms specific to that context
   - `docs/adr/`: ADRs relevant to that context
3. Maintain `GLOSSARY-MAP.md` at repo root linking terms to contexts

## Maintenance

- Keep ADRs versioned with dates
- Update glossary entries when concepts change
- Archive old ADRs to `docs/adr/archive/` when superseded

# Triage Labels

This file documents the triage label vocabulary used across agent skills.

## Canonical Labels

The five canonical triage labels are:

| Label | Meaning |
|-------|---------|
| `needs-triage` | New issue, not yet categorized |
| `needs-info` | Missing details to understand the problem |
| `ready-for-agent` | Issue is well-defined and can be worked on |
| `ready-for-human` | Requires human judgment (not automated) |
| `wontfix` | Declined or out of scope |

## Usage

When using the `triage` skill or other triage workflows, apply these labels to issues based on their current state:

- **needs-triage**: Initial issue, no context yet
- **needs-info**: Reporter needs to provide more details
- **ready-for-agent**: Well-defined, ready for an agent skill to process
- **ready-for-human**: Requires human judgment, discussion, or decision
- **wontfix**: Won't be worked on (out of scope, duplicate, etc.)

## Custom Labels

Additional labels can be defined in the issue tracker configuration. The `triage` skill will use these as-is if they match the canonical names.

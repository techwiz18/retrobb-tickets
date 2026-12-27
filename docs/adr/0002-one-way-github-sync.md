# One-way GitHub sync; the board is the source of truth

Linking a **Ticket** to a GitHub **Linked Issue** pushes in one direction only: Staff send a Ticket to create the Issue (the **Subject** as title, the opening **Ticket message** as body, author display name and a link back to the Ticket), each new reply appends a comment, and closing or reopening the Ticket closes or reopens the Issue. Nothing flows back from GitHub, and edits are not mirrored. Two-way sync would have required webhooks, inbound authentication, HTML-to-BBCode conversion and conflict resolution for a workflow that only needs tickets visible to developers; one-way keeps the board the source of truth.

## Considered Options

- **Two-way mirror**: comments and open/closed state flow both ways; costly and unnecessary for v1.
- **Create-only**: the Issue goes stale as soon as the member replies.

## Consequences

- A deleted Ticket or an uninstalled plugin leaves its Issue on GitHub; the plugin never deletes Issues.
- Staff create the Issue deliberately per Ticket rather than automatically, so nothing leaves the board unreviewed.
- Labels, assignees and edits made on GitHub are not reflected in the Ticket.

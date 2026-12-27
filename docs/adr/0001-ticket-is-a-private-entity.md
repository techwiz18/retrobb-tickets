# Ticket is a private support conversation, not a forum topic

A **Ticket** is its own entity — a private conversation between its **Opener** and **Staff** — rather than a forum topic with ticket metadata. It is visible only to the **Opener** and **Staff**, and excluded from search, sitemaps, activity and feeds. Reusing forum topics would have brought replies, BBCode and permissions for free, but topic content is listed, searched and syndicated in ways that leak private support conversations, and a topic does not carry the ticket status and Staff queue the domain needs.

## Considered Options

- **A forum topic in a designated support forum**: reuses the post pipeline, but privacy would have to be retrofitted into every reader (boards, search, sitemaps, feeds).
- **A one-shot contact form**: no conversation, so no replies and no status lifecycle.

## Consequences

- Tickets need their own storage, replies, status and routes; they inherit neither forum permissions nor search.
- The plugin owns the member pages and the **Staff queue**.

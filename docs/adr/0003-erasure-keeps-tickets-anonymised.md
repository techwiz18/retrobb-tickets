# Erasure keeps tickets, anonymised under the Deleted user

Erasing a **Member** follows RetroBB's rule (RetroBB ADR 0008): the **Tickets** and **Ticket messages** they wrote stay as written and are re-attributed to the single shared **Deleted user**; the Member's own tickets and replies are included in their data export. Deleting the erased Member's Tickets outright would destroy the other party's side of a conversation they did not ask to lose — the same reason RetroBB keeps the other party's copy of a direct message.

## Considered Options

- **Delete the erased Member's Tickets**: removes the conversation, including Staff replies on the other side.
- **Keep the Member's name on Tickets**: leaves personal data behind after erasure.

## Consequences

- Ticket text is kept as written, as posts are; erasure removes identity, not contributions.
- The plugin hooks erasure and contributes a section to the member's data export.

# Ticket notifications

This inbox covers new ticket events after migration. Existing ticket history is unchanged. It does not backfill old events or send email, browser push or WebSocket messages. The UI can fetch the count when the app opens and refresh after ticket changes.

## Who receives an alert?

| Event | Recipients |
| --- | --- |
| New ticket | Administrators for triage |
| Assignment | Newly assigned technician |
| Reassignment or removal | Revoke the previous technician's inbox entries. Notify only a new assignee, if present. |
| Status and priority | Requester and assigned technician. Resolution also alerts administrators for review. |
| Public reply | Requester and assigned technician. Administrators cover unassigned tickets. |
| Internal note | Assigned technician and administrators only |

The person performing the action is always excluded. Repeating an unchanged priority or assignment does not create a new event. The ticket transaction includes delivery. A database error rolls back the operation so the ticket, history and notifications stay consistent.

## Data and access

The inbox_notifications table uses a recipient, ticket, role at delivery, event type and source ID. Comment and note events reference a ticket comment ID. Other events reference a ticket activity ID. A unique index prevents duplicate rows for the same source event and recipient. Only status and priority store a value. Titles, descriptions, comments, note text and author identities are excluded.

Every operation checks recipient, role and revocation. Technician access also requires current assignment, and requester access requires ownership and a requester-visible event. A former assignee's revoked entries remain hidden even when assigned back. No retention job is installed. A ticket or recipient deletion cascades to the related inbox rows.

## API

Use the current Sanctum session and Accept application/json. PATCH requests require the usual CSRF header for browser sessions. All paths below start at /api/notifications.

| Method | Path | Result |
| --- | --- | --- |
| GET | / | Newest first. Optional filter=all, read or unread. Page starts at 1. Default per_page is 20 and maximum is 50. |
| GET | /unread-count | Returns unread_count across all visible entries. |
| PATCH | /{notification}/read | Marks one visible notification read. Use the notification ID, not the ticket ID. |
| PATCH | /read-all | Marks all visible unread entries read, including other pages. |

Both PATCH requests take no body and return updated and unread_count. Repeating a read preserves the first read time and returns updated equal to zero. Inaccessible and missing items both return 404. Unauthenticated calls return 401. Invalid filters return 422.

Example response to GET /api/notifications?filter=unread

```json
{
  "data": [
    {
      "id": 14,
      "ticket_id": 73,
      "event": "status_changed",
      "message": "Ticket #73 changed status to in progress.",
      "created_at": "2026-12-25T10:30:00.000000Z",
      "read_at": null
    }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 20,
    "total": 1,
    "unread_count": 1
  }
}
```

Event codes are ticket_created, ticket_assigned, status_changed, priority_changed, public_comment and internal_note. Use ticket_id for ticket navigation. A ticket can become unavailable between rendering and opening it.

## Development verification

1. Run the migration before writing tickets. Run php artisan test --filter=InboxTest using the existing isolated testing configuration.
2. Import notifications.postman_collection.json into Postman. Use one local origin and an authenticated Postman cookie jar. Sign in separately for each role. No credentials are stored in the collection.
3. Create a ticket as a requester. Check the administrator inbox. Assign it and verify the technician sees the assignment. Add a note as a technician and verify it is absent for the requester.
4. Add a public reply as the technician. As the requester, run List unread, then Mark one read twice. Expect updated to change from 1 to 0. Mark all read affects the entire current inbox, so use a disposable local account.
5. Change the assignment as an administrator. The previous technician should no longer see those alerts and should receive 404 for their old read URL.

For a rollback, revert the application changes before dropping the table. Rolling back this migration deletes inbox data.

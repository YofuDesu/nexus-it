# Dashboard and analytics API

Use the existing authenticated Sanctum session and Accept application/json. These read-only responses are private and use no-store. No new dependency, migration, scheduled job or seeder is required. Use this API with the same timezone configuration for Laravel and MySQL date handling as the existing ticket endpoints.

| GET path | Access | Purpose |
| --- | --- | --- |
| /api/dashboard/summary | All three roles | Current snapshot, independent of the trend window |
| /api/dashboard/trends?days=30 | All three roles | Daily counts and resolution time for 7, 30 or 90 days |
| /api/dashboard/workload?page=1&per_page=10 | Administrators only | Paginated technician workload |

Requests without authentication return 401. Unauthorized workload access returns 403. Invalid windows or pagination return 422. The server determines role and scope from the current user. Each response has a top-level data object.

## Summary

Ticket queries use the same current visibility as GET /api/tickets. Requesters see their own tickets, technicians see tickets assigned to them, and administrators see all tickets. The response includes the following fields.

- generated_at is an ISO 8601 timestamp.
- tickets.total includes all visible tickets. tickets.statuses and tickets.priorities are maps keyed by enum values, including zero counts. Active means open, in_progress or pending. tickets.active and tickets.urgent_active exclude resolved and closed. Only administrators receive tickets.unassigned_active.
- tickets.top_categories contains up to ten categories with id, name and total, sorted by count then ID. Its sum can be less than the total.
- recent_tickets contains up to five items ordered by updated_at then ID descending. Each includes id, subject, status, priority and updated_at. This measures changes to the ticket record. Comments alone may not change its timestamp.
- assets.total and assets.statuses use the inventory visibility rules. Technician inventory can include equipment in their custody, linked to their assigned tickets or under their care.
- open_maintenance counts all open maintenance jobs for administrators and personal open jobs for technicians. This field is omitted for requesters.
- published_articles excludes drafts and archives. unread_notifications is personal even for administrators.

## Trends

The range begins at local midnight days minus one calendar days ago and ends at the current moment. The current day is partial. The default is 30 days. The response includes days, timezone, from, through, totals, daily, resolution_samples and average_resolution_minutes. Each daily row includes date, created, resolved and closed in chronological order. Empty dates have zero counts.

Each metric uses its own ticket timestamp. An older ticket resolved today contributes to today's resolved count. These are current ticket milestones, not an immutable event history. Reopening clears resolved_at, so a previous resolution can disappear. A closed ticket can contribute both a resolution and a closure. Reassignment can change which historical tickets a technician sees.

Average resolution time measures elapsed minutes from creation to the retained resolution, including waiting and nonbusiness hours. Invalid or missing creation times are excluded. No valid samples yields null. The average is not a first-response metric or SLA result.

## Workload

data.technicians includes id, name, active_tickets, urgent_active and open_maintenance. It includes technicians with no work. Order is active tickets descending, then open maintenance descending, then ID ascending. Ticket and maintenance totals are aggregated separately. An urgent ticket is already included in active_tickets.

data.meta includes current_page, last_page, per_page and total. The maximum page size is 50. No email, cost or private notes are returned.

## Local checks

Run php artisan test --filter=DashboardTest against the isolated testing database. Import dashboard.postman_collection.json and use an existing authenticated Postman cookie jar with the matching baseUrl. Run the collection with each role. Verify that the ticket count agrees with the unfiltered ticket list and that workload is forbidden for non-administrators. No dashboard UI is installed by this change.

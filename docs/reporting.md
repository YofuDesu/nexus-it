# Activity logs and reporting

Apply the audit_events migration before serving the new code. The migration adds a single table. Existing ticket and asset timelines remain authoritative. Keep the application and MySQL session time zones aligned.

All routes use GET, the current Sanctum session and the administrator role. Send Accept application/json even for downloads so failures return JSON. Guests receive 401 and other roles receive 403. Private responses use no-store. Import docs/reporting.postman_collection.json and sign in with the same host and cookie jar. Keep credentials out of the collection.

| Preview | Date field | Group | Additional filters |
| --- | --- | --- | --- |
| /api/activity-logs | occurred_at | module | module, event, actor_id, subject_id |
| /api/reports/tickets | created_at | status | category_id, status, priority, requester_id, assigned_to |
| /api/reports/assets | created_at | status | category_id, location_id, status |
| /api/reports/maintenance | started_at | kind | asset_id, technician_id, kind, outcome |

All filters combine with AND. Dates from and to each accept YYYY-MM-DD, including both dates through the last fractional second. Omitted dates leave that end open. Reports show current values for records created or started during the window. A resolved ticket created in January and resolved in February appears in January's creation report. Dashboard trends answer questions about resolution dates.

Preview results have data, summary.group_by, summary.counts and meta with current_page, last_page, total, per_page, date_field, timezone and export_limit. Counts cover all filtered records. Missing buckets have zero matches. Page numbers start at 1. The default page size is 25 with a maximum of 100. Results sort newest first. Dates are database timestamps in the configured timezone. Use source and id together as an activity key. Actor names reflect the current user record.

## Event coverage

| Module | Subject | Events |
| --- | --- | --- |
| ticket | Ticket ID | Ticket history events plus comment_added and note_added |
| asset | Asset ID | Asset history events including maintenance and custody |
| auth | User ID when known | registered, login, logout, login_failed |
| article | Article ID | created, updated, published, archived, draft |
| knowledge_category | Category ID | created, updated |
| report | None | activity_export_requested, tickets_export_requested, assets_export_requested, maintenance_export_requested |

Filter module with subject_id since IDs can overlap between modules. The activity log reads historical ticket events, asset events and comment metadata directly. Other events start at deployment. A failed credential check has no actor. Validation errors, throttled attempts, arbitrary database edits, ordinary page views and notification reads are outside this log. No passwords, attempted email addresses, session data, note bodies, or raw change payloads are collected by the new table. Knowledge writes and their audit entries share a transaction.

This is an operational log. Source edits or deletions can affect the combined history. There is no tamper-proof archive or automatic purge. Plan retention before production and restrict access to downloaded files. Some reports contain names, ticket subjects and maintenance costs.

## CSV

Use /api/reports/{report}/export with activity, tickets, assets or maintenance and the same filters without page or per_page. Unknown parameters and invalid filters return 422. More than 5,000 matching rows returns 422 before any file is sent. Reduce the range or narrow the filters. Ten export requests per minute per administrator share one limit. A successful request records an export event after selecting rows. It cannot confirm that a browser saved the file.

CSV files use UTF-8 with a BOM, comma separation and doubled quotes. Control characters are flattened and formula-like values prefixed with an apostrophe. Empty results include the column header. Import identifiers as text in spreadsheet software to preserve leading zeros.

## Verification

Run php artisan test --filter=ReportingTest on the isolated test database and then php artisan test. Check a ticket preview against its CSV, verify that the activity feed lists the export request and confirm a requester receives 403.

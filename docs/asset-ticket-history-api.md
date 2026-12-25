# Ticket links and equipment history

Use the existing Sanctum session, JSON headers and CSRF flow from [the inventory guide](asset-inventory-api.md). All paths below include the API prefix. Use disposable devices and an open test ticket. Replace the numeric IDs with local IDs before sending.

## Access

| Role | Link management | Read access |
|---|---|---|
| Administrator | Link non-retired devices to non-closed tickets. Correct mistakes by unlinking eligible pairs. | All related records, full timeline, custody and location history |
| Requester | Link current personal equipment to their own ticket while its status is open | Own tickets and currently held devices only. Timeline shows the current issue event. |
| Technician | Read only | Assigned tickets only. Designated support staff see maintenance start and completion labels on accessible equipment. Personal equipment shows the current issue event. |

Both the ticket and the device must be visible. A link to an assigned ticket gives the assigned technician support access under the existing inventory rules. A ticket requester gains no personal custody from a link. A maintenance assignment cannot grant access to an unrelated ticket. A closed ticket retains its links. Reassignment, a return or unlinking removes the corresponding access path. Other valid access paths can still apply.

## Postman walkthrough

1. GET /api/tickets and GET /api/assets to choose eligible records. Start with an administrator. Example ticket 42 affects assets 7 and 9.
2. POST /api/tickets/42/assets with a list of 1–25 distinct asset IDs.

```json
{
  "asset_ids": [7, 9]
}
```

Expect HTTP 201. All links commit together with their asset activity events. A duplicate active pair causes HTTP 409 and leaves the other requested links unchanged. No implicit changes are made to custody, ticket status or ticket priority.

3. GET /api/tickets/42/assets to list visible equipment. GET /api/assets/7/tickets to see related tickets. Only summary fields are returned. Use the existing protected detail endpoints for more information.
4. GET /api/assets/7/activities to inspect the ticket_linked event. Link changes advance the device revision. Reload the lifecycle or custody snapshot before the next write.
5. DELETE /api/tickets/42/assets/9 to correct the second link. Expect HTTP 200. The database keeps the row, marks it inactive and records ticket_unlinked. Relink with a single-element list to reactivate the same pair. A second DELETE for an inactive link returns 404.
6. As an administrator, use GET /api/assets/7/lifecycle to find the current revision. Supply ticket_id when opening maintenance, or attach an active ticket once to open work via PATCH /api/assets/7/maintenance/12. Replace 12 with the maintenance record ID. Example body follows.

```json
{
  "revision": 5,
  "ticket_id": 42
}
```

An inactive, missing or closed link cannot be attached. The ticket must belong to this exact asset pair. Once referenced, the link cannot be removed, even after repair completion. Changing the reference to another ticket is blocked. The maintenance record exposes ticket_id only to administrators. Closing a repair never changes the linked ticket status.

## History queries

| Method and path | Order and content |
|---|---|
| GET /api/assets/7/activities | Oldest first by timestamp, then ID. Administrators can inspect the actor and change data. Restricted users receive only the permitted event ID, type, label and timestamp. |
| GET /api/assets/7/assignments | Administrators only. Newest loans first, with custodian, issuer, receiving administrator and equipment conditions. |
| GET /api/assets/7/transfers | Administrators only. Newest moves first, with locations, actor and reason. |
| GET /api/maintenance?asset_id=7 | Existing maintenance endpoint. Administrators can view completed records and costs. Technicians see their own open work. |

All new list endpoints use page and per_page. The default is 20 records, with a maximum of 50. Visibility is applied before totals and pagination. Example GET /api/assets/7/activities?page=1&per_page=10. A device with no visible events returns an empty data array.

## Verification

- Compare the administrator and requester views after returning a device. The requester should lose asset history access and the returned device should disappear from their ticket's related assets.
- Reassign a ticket and confirm the former technician loses the ticket and any equipment access derived solely from it.
- Try removing the link used by a maintenance record. Expect HTTP 409, including after completion.
- Use php artisan test --filter=AssetIntegrationTest against the guarded testing database for automated coverage. HTTP 401 means the session is missing, 403 indicates denied access, 404 indicates a missing record, 409 indicates a conflicting state and 422 indicates invalid input.

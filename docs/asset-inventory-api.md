# Asset inventory API

Use the existing Nexus IT Sanctum session. For Postman, use one origin for login and API calls, send Accept: application/json and retain session cookies. Use the existing SPA Origin and send the URL-decoded XSRF-TOKEN cookie as X-XSRF-TOKEN on POST and PATCH. Keep secrets and cookie values out of shared collections. Use a local development account.

## Access

| Action | Requester | Technician | Administrator |
|---|---|---|---|
| List and read | Current personal custody | Personal custody, linked assigned tickets or open designated maintenance | All equipment |
| Search by serial and read purchase details | No | No | Yes |
| Read registration options, register and edit | No | No | Yes |

Access through one relationship continues while that relationship exists. Unlinking a ticket or returning equipment removes that path. A closed ticket still counts if assigned and linked. Ticket ownership alone grants no equipment access. Roles and asset visibility are evaluated on the server. No endpoint exposes previous custodians. No hard delete is provided.

## Endpoints

1. GET /api/assets/options returns data.categories and data.locations. Use IDs from active entries in the next request.
2. POST /api/assets registers available equipment and records a registered event. Example IDs are illustrative. Use a fresh tag each time.

```json
{
  "asset_tag": "NXS-LAP-0042",
  "name": "Training laptop",
  "manufacturer": "Example",
  "model": "Notebook 14",
  "category_id": 2,
  "location_id": 1,
  "condition": "good",
  "serial_number": "TRAIN-0042",
  "purchase_cost": "28500.00",
  "purchased_on": "2026-05-01",
  "warranty_expires_on": "2029-05-01"
}
```

The first seven fields are required. Initial condition must be good or fair. The remaining fields are nullable. Send PHP currency amounts without separators, with up to two decimal places. A successful response has HTTP 201, message and data. Use data.id as the asset ID.

3. GET /api/assets/42 returns a single record in data. Replace 42 with your returned ID.
4. GET /api/assets?search=Notebook&status=available&condition=good&page=1&per_page=10 returns data and meta (current_page, last_page, total, per_page). Optional category_id and location_id filters accept positive integers. Page sizes range from 1 to 50. Search matches literal substrings in tag, name, model, manufacturer and, for administrators, serial. Results use descending IDs.
5. PATCH /api/assets/42 accepts a partial JSON object such as the following.

```json
{
  "name": "Training room laptop",
  "warranty_expires_on": "2029-06-01"
}
```

Omitted fields retain their values. Supply null to clear an optional value. Category must be active when supplied. Asset tag, location, condition, status, custody and audit fields cannot be edited here. The server records details_updated only when something changes. Registration and edits commit with their activity event or roll back together.

## Verification

Expect 401 for a guest, 403 for a forbidden action, 404 for a missing ID, 405 for DELETE, 409 for an edit to retired equipment and 422 for input errors. Check errors by field. A valid empty inventory returns 200 with an empty data array and total zero. Creating an asset alone does not assign it. Use the automated tests for assignment fixtures until the custody API is available.

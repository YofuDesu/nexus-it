# Equipment custody and transfers

Administrators record completed operations. All users with one of the three existing roles can receive equipment. An employee handover means ending one loan and starting another at the same time. Asset moves are independent of custody. Existing ticket assignments and ticket permissions remain unchanged.

## Postman walkthrough

Use a disposable available device in the local development database and the existing Sanctum administrator session. See [inventory API](asset-inventory-api.md) for session and CSRF setup. Use JSON and keep passwords and cookies out of exports. The examples use Postman variables. Replace them with actual numeric IDs before sending if you are not using variables.

1. Set baseUrl to the same origin used for login and assetId to the device ID. Read GET {{baseUrl}}/api/assets/{{assetId}}/custody. Use the following optional Post-response script on that GET to capture current IDs and the revision in collection variables.

```javascript
if (pm.response.code === 200) {
    const { data } = pm.response.json()
    pm.collectionVariables.set('revision', data.revision)
    pm.collectionVariables.set('source', data.location_id)
    pm.collectionVariables.unset('assignment')
    if (data.assignment) {
        pm.collectionVariables.set('assignment', data.assignment.id)
    }
}
```

2. Choose two different employee IDs from GET {{baseUrl}}/api/assets/{{assetId}}/recipients and save them as firstUser and secondUser. This endpoint supports search by name, role and page. Set technician to a user ID from the same endpoint with ?role=technician. Choose destination from GET {{baseUrl}}/api/assets/options, excluding the current location.
3. Use the POST examples below in order. **Refresh custody after every successful operation** before preparing the next request. Each POST also returns the updated state in data. Use the assignment row ID for assignment_id, never the user ID. A null assignment means no current employee.
4. Verify both asset visibility and audit records. Issuing grants personal inventory access. Returning ends it. An employee with another access path, such as a technician assigned to a linked ticket, can still see that device.

### Issue to the first employee

POST {{baseUrl}}/api/assets/{{assetId}}/assignments

```json
{
  "revision": {{revision}},
  "from_location_id": {{source}},
  "user_id": {{firstUser}}
}
```

Only available equipment in good or fair condition can be issued. An optional due_on is a YYYY-MM-DD date on or after today in Asia/Manila. Event timestamps are UTC.

### Transfer between locations

POST {{baseUrl}}/api/assets/{{assetId}}/transfers

```json
{
  "revision": {{revision}},
  "from_location_id": {{source}},
  "to_location_id": {{destination}},
  "reason": "Move from stockroom to training room"
}
```

Expect the location to change and the assignment ID to stay the same. The destination must be active and different. Any non-retired asset may move. Include both to_location_id and reason with any other POST below or with issue to record a move in the same transaction.

### Hand over to the second employee

POST {{baseUrl}}/api/assets/{{assetId}}/handovers

```json
{
  "revision": {{revision}},
  "from_location_id": {{source}},
  "assignment_id": {{assignment}},
  "condition_in": "fair",
  "user_id": {{secondUser}}
}
```

The old loan and new loan share a timestamp, with returned and assigned events in that order. The incoming condition becomes the new issue condition. Only good and fair are eligible. An optional due_on applies to the new loan. Omitting it leaves the new loan without a due date.

### Receive the equipment

POST {{baseUrl}}/api/assets/{{assetId}}/returns

```json
{
  "revision": {{revision}},
  "from_location_id": {{source}},
  "assignment_id": {{assignment}},
  "condition_in": "fair"
}
```

Good or fair equipment returns to available stock. It stays in its last location unless a movement is included. The old assignment is retained with its receiving administrator, receipt time and condition.

### Alternative return for a damaged device

Use a separate disposable assigned device for this case. The next module will handle repair completion. POST to the same returns endpoint with damaged or unusable and the two extra fields.

```json
{
  "revision": {{revision}},
  "from_location_id": {{source}},
  "assignment_id": {{assignment}},
  "condition_in": "damaged",
  "technician_id": {{technician}},
  "issue": "Display flickers when the lid is opened"
}
```

Expect status maintenance, a maintenance_id and a null assignment. The issue text belongs only to the repair record. Use the automated tests to exercise this path without creating a real development repair.

## Concurrency and errors

- A revision is the highest activity ID for this asset, or zero before any activity. Treat it as opaque. Writers lock the asset row before checking it. Future lifecycle operations must use the same lock and record activity atomically.
- Success returns HTTP 200. Missing session returns 401. Non-administrators receive 403. A missing device returns 404.
- HTTP 409 means the asset changed or its state prevents the operation. Reload and review the current state before deciding what to do. Never retry a stale handover automatically.
- HTTP 422 means invalid fields, such as an inactive destination, a past due date or the same recipient. Actor IDs, timestamps and status are server controlled.
- When two administrators send the same issue request, expect one 200, one 409 and one active assignment. To reproduce, use the same revision in two requests against the same local test asset. Refresh before further changes.

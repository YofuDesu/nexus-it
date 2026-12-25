# Maintenance, retirement and shared equipment

Use the existing Sanctum session and JSON headers described in [the inventory guide](asset-inventory-api.md). Use disposable local devices for manual testing. Retiring a device is terminal. The automated tests use the isolated test database.

## Responsibilities

Administrators open and reassign work, manage costs, complete work, retire devices, and deploy or withdraw shared devices. A designated technician sees only their own open work and can record progress and complete successful work. Closing or reassigning a record ends that technician's access through maintenance. A separate loan or ticket may still grant inventory access. A requester has no maintenance access.

All writes require the latest asset revision. Costs are PHP amounts with at most two decimals. Null means unknown. A technician cannot supply cost, even as null. If billing is pending, record progress and wait for administrator completion. Completed records are immutable.

## Postman setup

Use {{baseUrl}} for the existing app origin and {{assetId}} for a disposable available asset. To select a technician use GET /api/assets/{{assetId}}/recipients?role=technician as administrator. Save a valid ID as technicianId. GET /api/assets/options lists active locations.

Before each write, send GET {{baseUrl}}/api/assets/{{assetId}}/lifecycle. It returns data with id, revision, location_id, condition, status, maintenance_id and the current work record or null. Administrator responses include retirement details. Optional Post-response script for the lifecycle GET follows.

```javascript
for (const key of ['revision', 'source', 'record']) pm.collectionVariables.unset(key)
if (pm.response.code === 200) {
  const { data } = pm.response.json()
  pm.collectionVariables.set('revision', data.revision)
  pm.collectionVariables.set('source', data.location_id)
  if (data.maintenance_id) pm.collectionVariables.set('record', data.maintenance_id)
}
```

Write paths below are relative to {{baseUrl}}/api/assets/{{assetId}}. The examples use numeric Postman variables. Inspect the asset, action and IDs before sending. Use a separate administrator and technician session when checking permissions.

## Maintenance

GET {{baseUrl}}/api/maintenance supports state=open or completed, kind=repair, preventive or inspection, asset_id, page and per_page (1–50). The default page size is 20. Completed history and costs are visible to administrators. A technician's totals cover only their designated open work.

### Open a record

POST /maintenance returns 201. Starting maintenance on shared equipment also records its withdrawal. No personal loan is created. Assigned equipment must first be returned. A damaged or unusable return already has a repair, so skip this step for that device.

```json
{
  "revision": {{revision}},
  "technician_id": {{technicianId}},
  "kind": "repair",
  "issue": "Paper pickup fails",
  "cost": "850.00"
}
```

### Update work

PATCH /maintenance/{{record}} replaces the current progress text. Include prior findings you want to preserve. Administrators can also supply technician_id or cost. Changes use the existing details_updated activity with a maintenance ID and changed field names. Costs, issue text and work text stay out of the activity stream.

```json
{
  "revision": {{revision}},
  "work_performed": "Inspected the pickup rollers and ordered replacements."
}
```

### Complete successfully

POST /maintenance/{{record}}/completion requires the final work summary and good or fair condition. The asset becomes available at its current location. Redeploy shared equipment explicitly. If moving it separately, use [the custody transfer endpoint](asset-custody-api.md). Completion has no automatic effect on ticket status.

```json
{
  "revision": {{revision}},
  "outcome": "serviced",
  "condition": "good",
  "work_performed": "Replaced rollers and printed ten test pages."
}
```

### Unrepairable equipment

Alternative POST /maintenance/{{record}}/completion for administrators only. This closes the record, marks the asset unusable, retires it and logs both events in one transaction.

```json
{
  "revision": {{revision}},
  "outcome": "unrepairable",
  "work_performed": "Inspected the failed controller.",
  "retirement_reason": "Replacement controller is discontinued."
}
```

## Shared equipment

POST /shared-deployments changes available stock to shared use without a personal custodian. POST /shared-withdrawals returns a shared device to available stock. Both accept this body for an in-place change.

```json
{
  "revision": {{revision}},
  "from_location_id": {{source}}
}
```

To move it in the same transaction add to_location_id and reason. Use a different active destination. Refresh the snapshot between deployment and withdrawal.

```json
{
  "revision": {{revision}},
  "from_location_id": {{source}},
  "to_location_id": {{destination}},
  "reason": "Install shared printer in the second floor office"
}
```

## Direct retirement

POST /retirement permanently retires available equipment, retaining its tag, condition, last location and history. Return a loan or withdraw shared equipment first. Use the unrepairable completion flow for open maintenance.

```json
{
  "revision": {{revision}},
  "retirement_reason": "End of planned service life."
}
```

Expect 200 for successful reads and writes other than opening maintenance. A 401 means sign in again, 403 indicates an unauthorized operation, 404 means the route or asset was not found, 409 means review the latest revision and state, and 422 means correct the submitted fields. Never automatically replay a stale retirement or completion request.

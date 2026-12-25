# Inventory workspace

The sidebar opens /assets for all signed-in users. Requesters see My equipment. Technicians see equipment issued to them or visible through their support work. Administrators have access to the full inventory.

GET /api/assets/summary returns data.total and data.statuses. All five status keys are present, including zero counts. Totals use the same visibility scope as inventory and are independent of filters. Selecting a card applies its status to the current filters. Search, filters and pagination use URL query parameters. Avoid sharing search URLs containing private serial numbers.

Only administrators can use /assets/new and /assets/:id/edit. Edits send changed fields only. Clearing an optional field sends null. The API enforces authorization, normalizes identifiers and records asset history. Retired records remain readable.

## Local acceptance checks

1. Sign in as an administrator. Register a test laptop with a fresh tag, category, location and purchase cost. Confirm the details show Available and a PHP amount.
2. Try registering the same tag again. Check that the inline error is shown and the other inputs are retained.
3. Search by tag. Combine status, condition, category and location. Open the record and return to inventory. Verify that the filters persist and Reset restores the list.
4. Change only the name and clear the cost. Reload the detail page and confirm both changes. Confirm that the tag, custody, condition and location are unchanged.
5. Use separate requester and technician sessions. Check visible records against known custody and support relationships. Verify no purchase details, serial numbers or edit actions are shown, and direct form links redirect to inventory.
6. Check a retired record and an inaccessible record. Neither should allow editing. On mobile check the navigation drawer, filters and form submission without horizontal scrolling.

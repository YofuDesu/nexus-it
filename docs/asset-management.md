# Nexus IT · Asset management database design

Phase 5 proposal · Laravel / MySQL · Design only

## One device, one record

Track individually tagged equipment from receipt through retirement. A laptop can change hands, move between offices, undergo several repairs and appear on multiple tickets without changing its asset ID. A shared printer can have a location without a named custodian.

The existing users, roles, tickets, ticket activities and ticket policies stay in place. Add eight tables. No change to existing ticket rows is required. A ticket technician handles an incident. An asset custodian is responsible for equipment. Changing either relationship leaves the other intact.

## Relationships

The diagram shows the main relationships. The dictionary below specifies every foreign key, including the users who record changes.

```mermaid
erDiagram
    ASSET_CATEGORIES ||--o{ ASSETS : classifies
    LOCATIONS ||--o{ ASSETS : houses
    ASSETS ||--o{ ASSET_ASSIGNMENTS : has
    USERS ||--o{ ASSET_ASSIGNMENTS : receives
    ASSETS ||--o{ ASSET_TRANSFERS : moves
    LOCATIONS ||--o{ ASSET_TRANSFERS : origin
    LOCATIONS ||--o{ ASSET_TRANSFERS : destination
    ASSETS ||--o{ ASSET_TICKET : affects
    TICKETS ||--o{ ASSET_TICKET : involves
    ASSETS ||--o{ MAINTENANCE_RECORDS : undergoes
    ASSET_TICKET o|--o{ MAINTENANCE_RECORDS : explains
    USERS ||--o{ MAINTENANCE_RECORDS : services
    ASSETS ||--o{ ASSET_ACTIVITIES : records
    USERS ||--o{ ASSET_ACTIVITIES : performs
```

## Decisions to review before implementation

- Custodians are existing users of any role. No second employee directory. Shared devices stay at a location without a personal assignment. Deployment to a shared area is explicit.
- Each asset has one current location. A location is a named destination such as a stockroom, office, service bench or off-site category. No home addresses. Transfers record completed moves, with no approval queue in this version.
- Return equipment before bench repair. Close a repair before issuing it again. An incident can be investigated in place through a ticket while the equipment remains deployed.
- Currency is PHP throughout. Track repair and purchase amounts, with no depreciation or accounting ledger. Unknown amounts are null. Zero means no cost.
- Track durable items individually. Bulk consumables, software licences, purchasing, attachments and QR generation are outside this version.

## Data dictionary

Use InnoDB and the application's utf8mb4 settings. Each table except asset_ticket has an auto-increment unsigned BIGINT primary key named id. Every reference uses the same unsigned BIGINT type as Laravel's id(). A question mark means nullable. Other fields are required unless a default is shown. All event times are server-issued UTC DATETIME(6). Standard timestamps means Laravel created_at and updated_at, populated on write. Date-only values remain calendar dates.

Use RESTRICT on all new foreign keys for deletion and key changes. Disable categories and locations, retire devices and retain referenced users. No hard-delete endpoint for asset data. Explicitly name long constraints and indexes within MySQL's identifier limit.

### 1. asset_categories · AssetCategory

| Column | Type | Rule |
|---|---|---|
| name | VARCHAR(100) | Unique display name |
| slug | VARCHAR(100) | Unique stable code |
| description | TEXT? | Category guidance |
| is_active | BOOLEAN | Default true |

Standard timestamps. Seed desktop, laptop, monitor, printer, network-equipment and peripheral. Use firstOrCreate by slug. Running the seeder twice must preserve disabled categories and edits. Keep these separate from ticket categories such as connectivity.

### 2. locations · Location

| Column | Type | Rule |
|---|---|---|
| code | VARCHAR(40) | Unique stable code such as HQ-F02-IT |
| name | VARCHAR(120) | Display label |
| site | VARCHAR(100) | Building or site |
| floor | VARCHAR(40)? | Allows values such as Ground |
| room | VARCHAR(60)? | Room or zone |
| is_active | BOOLEAN | Default true |

Standard timestamps. Index (site, is_active). Archive only when no non-retired asset is located there. Preserve the code and historical destinations. Seed fictional locations only in local and testing environments. Require real locations to be configured before production intake.

### 3. assets · Asset

| Column | Type | Rule |
|---|---|---|
| asset_tag | VARCHAR(50) | Globally unique, immutable, never recycled |
| serial_number | VARCHAR(100)? | Unique together with manufacturer |
| manufacturer | VARCHAR(100) | Required, normalized before comparison |
| model | VARCHAR(120) | Manufacturer model |
| name | VARCHAR(150) | Friendly inventory label |
| category_id | FK | asset_categories.id |
| location_id | FK | locations.id, current or last known |
| status | VARCHAR(20) | Default available |
| condition | VARCHAR(20) | Required at intake |
| purchased_on | DATE? | Purchase date |
| purchase_cost | DECIMAL(12,2)? | PHP, nonnegative |
| warranty_expires_on | DATE? | Cannot precede known purchase date |
| retired_at | DATETIME(6)? | Set exactly when status is retired |
| retirement_reason | VARCHAR(255)? | Required only for retirement |
| created_by | FK | users.id, from the authenticated session |

Standard timestamps. Unique (manufacturer, serial_number). Normalize tags and serials by trimming and uppercasing, reject blank tags and map unavailable serials to null. Never use a shared placeholder like UNKNOWN. Use a consistent manufacturer spelling. Use a case-insensitive collation for identifiers. Multiple unknown serials are valid. If procurement records require duplicate genuine serials under one manufacturer, review before import.

Indexes (status, id), (category_id, status, id), (location_id, status, id), (warranty_expires_on). Use exact tag lookup and a manufacturer plus serial lookup. Add a separate serial index only if serial-only searches warrant it.

Use PHP backed enums with database checks for status and condition. Conditions are good, fair, damaged and unusable. Condition describes physical health independently of deployment. Only good or fair equipment may be issued. Block damaged or unusable stock from available status. At intake, route damaged units to maintenance in the same transaction or reject the intake.

### 4. asset_assignments · AssetAssignment

| Column | Type | Rule |
|---|---|---|
| asset_id | FK | assets.id |
| user_id | FK | users.id, custodian |
| assigned_by | FK | users.id, administrator |
| assigned_at | DATETIME(6) | Start of custody |
| condition_out | VARCHAR(20) | Condition at issue |
| due_on | DATE? | Optional loan due date |
| returned_at | DATETIME(6)? | Null while active |
| received_by | FK? | users.id, accepting administrator |
| condition_in | VARCHAR(20)? | Condition on return |
| active_asset_id | Generated BIGINT UNSIGNED? | Unique while active |

Index (user_id, returned_at, asset_id) for My equipment and (asset_id, assigned_at, id) for history. Index (returned_at, due_on) for overdue loans. Check that return time, receiver and return condition are either all absent or all present. A return cannot precede issue. A due date cannot precede the issue date in the business timezone. Keep the original row after return. Changing custodian closes one row and opens another.

### 5. asset_transfers · AssetTransfer

| Column | Type | Rule |
|---|---|---|
| asset_id | FK | assets.id |
| from_location_id | FK | locations.id, read from locked asset |
| to_location_id | FK | locations.id, active destination |
| transferred_by | FK | users.id |
| transferred_at | DATETIME(6) | Effective movement time |
| reason | VARCHAR(255) | Required operational reason |

Append only. Check different endpoints. Index (asset_id, transferred_at, id), (from_location_id, transferred_at) and (to_location_id, transferred_at). The initial location belongs to the intake event. Changing custodian does not automatically relocate the asset. When both happen, record both actions atomically.

### 6. asset_ticket · AssetTicket

| Column | Type | Rule |
|---|---|---|
| asset_id | FK | assets.id |
| ticket_id | FK | tickets.id |
| linked_by | FK | users.id |
| linked_at | DATETIME(6) | Creation time |
| unlinked_by | FK? | users.id |
| unlinked_at | DATETIME(6)? | Null for an active link |

Composite primary key (asset_id, ticket_id). Index (ticket_id, unlinked_at, asset_id). A network outage can affect several devices. One device can accumulate many incidents. A ticket can have zero assets. Check paired unlink fields and time ordering. Correct mistakes by marking a link inactive. Relinking reuses the pair and records a new event. Preserve every link and unlink in asset_activities. Do not unlink a pair referenced by maintenance. Do not modify links on closed tickets.

Use belongsToMany with explicit pivot table, pivot fields and wherePivotNull('unlinked_at') for current links. Update by both keys. Avoid detach(), destructive sync() or assuming a single id on the pivot.

### 7. maintenance_records · MaintenanceRecord

| Column | Type | Rule |
|---|---|---|
| asset_id | FK | assets.id |
| ticket_id | BIGINT UNSIGNED? | Optional incident, constrained by pair below |
| technician_id | FK | users.id, designated technician |
| opened_by | FK | users.id, administrator |
| kind | VARCHAR(20) | preventive, repair or inspection |
| issue | TEXT | Required problem or scope |
| started_at | DATETIME(6) | Opening time |
| completed_at | DATETIME(6)? | Null while open |
| completed_by | FK? | users.id |
| outcome | VARCHAR(20)? | serviced or unrepairable |
| work_performed | TEXT? | Required at completion |
| cost | DECIMAL(12,2)? | Nonnegative PHP |
| active_asset_id | Generated BIGINT UNSIGNED? | Unique while open |

Composite FK (asset_id, ticket_id) references asset_ticket(asset_id, ticket_id). A null ticket_id permits preventive work. The direct asset FK is still required. Verify that any referenced link is active in the transaction. Index (technician_id, completed_at, id), (asset_id, started_at, id) and the composite FK. Completion time must follow or equal start. Completion time, actor and outcome must be present together. An unrepairable outcome requires administrator retirement in the same transaction. Closed records are immutable. A ticket's status does not automatically change when maintenance ends.

### 8. asset_activities · AssetActivity

| Column | Type | Rule |
|---|---|---|
| asset_id | FK | assets.id |
| actor_id | FK | users.id, authenticated actor |
| event | VARCHAR(50) | PHP backed enum |
| changes | JSON | Allowlisted before and after values plus relevant record IDs |
| created_at | DATETIME(6) | Server time, no updated_at |

Append only. Index (asset_id, created_at, id) and (actor_id, created_at, id). Order by created_at then id. Record registered, details_updated, assigned, returned, shared_deployed, shared_withdrawn, transferred, maintenance_started, maintenance_completed, ticket_linked, ticket_unlinked and retired. Store stable identifiers for the related assignment, transfer, repair or ticket. Snapshot codes where labels may change. Never copy credentials, full request bodies, ticket text, private notes or full user profiles. Activities explain changes. They do not determine current custody or balances.

## Integrity and concurrency

### Prevent two active loans or repairs

A unique index on (asset_id, returned_at) alone permits multiple null return times. Instead, define a generated nullable column on each history table and give it a unique index within that table.

| Table | Stored generated expression | Unique index |
|---|---|---|
| asset_assignments | CASE WHEN returned_at IS NULL THEN asset_id ELSE NULL END | uq_assignment_active |
| maintenance_records | CASE WHEN completed_at IS NULL THEN asset_id ELSE NULL END | uq_maintenance_active |

Closed rows generate null and can coexist. Keep these columns out of API writes and Eloquent fillable fields. Before migrations, confirm both MySQL environments support indexed stored generated columns and enforced CHECK constraints. Verify the constraints with negative insert tests on the isolated database.

### Valid states

The stored status supports queue filtering. The assignment and repair rows identify the actual people and work. Enforce cross-table rules in one lifecycle service. Ordinary asset edits cannot set status, location, retirement fields or user IDs.

| Status | Active assignments | Open repairs | Allowed next action |
|---|---:|---:|---|
| available | 0 | 0 | Issue, deploy as shared, start maintenance or retire |
| assigned | 1 | 0 | Return or hand over |
| shared | 0 | 0 | Withdraw to stock or maintenance |
| maintenance | 0 | 1 | Complete service to stock or retire as unrepairable |
| retired | 0 | 0 | Read history only |

Any non-retired asset may move without changing status. A damaged return must enter maintenance or be retired atomically. A repaired device returns to available with a good or fair condition. Redeployment is a separate decision. Never issue directly from maintenance. Keep a retired device's last location and tag. No automatic deletions.

### Write path

1. Authenticate with the existing session and authorize the requested action. Validate input and reject server-owned fields.
2. Start a Laravel database transaction. Lock affected assets by ascending ID using lockForUpdate(). Lock related ticket, category, location, user and open history rows in consistent order across writers. Recheck state, active flags, roles, actor permissions and any expected source location or assignment ID after locking. For location deactivation, lock the location and recheck occupancy before disabling it.
3. Write the business row, update the asset snapshot and append the event together. If any step fails, roll back everything. Only retry transient deadlocks. A repeated request must never create a second active assignment.
4. Return 403 for denied actions, 422 for invalid fields and 409 for stale state or conflicting custody. Translate known uniqueness failures explicitly. Keep unrelated database errors visible to monitoring.
5. Reconcile periodically by comparing each asset's status to its active assignment and maintenance counts. Flag mismatches for review without silently rewriting history.

## Access proposal

| Capability | Requester | Technician | Administrator |
|---|---|---|---|
| Read equipment | Own active custody, limited fields | Own custody or devices on assigned tickets or designated maintenance | All |
| Add device to a ticket | Own assigned device on own open ticket | No | Any eligible device on a non-closed ticket |
| Remove incorrect link | No | No | Yes, subject to maintenance and closure rules |
| Inventory, custody, transfers and retirement | No | No | Yes |
| Maintenance | No | Read and record service for designated work only | Open, designate and complete work |
| Purchase cost, repair cost and full audit history | No | No | Yes |

Apply scopes to lists, filters, counts and detail endpoints. A link never grants access to a ticket, its private notes or another user's inventory. Reuse TicketPolicy for ticket access and require asset permission independently. Do not expose prior custodians or financial fields in requester responses. Remove access when an assignment ends. Report a shared printer incident by location in ticket text and let an administrator link the printer. Administrators enter known costs at opening or when they complete work. If the final invoice is pending, the designated technician records work performed and leaves completion to the administrator. A technician completing a repair cannot change the stored cost.

## Worked example

| Action | Asset state | Evidence |
|---|---|---|
| Receive LAP-0042 at HQ-STOCK | available | Asset and registered event |
| Issue to an employee and move to HQ-F02 | assigned | One open assignment and one transfer |
| Link the employee's incident | assigned | One active asset_ticket pair |
| Receive a damaged return at HQ-BENCH | maintenance | Return, transfer and repair opening commit together |
| Complete repair for PHP 850 | available | Completed record, cost and condition change |
| Issue to another employee | assigned | Second assignment, first retained |
| Return and retire later | retired | Both assignments closed, reason and history retained |

A shared printer follows available → shared → maintenance → available → shared. It never requires a fictitious employee account.

## Delivery and test plan

Create migrations in dictionary order. Roll back in reverse order. Build the asset and category models before custody operations. Later add a dedicated AssetPolicy, transactions, API resources and React screens. Keep the existing ticket activity stream and the new asset activity stream separate. Do not change user roles or seed staff credentials.

Use the existing guarded Tests\\DatabaseTestCase with nexusittest and nexus_it_test. Never run destructive tests against nexusit. The existing 233 tests form the regression baseline. Add these checks before accepting implementation.

- Reject duplicate tags, duplicate known serials under one manufacturer, negative amounts, invalid dates, unknown foreign keys and invalid status or condition values. Allow multiple null serials.
- Repeat seeders without resetting disabled values. Exclude inactive locations and categories from new intake while keeping historical reads.
- Race two issuances from independent connections. Exactly one succeeds. Verify a second open repair is rejected and completed history remains insertable.
- Race issue against maintenance, transfer against location deactivation and return against handover. Verify the losing action leaves no partial history.
- Reject a transfer to the same destination, a stale source and an unauthorized actor. Confirm a move preserves custody.
- Reject maintenance linked to another asset's ticket, inactive links and duplicate active links. Allow maintenance without a ticket.
- Verify denied cross-user and unassigned technician reads, redacted cost fields, access loss after return, closed ticket protections and unchanged ticket visibility.
- Force activity insertion to fail and verify rollback. Check chronological ordering with tied times, retirement restrictions and retained history.
- Exercise the laptop and shared printer examples end to end. Verify inventory totals and reconcile active rows after every transition.

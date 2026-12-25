# Equipment operations

Open **Asset inventory**, select a record and choose an action. Available actions follow the asset state. Laravel remains responsible for enforcing permissions, validation and transaction boundaries.

| State | Administrator actions |
| --- | --- |
| Available | Assign good or fair equipment, deploy for shared use, open maintenance, transfer or retire |
| Assigned | Record a return, hand over to another employee or transfer location |
| Shared | Withdraw, transfer or start maintenance |
| Maintenance | Update or reassign work, complete service, retire through unrepairable completion or transfer |
| Retired | Read only |

An employee handover changes custody. A transfer changes location. To do both together, select **Move to another location too** during the handover. The API records both changes in one transaction. Check employee IDs when two people share a name.

The maintenance queue at /maintenance includes filters for service type and, for administrators, completion state. Technicians see only their own open work. Saving progress replaces the previous work text. Completing work locks the record, so have the administrator enter any pending costs first. A linked ticket must already belong to the asset and remain non-closed. Completing a repair does not close a helpdesk ticket.

## Local acceptance checks

Use disposable development assets, two distinct recipients, a technician and two active locations. Use separate signed-in browser profiles for different roles.

1. Assign a device to the first employee. Verify personal inventory access. Hand over to the second employee and verify that the first employee loses the custody access path.
2. Transfer to another location. Confirm the custodian is unchanged. Return in good condition and verify available stock.
3. Deploy for shared use, then withdraw. Confirm that no personal assignment appears.
4. Assign again and return as damaged. Choose a technician and enter an issue. Confirm that exactly one open repair appears.
5. As the technician, update the work. Verify no reassign, cost or retirement controls. Complete with good or fair condition. Confirm the item leaves the work queue.
6. As administrator, inspect completed work. Open preventive maintenance and verify cost and reassignment if a second technician is available. Finish work and verify availability.
7. Open the same record in two tabs. Change it in one and submit the older form in the other. Expect a refresh prompt and no duplicate action.
8. As a requester, verify that the maintenance URL redirects to inventory and no operations appear.
9. Only on disposable devices, check cancellation and permanent retirement. Test direct retirement on available stock and unrepairable completion on a separate repair. Verify read-only records in both cases.

If a save cannot be confirmed, reload and inspect the equipment before trying again. Do not resubmit an old operation automatically.

# Linked equipment and asset records

## Link equipment from ticket details

Open a ticket and choose **Link equipment**. Search by tag, name, manufacturer or model. Select up to 25 eligible devices across pages, then choose **Link selected**. Remove a selection with its tag button. Cancel discards the selection. The API commits the batch together. A link records the equipment involved in an incident without changing custody or ticket status.

GET /api/tickets/{ticket}/asset-options accepts the inventory query parameters and uses the ticket's link permission. It filters out retired equipment and active links before pagination. The existing POST endpoint checks eligibility again inside the transaction.

Administrators may link and unlink on non-closed tickets. A link referenced by maintenance remains permanent. A requester may add equipment they currently hold to their own open ticket. Technicians can read links on assigned tickets. Both records must be accessible for a link to appear.

## Inspect an asset

Follow an equipment tag from a ticket or open inventory and select a device. Under **Asset records**, choose a section. Data loads one section and one page at a time. Refresh records retrieves the current page again.

| Section | Visibility |
| --- | --- |
| Activity | Oldest first. Administrators see actors and changes. Others see permitted events only. |
| Related tickets | Accessible tickets, newest IDs first. Select a subject to open it. |
| Assignments | Administrators see custody, issue, due and return information. |
| Transfers | Administrators see source, destination, reason, actor and time. |
| Maintenance | Administrators see past and current work including costs. Technicians see their own open work only. |

When opening or updating maintenance as administrator, select a linked ticket from the dropdown. Closed tickets cannot be selected. A maintenance reference cannot be replaced. Service completion does not close the helpdesk ticket.

## Local verification

1. Use a development administrator, a technician and a requester. Choose an open ticket assigned to the technician and two disposable devices, including one issued to the requester.
2. Link both devices as administrator. Check each asset's related tickets and activity. Verify neither asset appears in the picker again.
3. Unlink the spare device, verify the unlink event and confirm the device becomes eligible again. Relink it. Use that available device to start maintenance and select the ticket. Confirm unlinking it is now blocked.
4. Check that the technician sees the assigned ticket, linked equipment and only their own open work. Verify the absence of costs, assignment and transfer controls.
5. Verify the requester sees only their currently issued equipment on their own ticket. Return the device as administrator. Refresh the requester view and verify access is removed.
6. Check an asset with a handover, a move and a completed repair. Verify custody, locations, times and work summary. On mobile, test record navigation, selection and paging.

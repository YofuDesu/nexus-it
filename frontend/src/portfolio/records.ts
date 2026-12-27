import type { TicketRow } from '../services/tickets'

export interface Example {
  id: number
  issue: string
  device: string
  tag: string
  location: string
  status: TicketRow['status']
  priority: TicketRow['priority']
  note: string
  guide: string
  steps: string[]
}

export const records: Example[] = [
  {
    id: 1048,
    issue: 'Workstation cannot reach the network',
    device: 'Dell OptiPlex 7010',
    tag: 'PC-042',
    location: 'Operations · Desk 14',
    status: 'in_progress',
    priority: 'urgent',
    note: 'The workstation has no link light. A nearby workstation is online. A technician is checking the patch cable and wall jack.',
    guide: 'Check a wired network connection',
    steps: [
      'Check whether other desks are affected.',
      'Reseat the cable and look for a link light.',
      'Test with a known working cable and record the jack number for IT.',
    ],
  },
  {
    id: 1047,
    issue: 'Printer queue stuck on one job',
    device: 'Brother HL-L2370DW',
    tag: 'PR-006',
    location: 'Finance · Print area',
    status: 'open',
    priority: 'high',
    note: 'The printer display shows Ready. A document has remained in the queue for 15 minutes.',
    guide: 'Diagnose a blocked print queue',
    steps: [
      'Check the printer for paper or toner alerts.',
      'Confirm the selected printer matches the asset tag.',
      'Cancel only your own stalled job and try a one-page test.',
    ],
  },
  {
    id: 1046,
    issue: 'Projector shows no signal',
    device: 'Epson EB-X49',
    tag: 'AV-013',
    location: 'Meeting room B',
    status: 'pending',
    priority: 'medium',
    note: 'A replacement HDMI cable is ready. The technician is waiting for the meeting room to become available.',
    guide: 'Restore a projector connection',
    steps: [
      'Select the HDMI source on the projector.',
      'Check both ends of the cable.',
      'Press Windows + P and choose Duplicate.',
    ],
  },
  {
    id: 1045,
    issue: 'Second monitor keeps flickering',
    device: 'Dell P2422H',
    tag: 'MON-087',
    location: 'Recruitment · Desk 3',
    status: 'resolved',
    priority: 'medium',
    note: 'Replacing the loose DisplayPort cable restored a stable picture. The requester confirmed that both screens work.',
    guide: 'Check an external monitor',
    steps: [
      'Check the power and display cables.',
      'Select the recommended display resolution.',
      'Try a known working cable before requesting a replacement display.',
    ],
  },
  {
    id: 1044,
    issue: 'Laptop battery drains quickly',
    device: 'Lenovo ThinkPad T14',
    tag: 'LT-016',
    location: 'Training · Room 2',
    status: 'open',
    priority: 'low',
    note: 'The laptop runs for less than an hour on battery. IT will review battery health and warranty coverage.',
    guide: 'Report a battery issue',
    steps: [
      'Record how long a full charge lasts.',
      'Note any power warnings.',
      'Send IT the asset tag and the symptoms.',
    ],
  },
  {
    id: 1043,
    issue: 'Keyboard misses keystrokes',
    device: 'Logitech K120',
    tag: 'KB-051',
    location: 'Operations · Desk 7',
    status: 'closed',
    priority: 'low',
    note: 'IT replaced the keyboard and verified all keys. The retired unit has been collected.',
    guide: 'Test a USB keyboard',
    steps: [
      'Check the connector for damage.',
      'Try another USB port.',
      'Report the affected keys and asset tag to IT.',
    ],
  },
]

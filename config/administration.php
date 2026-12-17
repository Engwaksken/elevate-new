<?php

/*
 * Office administration. 'sections' is the menu on the Administration tab; 'registers' describes
 * each list kept in administration_entries. Anything that already has a module links to it, so a
 * record is never kept twice.
 *
 * Register: title = label of the main field; categories = [label, options]; statuses, the first is
 * the default; done = statuses that need no more attention; date / due / amount / person / provider
 * = labels (leave out to hide the field); today = the date starts as today; steps = [from status =>
 * [button, to status, field stamped]], where '@date' stamps the entry date; spend = the status that
 * counts as money spent, amount_needed = and then the amount is required; fields = [key => [label, type, options]]; restricted = only people who
 * may manage see it; maintenance = part of the maintenance history.
 */
$services = ['Electricity', 'Water', 'Internet', 'Telephone', 'Generator and fuel', 'Other'];
$levels = ['Low', 'Medium', 'High', 'Critical'];

return [
    // Remind the responsible person this many days before a due date.
    'remind_days' => 14,

    'repeats' => [1 => 'Every month', 3 => 'Every 3 months', 6 => 'Every 6 months', 12 => 'Every year'],

    // Item: label => [icon, register key or null, query, route, permissions for the route]
    'sections' => [
        'office' => ['Office Admin', 'fa-building-user', [
            'Correspondence' => ['fa-envelope-open-text', 'correspondence'],
            'Documents' => ['fa-folder-tree', null, [], 'staff.documents.index'],
            'Tasks and workflow' => ['fa-list-check', null, [], 'staff.tasks.index'],
            'Meetings and minutes' => ['fa-people-group', null, [], 'admin.meetings.index'],
            'Appointments' => ['fa-calendar-check', 'appointments'],
            'Requests' => ['fa-inbox', null, ['kind' => 'admin'], 'admin.operations.records.index'],
            'Visitors' => ['fa-address-card', 'visitors'],
            'Office resources' => ['fa-boxes-stacked', null, [], 'admin.stock.index'],
            'Reports and analytics' => ['fa-chart-column', null, [], 'admin.administration.reports'],
            'Notifications' => ['fa-bell', null, [], 'notifications.index'],
            'My profile' => ['fa-user', null, [], 'admin.profile.edit'],
        ]],
        'utilities' => ['Utilities & Essential Services', 'fa-bolt', [
            'Electricity' => ['fa-bolt', 'electricity'],
            'Water supply' => ['fa-faucet-drip', 'water'],
            'Internet and telecommunications' => ['fa-wifi', 'internet'],
            'Generator and fuel' => ['fa-gas-pump', 'fuel'],
            'Utility bills and payments' => ['fa-file-invoice', 'utility_bills'],
            'Service providers' => ['fa-handshake', 'service_providers'],
            'Outages and interruptions' => ['fa-plug-circle-xmark', 'outages'],
        ]],
        'facilities' => ['Facilities & Infrastructure', 'fa-building', [
            'Office and building register' => ['fa-building', 'buildings'],
            'Office space allocation' => ['fa-door-open', 'spaces'],
            'Regional and field offices' => ['fa-map-location-dot', 'buildings', ['category' => 'Regional or field office']],
            'Meeting facilities' => ['fa-chalkboard', 'meeting_rooms'],
            'Meeting room booking' => ['fa-calendar-plus', null, [], 'admin.rooms.index'],
            'Furniture and fittings' => ['fa-chair', null, ['category' => 'furniture'], 'admin.assets.index', ['assets.view']],
            'Facility inspections' => ['fa-clipboard-check', 'inspections', ['category' => 'Facility']],
            'Infrastructure improvements' => ['fa-trowel-bricks', 'improvements'],
        ]],
        'security' => ['Security & Safety', 'fa-shield-halved', [
            'Security personnel' => ['fa-user-shield', 'security_personnel'],
            'Security incidents' => ['fa-triangle-exclamation', 'security_incidents'],
            'Access control' => ['fa-key', 'access_control'],
            'Visitor security' => ['fa-id-badge', 'visitors', ['status' => 'Signed in']],
            'Workplace health and safety' => ['fa-helmet-safety', 'health_safety'],
            'Fire safety' => ['fa-fire-extinguisher', 'fire_safety'],
            'Emergency preparedness' => ['fa-kit-medical', 'emergency'],
            'Security inspections' => ['fa-clipboard-check', 'inspections', ['category' => 'Security']],
        ]],
        'maintenance' => ['Maintenance & Asset Servicing', 'fa-screwdriver-wrench', [
            'Maintenance requests' => ['fa-inbox', null, ['kind' => 'admin', 'category' => 'Maintenance'], 'admin.operations.records.index'],
            'Preventive maintenance' => ['fa-calendar-check', 'preventive_maintenance'],
            'Building repairs' => ['fa-hammer', 'building_repairs'],
            'Equipment servicing' => ['fa-screwdriver-wrench', null, [], 'admin.assets.dashboard', ['assets.view']],
            'Contractors and service providers' => ['fa-handshake', 'service_providers'],
            'Maintenance history' => ['fa-clock-rotate-left', null, [], 'admin.administration.maintenance'],
            'Maintenance expenditure' => ['fa-coins', null, ['view' => 'spending'], 'admin.administration.maintenance'],
        ]],
    ],

    'registers' => [
        // Office Admin
        'correspondence' => ['label' => 'Correspondence', 'new' => 'Record a letter', 'hint' => 'Letters and official emails received or sent, and whether a reply is still owed.',
            'title' => 'Subject', 'categories' => ['Direction', ['Incoming', 'Outgoing', 'Internal']], 'statuses' => ['Reply needed', 'No reply needed', 'Replied', 'Filed'], 'done' => ['No reply needed', 'Replied', 'Filed'],
            'date' => 'Date received or sent', 'due' => 'Reply by', 'person' => 'Handled by', 'steps' => ['Reply needed' => ['Mark replied', 'Replied', null]],
            'fields' => ['party' => ['From or to', 'text'], 'letter_ref' => ['Letter reference', 'text'], 'method' => ['How it came or went', 'select', ['Hand delivery', 'Email', 'Post', 'Courier']]]],
        'appointments' => ['label' => 'Appointments', 'new' => 'New appointment', 'hint' => 'Meetings with people from outside. Internal meetings and minutes are kept under Meetings and minutes.',
            'title' => 'Purpose', 'categories' => ['Type', ['In person', 'Online', 'Phone']], 'statuses' => ['Scheduled', 'Held', 'Cancelled'], 'done' => ['Held', 'Cancelled'],
            'due' => 'Date', 'person' => 'Staff member', 'steps' => ['Scheduled' => ['Mark held', 'Held', null]],
            'fields' => ['with' => ['Meeting with', 'text'], 'time' => ['Time', 'time'], 'place' => ['Place or link', 'text']]],
        'visitors' => ['label' => 'Visitors', 'new' => 'Sign in a visitor', 'hint' => 'Who is in the building, who they came to see and when they left.',
            'title' => 'Visitor name', 'categories' => ['Purpose', ['Meeting', 'Delivery', 'Interview', 'Training or event', 'Contractor', 'Other']], 'statuses' => ['Signed in', 'Expected', 'Signed out', 'Turned away'], 'done' => ['Signed out', 'Turned away'],
            'date' => 'Date of visit', 'today' => true, 'person' => 'Host', 'steps' => ['Expected' => ['Sign in', 'Signed in', 'time_in'], 'Signed in' => ['Sign out', 'Signed out', 'time_out']],
            'fields' => ['organisation' => ['Organisation', 'text'], 'phone' => ['Phone', 'text'], 'badge' => ['Badge number', 'text'], 'vehicle' => ['Vehicle number', 'text'], 'time_in' => ['Time in', 'time'], 'time_out' => ['Time out', 'time']]],

        // Utilities
        'electricity' => ['label' => 'Electricity', 'new' => 'Add a reading', 'hint' => 'Meters and readings. Bills and payments are kept in Utility bills.',
            'title' => 'Meter or account', 'statuses' => ['Recorded', 'To be checked'], 'done' => ['Recorded'], 'building' => true, 'provider' => 'Provider', 'date' => 'Date of reading', 'today' => true, 'person' => 'Read by',
            'fields' => ['reading' => ['Meter reading', 'number'], 'units' => ['Units used (kWh)', 'number']]],
        'water' => ['label' => 'Water supply', 'new' => 'Add a reading', 'hint' => 'Meters, readings and tank refills. Bills and payments are kept in Utility bills.',
            'title' => 'Meter, tank or account', 'statuses' => ['Recorded', 'To be checked'], 'done' => ['Recorded'], 'building' => true, 'provider' => 'Provider', 'date' => 'Date', 'today' => true, 'person' => 'Read by',
            'fields' => ['reading' => ['Meter reading', 'number'], 'units' => ['Units used (cubic metres)', 'number']]],
        'internet' => ['label' => 'Internet and telecommunications', 'new' => 'Add a line or service', 'hint' => 'Internet connections, phone lines and airtime or data plans. Payments are kept in Utility bills.',
            'title' => 'Line or service', 'categories' => ['Type', ['Internet connection', 'Mobile data', 'Phone line', 'Airtime', 'Other']], 'statuses' => ['Active', 'Suspended', 'Ended'], 'done' => ['Ended'], 'building' => true, 'provider' => 'Provider', 'due' => 'Plan expires', 'person' => 'Used or managed by',
            'fields' => ['account' => ['Account or line number', 'text'], 'plan' => ['Plan or speed', 'text']]],
        'fuel' => ['label' => 'Generator and fuel', 'new' => 'Add a log', 'hint' => 'Fuel added, hours run and generator services. Fuel payments are kept in Utility bills.',
            'title' => 'Generator or vehicle', 'categories' => ['Entry', ['Fuel added', 'Running log', 'Service']], 'statuses' => ['Recorded', 'To be checked'], 'done' => ['Recorded'], 'building' => true, 'provider' => 'Fuel station or provider', 'date' => 'Date', 'today' => true, 'person' => 'Recorded by',
            'fields' => ['litres' => ['Litres', 'number'], 'hours' => ['Hours run', 'number'], 'receipt' => ['Receipt number', 'text']]],
        'utility_bills' => ['label' => 'Utility bills and payments', 'new' => 'Add a bill', 'hint' => 'Every utility payment, so spending is counted once.',
            'title' => 'Bill', 'categories' => ['Service', $services], 'statuses' => ['To pay', 'Queried', 'Paid', 'Cancelled'], 'done' => ['Paid', 'Cancelled'], 'building' => true, 'provider' => 'Provider', 'date' => 'Bill date', 'due' => 'Pay by', 'amount' => 'Amount (UGX)', 'person' => 'Handled by', 'spend' => 'Paid', 'amount_needed' => true, 'repeat' => true,
            'steps' => ['To pay' => ['Mark paid', 'Paid', 'paid_on']],
            'fields' => ['bill_number' => ['Bill or token number', 'text'], 'period' => ['Period covered', 'text'], 'paid_on' => ['Paid on', 'date'], 'payment_ref' => ['Payment reference', 'text']]],
        'service_providers' => ['label' => 'Contractors and service providers', 'new' => 'Add a provider', 'hint' => 'Who to call for utilities, repairs and servicing, and when each agreement ends. Buying still goes through Procurement.',
            'title' => 'Provider', 'categories' => ['Service', ['Electricity', 'Water', 'Internet and phone', 'Generator and fuel', 'Building works', 'Equipment servicing', 'Security', 'Cleaning', 'Other']], 'statuses' => ['Active', 'On hold', 'Ended'], 'done' => ['Ended'], 'date' => 'Agreement starts', 'due' => 'Agreement ends', 'person' => 'Managed by',
            'fields' => ['contact' => ['Contact person', 'text'], 'phone' => ['Phone', 'text'], 'email' => ['Email', 'text'], 'emergency_phone' => ['Emergency phone', 'text']]],
        'outages' => ['label' => 'Outages and interruptions', 'new' => 'Report an outage', 'hint' => 'Power, water, internet and phone interruptions. System outages that count towards IT availability are logged as IT checks in Operations.',
            'title' => 'What happened', 'categories' => ['Service', $services], 'statuses' => ['Ongoing', 'Restored'], 'done' => ['Restored'], 'building' => true, 'provider' => 'Reported to', 'person' => 'Following up', 'steps' => ['Ongoing' => ['Mark restored', 'Restored', 'restored_at']],
            'fields' => ['started_at' => ['Started', 'datetime'], 'restored_at' => ['Restored', 'datetime'], 'impact' => ['Effect on work', 'text']]],

        // Facilities
        'buildings' => ['label' => 'Offices and buildings', 'new' => 'Add a building', 'hint' => 'Every office the organisation uses, who owns it and when the lease ends.',
            'title' => 'Office or building', 'categories' => ['Use', ['Head office', 'Regional or field office', 'Training centre', 'Store', 'Other']], 'statuses' => ['In use', 'Not in use', 'Closed'], 'done' => ['Closed'], 'date' => 'In use since', 'due' => 'Lease ends', 'amount' => 'Rent (UGX)', 'person' => 'Office lead',
            'fields' => ['ownership' => ['Ownership', 'select', ['Rented', 'Owned', 'Donated or hosted']], 'address' => ['Address', 'text'], 'landlord' => ['Landlord and phone', 'text'], 'rent_period' => ['Rent is paid', 'select', ['Monthly', 'Quarterly', 'Every 6 months', 'Yearly']], 'size' => ['Size or number of rooms', 'text']]],
        'spaces' => ['label' => 'Office space allocation', 'new' => 'Add a space', 'hint' => 'Which room or desk each person or team uses.',
            'title' => 'Room or desk', 'categories' => ['Type', ['Office', 'Shared office', 'Desk', 'Store', 'Other']], 'statuses' => ['Free', 'Occupied', 'Not usable'], 'done' => [], 'building' => true, 'date' => 'Allocated on', 'person' => 'Used by',
            'fields' => ['team' => ['Department or team', 'text'], 'capacity' => ['Number of desks', 'number']]],
        'meeting_rooms' => ['label' => 'Meeting facilities', 'new' => 'Add a room', 'hint' => 'Meeting and training rooms, how many people they hold and what is in them. Staff can book the ones marked Available.',
            'title' => 'Room', 'categories' => ['Type', ['Boardroom', 'Meeting room', 'Training room', 'Outdoor space', 'Hired venue']], 'statuses' => ['Available', 'Not available'], 'done' => [], 'building' => true, 'person' => 'Who to ask',
            'fields' => ['capacity' => ['People it holds', 'number'], 'equipment' => ['Equipment', 'text']]],
        'inspections' => ['label' => 'Inspections', 'new' => 'Plan an inspection', 'hint' => 'Planned and finished checks of buildings, security and safety, with what was found.',
            'title' => 'What is inspected', 'categories' => ['Type', ['Facility', 'Security', 'Fire safety', 'Health and safety']], 'statuses' => ['Planned', 'Done, action needed', 'Done, no problems', 'Cancelled'], 'done' => ['Done, no problems', 'Cancelled'], 'building' => true, 'date' => 'Inspected on', 'due' => 'Due', 'person' => 'Inspector', 'repeat' => true,
            'steps' => ['Planned' => ['No problems found', 'Done, no problems', '@date'], 'Done, action needed' => ['Problems fixed', 'Done, no problems', null]],
            'fields' => ['findings' => ['What was found', 'textarea'], 'action' => ['Action needed', 'textarea']]],
        'improvements' => ['label' => 'Infrastructure improvements', 'new' => 'Add a project', 'hint' => 'Building works, extensions and upgrades, with budget and progress.',
            'title' => 'Project', 'categories' => ['Type', ['Construction', 'Renovation', 'Electrical', 'Water and plumbing', 'Network', 'Other']], 'statuses' => ['Planned', 'In progress', 'On hold', 'Completed', 'Cancelled'], 'done' => ['Completed', 'Cancelled'], 'building' => true, 'provider' => 'Contractor', 'date' => 'Started', 'due' => 'To finish by', 'amount' => 'Cost (UGX)', 'person' => 'Project lead', 'spend' => 'Completed',
            'steps' => ['In progress' => ['Mark completed', 'Completed', null]],
            'fields' => ['budget' => ['Budget (UGX)', 'number'], 'progress' => ['Progress (%)', 'number']]],

        // Security and safety
        'security_personnel' => ['label' => 'Security personnel', 'new' => 'Add a guard', 'hint' => 'Guards on duty, their post and shift.',
            'title' => 'Name', 'categories' => ['Shift', ['Day', 'Night', 'Both']], 'statuses' => ['On duty', 'On leave', 'Left'], 'done' => ['Left'], 'building' => true, 'provider' => 'Security company', 'date' => 'Started', 'due' => 'Contract ends', 'person' => 'Supervisor',
            'fields' => ['phone' => ['Phone', 'text'], 'post' => ['Post or gate', 'text'], 'badge' => ['Badge or ID number', 'text']]],
        'security_incidents' => ['label' => 'Security incidents', 'new' => 'Report an incident', 'restricted' => true, 'hint' => 'Seen only by people who manage administration. Safeguarding, harassment and HR matters go through My Complaints, not here.',
            'title' => 'What happened', 'categories' => ['Type', ['Theft', 'Break-in', 'Damage', 'Trespass', 'Threat or violence', 'Lost property', 'Other']], 'statuses' => ['Open', 'Being investigated', 'Closed'], 'done' => ['Closed'], 'building' => true, 'date' => 'Date', 'today' => true, 'due' => 'Follow up by', 'person' => 'Followed up by',
            'steps' => ['Being investigated' => ['Close incident', 'Closed', null]],
            'fields' => ['time' => ['Time', 'time'], 'severity' => ['How serious', 'select', $levels], 'police_ref' => ['Police reference', 'text'], 'action' => ['Action taken', 'textarea']]],
        'access_control' => ['label' => 'Access control', 'new' => 'Issue a key or card', 'hint' => 'Keys, cards and gate passes: who holds each one and whether it came back. Never write door codes or passwords here.',
            'title' => 'Key or card', 'categories' => ['Type', ['Key', 'Access card', 'Gate pass', 'Vehicle pass', 'Other']], 'statuses' => ['Issued', 'In store', 'Returned', 'Lost'], 'done' => ['In store', 'Returned'], 'building' => true, 'date' => 'Issued on', 'due' => 'Return by', 'person' => 'Held by',
            'steps' => ['Issued' => ['Mark returned', 'Returned', 'returned_on']],
            'fields' => ['opens' => ['What it opens', 'text'], 'number' => ['Key or card number', 'text'], 'returned_on' => ['Returned on', 'date']]],
        'health_safety' => ['label' => 'Workplace health and safety', 'new' => 'Report a hazard or accident', 'hint' => 'Hazards, accidents, first aid and safety training. Leave out medical details.',
            'title' => 'What happened or was found', 'categories' => ['Type', ['Hazard', 'Accident', 'Near miss', 'First aid', 'Safety training']], 'statuses' => ['Open', 'Being fixed', 'Closed'], 'done' => ['Closed'], 'building' => true, 'date' => 'Date', 'today' => true, 'due' => 'Fix by', 'person' => 'Responsible',
            'steps' => ['Open' => ['Close', 'Closed', null], 'Being fixed' => ['Close', 'Closed', null]],
            'fields' => ['severity' => ['How serious', 'select', $levels], 'action' => ['Action taken', 'textarea']]],
        'fire_safety' => ['label' => 'Fire safety', 'new' => 'Add equipment', 'hint' => 'Extinguishers, alarms and exits, and when each is next serviced.',
            'title' => 'Equipment', 'categories' => ['Type', ['Fire extinguisher', 'Smoke detector', 'Fire alarm', 'Fire blanket', 'Emergency exit', 'Other']], 'statuses' => ['Working', 'Needs service', 'Out of use'], 'done' => ['Out of use'], 'building' => true, 'provider' => 'Serviced by', 'date' => 'Last serviced', 'due' => 'Next service', 'person' => 'Responsible',
            'fields' => ['place' => ['Where it is', 'text'], 'serial' => ['Serial number', 'text']]],
        'emergency' => ['label' => 'Emergency preparedness', 'new' => 'Add a plan, drill or contact', 'hint' => 'Emergency plans, drills, assembly points, first aid kits and contacts.',
            'title' => 'Name', 'categories' => ['Type', ['Emergency plan', 'Drill', 'Assembly point', 'First aid kit', 'Emergency contact']], 'statuses' => ['Ready', 'Planned', 'Needs update', 'Retired'], 'done' => ['Retired'], 'building' => true, 'date' => 'Last done or checked', 'due' => 'Next due', 'person' => 'Responsible',
            'fields' => ['phone' => ['Phone', 'text'], 'details' => ['What to do or lessons learned', 'textarea']]],

        // Maintenance
        'preventive_maintenance' => ['label' => 'Preventive maintenance', 'new' => 'Schedule maintenance', 'hint' => 'Planned servicing. When a repeating one is done, the next is scheduled automatically.',
            'title' => 'What is serviced', 'categories' => ['Type', ['Generator', 'Vehicle', 'Air conditioning', 'Electrical', 'Plumbing', 'Computers and network', 'Building', 'Other']], 'statuses' => ['Scheduled', 'Done', 'Skipped'], 'done' => ['Done', 'Skipped'], 'building' => true, 'provider' => 'Service provider', 'date' => 'Done on', 'due' => 'Due', 'amount' => 'Cost (UGX)', 'person' => 'Responsible', 'spend' => 'Done', 'repeat' => true, 'maintenance' => true,
            'steps' => ['Scheduled' => ['Mark done', 'Done', '@date']],
            'fields' => ['work' => ['Work to do or done', 'textarea']]],
        'building_repairs' => ['label' => 'Building repairs', 'new' => 'Record a repair', 'hint' => 'Repairs to buildings. Record the cost here or on the maintenance request, not on both.',
            'title' => 'Repair', 'categories' => ['Type', ['Roof', 'Walls and painting', 'Doors and windows', 'Electrical', 'Plumbing', 'Floor', 'Fence and grounds', 'Other']], 'statuses' => ['Reported', 'In progress', 'Completed', 'Cancelled'], 'done' => ['Completed', 'Cancelled'], 'building' => true, 'provider' => 'Contractor', 'date' => 'Completed on', 'due' => 'Fix by', 'amount' => 'Cost (UGX)', 'person' => 'Responsible', 'spend' => 'Completed', 'maintenance' => true,
            'steps' => ['In progress' => ['Mark completed', 'Completed', '@date']],
            'fields' => ['place' => ['Where in the building', 'text'], 'work' => ['Work done', 'textarea']]],
    ],
];

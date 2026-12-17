<?php

// Operations dashboard. Targets and timings are the ones PROPOSED in the operations lead's
// requirements document; change them here once the module leads approve the final figures.
return [
    'targets' => [
        'requests_on_time' => 90,
        'obligations_on_time' => 100,
        'critical_risks' => 0,
        'workplan_completed' => 90,
        'deliveries_on_time' => 90,
        'it_availability' => 99,
        'backups_passed' => 100,
    ],

    // Working days: remind the owner this long before the due date, then escalate this long after it.
    'remind_before' => 3,
    'escalate_to_module_lead_after' => 2,
    'escalate_to_coo_after' => 5,

    // Who keeps all operations records, and who each kind of record escalates to (role slugs).
    'manager_roles' => ['executive-director', 'operations-lead', 'operations-officer'],
    'module_leads' => ['it' => ['it-lead'], 'default' => ['operations-lead']],
    // There is no separate COO role yet, so the last step goes to the Executive Director.
    'coo_roles' => ['executive-director'],
    // Who may approve the Board snapshot (never the person who prepared it).
    'board_approver_roles' => ['executive-director'],
];

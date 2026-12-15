<?php

// Letterhead details printed on concept notes, requisitions and acknowledgement forms.
return [
    'name' => env('ORG_NAME', 'Women In Technology Uganda'),
    'short_name' => env('ORG_SHORT_NAME', 'WITU'),
    'logo' => env('ORG_LOGO', 'images/letterhead/witu-logo.png'),
    'address_lines' => array_filter(explode('|', env('ORG_ADDRESS', 'Plot 12 Corporation Close,|Bukoto, Kampala, Uganda'))),
    'phone' => env('ORG_PHONE', '+256392177980 | +256200908270'),
    'email' => env('ORG_EMAIL', 'info@witu.org'),
    'po_box' => env('ORG_PO_BOX', 'P.O.BOX 35364 Kampala'),
    'website' => env('ORG_WEBSITE', 'www.witu.org'),
    // Footer of the requisition form.
    'requisition_footer' => env('ORG_REQUISITION_FOOTER', 'All claims above 100K must be approved by the Project Director. Claim only valid with signatures.'),
];

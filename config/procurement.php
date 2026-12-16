<?php

// Starting text of a supplier contract. The officer can edit it on each contract before it is sent.
return [
    'contract' => [
        'payment_terms' => 'Payment is made by bank transfer within 30 days of receiving a correct invoice and after the buyer has accepted the delivery.',
        // One clause per line.
        'terms' => implode("\n", [
            "The supplier will provide the goods or services listed above, matching the stated specifications and the supplier's quotation.",
            'The price above is fixed. It changes only if both parties agree in writing.',
            'The buyer may inspect what is delivered and reject anything damaged, incomplete or not matching the specifications. The supplier replaces rejected items at its own cost.',
            'The supplier will tell the buyer in writing as soon as it expects a delay, with the reason and a new date.',
            'The supplier is responsible for the goods until the buyer accepts them.',
            'The supplier confirms that it has no conflict of interest and has not offered any payment or gift to obtain this contract.',
            "The supplier keeps the buyer's information confidential.",
            'Either party may end this contract in writing if the other does not meet its obligations within 14 days of being told in writing.',
            'The parties will first try to settle any dispute by discussion. This contract is governed by the laws of Uganda.',
        ]),
    ],
];

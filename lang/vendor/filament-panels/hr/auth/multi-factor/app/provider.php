<?php

// Prijevodi koji nedostaju u Filamentovom hr paketu (spajaju se s njim).

return [
    'management_schema' => [
        'actions' => [
            'label' => 'Aplikacija za autentifikaciju',
            'below_content' => 'Sigurna aplikacija generira privremeni kod za potvrdu prijave.',
            'messages' => [
                'enabled' => 'Uključeno',
                'disabled' => 'Isključeno',
            ],
        ],
    ],
    'login_form' => [
        'label' => 'Kod iz aplikacije za autentifikaciju',
        'code' => [
            'label' => 'Unesite 6-znamenkasti kod iz aplikacije za autentifikaciju',
            'validation_attribute' => 'kod',
            'actions' => [
                'use_recovery_code' => [
                    'label' => 'Upotrijebi kod za oporavak',
                ],
            ],
            'messages' => [
                'invalid' => 'Uneseni kod nije ispravan.',
            ],
        ],
        'recovery_code' => [
            'label' => 'Ili unesite kod za oporavak',
            'validation_attribute' => 'kod za oporavak',
            'messages' => [
                'invalid' => 'Uneseni kod za oporavak nije ispravan.',
            ],
        ],
    ],
];

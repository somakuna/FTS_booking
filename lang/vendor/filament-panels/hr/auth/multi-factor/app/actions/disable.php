<?php

// Prijevodi koji nedostaju u Filamentovom hr paketu (spajaju se s njim).

return [
    'label' => 'Isključi',
    'modal' => [
        'heading' => 'Isključi aplikaciju za autentifikaciju',
        'description' => 'Jeste li sigurni da želite prestati koristiti aplikaciju za autentifikaciju? Time uklanjate dodatnu razinu zaštite s računa.',
        'form' => [
            'password' => [
                'label' => 'Trenutna lozinka',
                'validation_attribute' => 'trenutna lozinka',
            ],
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
                    'rate_limited' => 'Previše pokušaja. Pokušajte ponovno kasnije.',
                ],
            ],
            'recovery_code' => [
                'label' => 'Ili unesite kod za oporavak',
                'validation_attribute' => 'kod za oporavak',
                'messages' => [
                    'invalid' => 'Uneseni kod za oporavak nije ispravan.',
                    'rate_limited' => 'Previše pokušaja. Pokušajte ponovno kasnije.',
                ],
            ],
        ],
        'actions' => [
            'submit' => [
                'label' => 'Isključi aplikaciju za autentifikaciju',
            ],
        ],
    ],
    'notifications' => [
        'disabled' => [
            'title' => 'Aplikacija za autentifikaciju je isključena',
        ],
    ],
];

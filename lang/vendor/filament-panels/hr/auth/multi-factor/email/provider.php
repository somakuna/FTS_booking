<?php

// Prijevodi koji nedostaju u Filamentovom hr paketu (spajaju se s njim).

return [
    'management_schema' => [
        'actions' => [
            'label' => 'Kodovi putem emaila',
            'below_content' => 'Pri prijavi primite privremeni kod na email adresu za potvrdu identiteta.',
            'messages' => [
                'enabled' => 'Uključeno',
                'disabled' => 'Isključeno',
            ],
        ],
    ],
    'login_form' => [
        'label' => 'Pošalji kod na email',
        'code' => [
            'label' => 'Unesite 6-znamenkasti kod koji smo vam poslali emailom',
            'validation_attribute' => 'kod',
            'actions' => [
                'resend' => [
                    'label' => 'Pošalji novi kod emailom',
                    'notifications' => [
                        'resent' => [
                            'title' => 'Poslali smo vam novi kod emailom',
                        ],
                        'throttled' => [
                            'title' => 'Previše zahtjeva za novim kodom. Pričekajte prije ponovnog pokušaja.',
                        ],
                    ],
                ],
            ],
            'messages' => [
                'invalid' => 'Uneseni kod nije ispravan.',
            ],
        ],
    ],
];

<?php

// Prijevodi koji nedostaju u Filamentovom hr paketu (spajaju se s njim).

return [
    'label' => 'Isključi',
    'modal' => [
        'heading' => 'Isključi kodove putem emaila',
        'description' => 'Jeste li sigurni da više ne želite primati kodove putem emaila? Time uklanjate dodatnu razinu zaštite s računa.',
        'form' => [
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
                    'rate_limited' => 'Previše pokušaja. Pokušajte ponovno kasnije.',
                ],
            ],
        ],
        'actions' => [
            'submit' => [
                'label' => 'Isključi kodove putem emaila',
            ],
        ],
    ],
    'notifications' => [
        'disabled' => [
            'title' => 'Kodovi putem emaila su isključeni',
        ],
    ],
];

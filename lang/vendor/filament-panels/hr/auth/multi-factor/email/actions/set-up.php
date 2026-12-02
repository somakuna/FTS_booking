<?php

// Prijevodi koji nedostaju u Filamentovom hr paketu (spajaju se s njim).

return [
    'label' => 'Postavi',
    'modal' => [
        'heading' => 'Postavi kodove putem emaila',
        'description' => '6-znamenkasti kod koji vam pošaljemo emailom unosit ćete pri svakoj prijavi ili osjetljivoj radnji. Provjerite email i unesite kod za dovršetak postavljanja.',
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
                'label' => 'Uključi kodove putem emaila',
            ],
        ],
    ],
    'notifications' => [
        'enabled' => [
            'title' => 'Kodovi putem emaila su uključeni',
        ],
    ],
];

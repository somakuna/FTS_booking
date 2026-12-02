<?php

// Prijevodi koji nedostaju u Filamentovom hr paketu (spajaju se s njim).

return [
    'label' => 'Generiraj nove kodove za oporavak',
    'modal' => [
        'heading' => 'Generiraj nove kodove za oporavak',
        'description' => 'Ako izgubite kodove za oporavak, ovdje možete generirati nove. Stari kodovi odmah prestaju vrijediti.',
        'form' => [
            'code' => [
                'label' => 'Unesite 6-znamenkasti kod iz aplikacije za autentifikaciju',
                'validation_attribute' => 'kod',
                'messages' => [
                    'invalid' => 'Uneseni kod nije ispravan.',
                    'rate_limited' => 'Previše pokušaja. Pokušajte ponovno kasnije.',
                ],
            ],
            'password' => [
                'label' => 'Unesite trenutnu lozinku',
                'validation_attribute' => 'lozinka',
            ],
        ],
        'actions' => [
            'submit' => [
                'label' => 'Generiraj nove kodove',
            ],
        ],
    ],
    'notifications' => [
        'regenerated' => [
            'title' => 'Generirani su novi kodovi za oporavak',
        ],
    ],
    'show_new_recovery_codes' => [
        'modal' => [
            'heading' => 'Novi kodovi za oporavak',
            'description' => 'Spremite sljedeće kodove za oporavak na sigurno mjesto. Prikazuju se samo jednom, a trebat će vam ako izgubite pristup aplikaciji za autentifikaciju:',
            'actions' => [
                'submit' => [
                    'label' => 'Zatvori',
                ],
            ],
        ],
    ],
];

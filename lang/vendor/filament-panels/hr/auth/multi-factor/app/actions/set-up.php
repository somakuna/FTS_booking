<?php

// Prijevodi koji nedostaju u Filamentovom hr paketu (spajaju se s njim).

return [
    'label' => 'Postavi',
    'modal' => [
        'heading' => 'Postavi aplikaciju za autentifikaciju',
        'description' => 'Trebat će vam aplikacija poput Google Authenticatora (<x-filament::link href="https://itunes.apple.com/us/app/google-authenticator/id388497605" target="_blank">iOS</x-filament::link>, <x-filament::link href="https://play.google.com/store/apps/details?id=com.google.android.apps.authenticator2" target="_blank">Android</x-filament::link>).',
        'content' => [
            'qr_code' => [
                'instruction' => 'Skenirajte ovaj QR kod aplikacijom za autentifikaciju:',
                'alt' => 'QR kod za skeniranje aplikacijom za autentifikaciju',
            ],
            'text_code' => [
                'instruction' => 'Ili ručno unesite ovaj kod:',
                'messages' => [
                    'copied' => 'Kopirano',
                ],
            ],
            'recovery_codes' => [
                'instruction' => 'Spremite sljedeće kodove za oporavak na sigurno mjesto. Prikazuju se samo jednom, a trebat će vam ako izgubite pristup aplikaciji za autentifikaciju:',
            ],
        ],
        'form' => [
            'password' => [
                'label' => 'Trenutna lozinka',
                'validation_attribute' => 'trenutna lozinka',
            ],
            'code' => [
                'label' => 'Unesite 6-znamenkasti kod iz aplikacije za autentifikaciju',
                'validation_attribute' => 'kod',
                'below_content' => '6-znamenkasti kod iz aplikacije unosit ćete pri svakoj prijavi ili osjetljivoj radnji.',
                'messages' => [
                    'invalid' => 'Uneseni kod nije ispravan.',
                    'rate_limited' => 'Previše pokušaja. Pokušajte ponovno kasnije.',
                ],
            ],
        ],
        'actions' => [
            'submit' => [
                'label' => 'Uključi aplikaciju za autentifikaciju',
            ],
        ],
    ],
    'notifications' => [
        'enabled' => [
            'title' => 'Aplikacija za autentifikaciju je uključena',
        ],
    ],
];

<?php

// Prijevodi koji nedostaju u Filamentovom hr paketu (spajaju se s njim).

return [
    'form' => [
        'password' => [
            'validation_attribute' => 'lozinka',
        ],
        'password_confirmation' => [
            'validation_attribute' => 'potvrda lozinke',
        ],
        'current_password' => [
            'label' => 'Trenutna lozinka',
            'below_content' => 'Radi sigurnosti potvrdite lozinku za nastavak.',
            'validation_attribute' => 'trenutna lozinka',
        ],
    ],
    'multi_factor_authentication' => [
        'label' => 'Dvofaktorska autentifikacija (2FA)',
    ],
    'notifications' => [
        'email_change_verification_sent' => [
            'title' => 'Zahtjev za promjenu email adrese je poslan',
            'body' => 'Zahtjev za promjenu email adrese poslan je na :email. Provjerite email i potvrdite promjenu.',
        ],
        'throttled' => [
            'title' => 'Previše zahtjeva. Pokušajte ponovno za :seconds s.',
            'body' => 'Pokušajte ponovno za :seconds s.',
        ],
    ],
];

<?php

// Prijevodi koji nedostaju u Filamentovom hr paketu (spajaju se s njim).
// Padeži: imena zapisa se ne dekliniraju, pa dvotočka ("Obriši: Centar"); "Dodaj …" slaže App\Support\CroatianNoun.

return [
    'single' => [
        'modal' => [
            'heading' => 'Vrati: :label',
        ],
    ],
    'multiple' => [
        'modal' => [
            'heading' => 'Vrati odabrano',
        ],
        'notifications' => [
            'restored_partial' => [
                'title' => 'Vraćeno :count od :total',
                'missing_authorization_failure_message' => 'Nemate ovlasti za vraćanje :count.',
                'missing_processing_failure_message' => ':count nije moguće vratiti.',
            ],
            'restored_none' => [
                'title' => 'Vraćanje nije uspjelo',
                'missing_authorization_failure_message' => 'Nemate ovlasti za vraćanje :count.',
                'missing_processing_failure_message' => ':count nije moguće vratiti.',
            ],
        ],
    ],
];

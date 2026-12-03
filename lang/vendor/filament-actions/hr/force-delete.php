<?php

// Prijevodi koji nedostaju u Filamentovom hr paketu (spajaju se s njim).
// Padeži: imena zapisa se ne dekliniraju, pa dvotočka ("Obriši: Centar"); "Dodaj …" slaže App\Support\CroatianNoun.

return [
    'single' => [
        'modal' => [
            'heading' => 'Trajno obriši: :label',
        ],
    ],
    'multiple' => [
        'notifications' => [
            'deleted_partial' => [
                'title' => 'Obrisano :count od :total',
                'missing_authorization_failure_message' => 'Nemate ovlasti za brisanje :count.',
                'missing_processing_failure_message' => ':count nije moguće obrisati.',
            ],
            'deleted_none' => [
                'title' => 'Brisanje nije uspjelo',
                'missing_authorization_failure_message' => 'Nemate ovlasti za brisanje :count.',
                'missing_processing_failure_message' => ':count nije moguće obrisati.',
            ],
        ],
    ],
];

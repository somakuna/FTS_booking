<?php

// Prijevodi koji nedostaju u Filamentovom hr paketu (spajaju se s njim).

return [
    // Padeži: "Nema …" slaže App\Support\CroatianNoun (AppServiceProvider); opis bez naziva modela.
    'empty' => [
        'description' => 'Novi zapis dodajte gumbom iznad.',
    ],
    'column_manager' => [
        'position' => 'Pozicija :position od :count.',
        'position_in_group' => 'Pozicija :position od :count u grupi :group.',
        'reordered' => ':column premješten na poziciju :position od :count.',
        'reordered_deferred' => ':column premješten na poziciju :position od :count. Primijenite stupce za spremanje promjena.',
        'reordered_in_group' => ':column premješten na poziciju :position od :count u grupi :group.',
        'reordered_in_group_deferred' => ':column premješten na poziciju :position od :count u grupi :group. Primijenite stupce za spremanje promjena.',
        'actions' => [
            'apply' => [
                'label' => 'Primijeni stupce',
            ],
            'move_up' => [
                'label' => 'Pomakni :column gore',
            ],
            'move_down' => [
                'label' => 'Pomakni :column dolje',
            ],
            'reorder' => [
                'label' => 'Promijeni redoslijed stupca',
            ],
            'reset' => [
                'label' => 'Vrati zadano',
            ],
        ],
    ],
    'columns' => [
        'editable' => [
            'saving' => 'Spremanje promjene...',
            'saved' => 'Promjena je spremljena.',
            'failure' => 'Spremanje nije potvrđeno. Osvježite stranicu prije ponovnog pokušaja.',
            'unavailable' => 'Ova stavka se više ne može uređivati.',
        ],
        'icon' => [
            'boolean' => [
                'true' => 'Da',
                'false' => 'Ne',
            ],
        ],
        'select' => [
            'loading_message' => 'Učitavanje...',
            'no_options_message' => 'Nema dostupnih opcija.',
            'no_search_results_message' => 'Nema opcija koje odgovaraju pretrazi.',
            'placeholder' => 'Odaberite opciju',
            'searching_message' => 'Pretraživanje...',
            'search_prompt' => 'Počnite tipkati za pretragu',
        ],
    ],
    'actions' => [
        'reorder_record' => [
            'label' => 'Promijeni redoslijed stavke :key',
        ],
        'move_record_up' => [
            'label' => 'Pomakni :label gore',
        ],
        'move_record_down' => [
            'label' => 'Pomakni :label dolje',
        ],
        'toggle_record_content' => [
            'label' => 'Proširi/sažmi stavku :key',
        ],
    ],
    'filters' => [
        'select' => [
            'relationship' => [
                'empty_option_label' => 'Bez vrijednosti',
            ],
        ],
    ],
    'loading' => 'Učitavanje...',
    'reordering' => [
        'position' => ':label, pozicija :position od :count.',
        'moved' => ':label premješten na poziciju :position od :count.',
    ],
    'result_count' => '{0} Nema rezultata|{1} :count rezultat|[2,4] :count rezultata|[5,*] :count rezultata',
    'default_model_label' => 'zapis',
];

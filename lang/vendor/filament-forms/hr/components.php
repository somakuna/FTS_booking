<?php

// Prijevodi koji nedostaju u Filamentovom hr paketu (spajaju se s njim).

return [
    'builder' => [
        'reordering' => [
            'item' => 'Blok',
            'position' => ':label, pozicija :position od :count',
            'moved' => ':label premješten na poziciju :position od :count',
        ],
        'block_picker' => [
            'no_search_results_message' => 'Nema blokova koji odgovaraju pretrazi.',
            'search_prompt' => 'Pretraži blokove',
        ],
    ],
    'checkbox_list' => [
        'required_description' => 'Odaberite barem jednu opciju.',
    ],
    'color_picker' => [
        'panel_label' => 'Odabir boje',
    ],
    'date_time_picker' => [
        'month_select' => [
            'label' => 'Mjesec',
        ],
        'year_input' => [
            'label' => 'Godina',
        ],
        'hour_input' => [
            'label' => 'Sat',
        ],
        'minute_input' => [
            'label' => 'Minuta',
        ],
        'second_input' => [
            'label' => 'Sekunda',
        ],
    ],
    'file_upload' => [
        'placeholder' => 'Nema učitanih datoteka',
        'actions' => [
            'download' => [
                'label' => 'Preuzmi',
            ],
            'open' => [
                'label' => 'Otvori u novoj kartici',
            ],
        ],
        'editor' => [
            'label' => 'Uređivač slike',
        ],
    ],
    'key_value' => [
        'actions' => [
            'move_down' => [
                'label' => 'Pomakni dolje',
            ],
            'move_up' => [
                'label' => 'Pomakni gore',
            ],
        ],
        'columns' => [
            'actions' => [
                'label' => 'Akcije',
            ],
            'reorder' => [
                'label' => 'Promijeni redoslijed',
            ],
        ],
        'reordering' => [
            'row' => 'Redak',
            'position' => ':label, pozicija :position od :count',
            'moved' => ':label premješten na poziciju :position od :count',
        ],
    ],
    'markdown_editor' => [
        'file_attachments_accepted_file_types_message' => 'Učitane datoteke moraju biti tipa: :values.',
        'file_attachments_max_size_message' => 'Učitane datoteke ne smiju biti veće od :max kilobajta.',
    ],
    'modal_table_select' => [
        'actions' => [
            'select' => [
                'label' => 'Odaberi',
                'actions' => [
                    'select' => [
                        'label' => 'Odaberi',
                    ],
                ],
            ],
        ],
    ],
    'repeater' => [
        'reordering' => [
            'item' => 'Stavka',
            'position' => ':label, pozicija :position od :count',
            'moved' => ':label premješten na poziciju :position od :count',
        ],
        'columns' => [
            'actions' => [
                'label' => 'Akcije',
            ],
            'reorder' => [
                'label' => 'Promijeni redoslijed',
            ],
        ],
    ],
    'rich_editor' => [
        'actions' => [
            'attach_files' => [
                'label' => 'Učitaj datoteku',
                'modal' => [
                    'heading' => 'Učitaj datoteku',
                    'form' => [
                        'file' => [
                            'label' => [
                                'new' => 'Datoteka',
                                'existing' => 'Zamijeni datoteku',
                            ],
                        ],
                        'alt' => [
                            'label' => [
                                'new' => 'Alternativni tekst',
                                'existing' => 'Promijeni alternativni tekst',
                            ],
                        ],
                    ],
                ],
            ],
            'close_panel' => [
                'label' => 'Zatvori panel',
            ],
            'custom_block' => [
                'modal' => [
                    'actions' => [
                        'insert' => [
                            'label' => 'Umetni',
                        ],
                        'save' => [
                            'label' => 'Spremi',
                        ],
                    ],
                ],
            ],
            'grid' => [
                'label' => 'Mreža',
                'modal' => [
                    'heading' => 'Mreža',
                    'form' => [
                        'preset' => [
                            'label' => 'Predložak',
                            'placeholder' => 'Bez predloška',
                            'options' => [
                                'two' => 'Dva',
                                'three' => 'Tri',
                                'four' => 'Četiri',
                                'five' => 'Pet',
                                'two_start_third' => 'Dva (prva trećina)',
                                'two_end_third' => 'Dva (zadnja trećina)',
                                'two_start_fourth' => 'Dva (prva četvrtina)',
                                'two_end_fourth' => 'Dva (zadnja četvrtina)',
                            ],
                        ],
                        'columns' => [
                            'label' => 'Stupci',
                        ],
                        'from_breakpoint' => [
                            'label' => 'Od širine zaslona',
                            'options' => [
                                'default' => 'Sve',
                                'sm' => 'Mala',
                                'md' => 'Srednja',
                                'lg' => 'Velika',
                                'xl' => 'Vrlo velika',
                                '2xl' => 'Najveća',
                            ],
                        ],
                        'is_asymmetric' => [
                            'label' => 'Dva asimetrična stupca',
                        ],
                        'start_span' => [
                            'label' => 'Širina prvog',
                        ],
                        'end_span' => [
                            'label' => 'Širina drugog',
                        ],
                    ],
                ],
            ],
            'link' => [
                'label' => 'Poveznica',
                'modal' => [
                    'heading' => 'Poveznica',
                    'form' => [
                        'url' => [
                            'label' => 'URL',
                        ],
                        'should_open_in_new_tab' => [
                            'label' => 'Otvori u novoj kartici',
                        ],
                    ],
                ],
            ],
            'text_color' => [
                'label' => 'Boja teksta',
                'modal' => [
                    'heading' => 'Boja teksta',
                    'form' => [
                        'color' => [
                            'label' => 'Boja',
                            'options' => [
                                'slate' => 'Škriljevac',
                                'gray' => 'Siva',
                                'zinc' => 'Cink',
                                'neutral' => 'Neutralna',
                                'stone' => 'Kamena',
                                'mauve' => 'Sljezova',
                                'olive' => 'Maslinasta',
                                'mist' => 'Magličasta',
                                'taupe' => 'Sivosmeđa',
                                'red' => 'Crvena',
                                'orange' => 'Narančasta',
                                'amber' => 'Jantarna',
                                'yellow' => 'Žuta',
                                'lime' => 'Limeta',
                                'green' => 'Zelena',
                                'emerald' => 'Smaragdna',
                                'teal' => 'Tirkizna',
                                'cyan' => 'Cijan',
                                'sky' => 'Nebeska',
                                'blue' => 'Plava',
                                'indigo' => 'Indigo',
                                'violet' => 'Ljubičasta',
                                'purple' => 'Purpurna',
                                'fuchsia' => 'Fuksija',
                                'pink' => 'Ružičasta',
                                'rose' => 'Ružina',
                            ],
                        ],
                        'custom_color' => [
                            'label' => 'Prilagođena boja',
                        ],
                    ],
                ],
            ],
        ],
        'custom_blocks' => [
            'actions' => [
                'delete' => [
                    'label' => 'Obriši blok',
                ],
                'edit' => [
                    'label' => 'Uredi blok',
                ],
            ],
            'no_search_results_message' => 'Nema blokova koji odgovaraju pretrazi.',
            'search_label' => 'Pretraži blokove',
            'search_prompt' => 'Pretraži blokove',
        ],
        'file_attachments_accepted_file_types_message' => 'Učitane datoteke moraju biti tipa: :values.',
        'file_attachments_max_size_message' => 'Učitane datoteke ne smiju biti veće od :max kilobajta.',
        'no_merge_tag_search_results_message' => 'Nema varijabli koje odgovaraju pretrazi.',
        'mentions' => [
            'no_options_message' => 'Nema dostupnih opcija.',
            'no_search_results_message' => 'Nema rezultata za pretragu.',
            'search_prompt' => 'Počnite tipkati za pretragu',
            'searching_message' => 'Pretraživanje...',
        ],
        'toolbar' => [
            'label' => 'Alatna traka uređivača',
        ],
        'tools' => [
            'align_center' => 'Centriraj',
            'align_end' => 'Poravnaj na kraj',
            'align_justify' => 'Obostrano poravnanje',
            'align_start' => 'Poravnaj na početak',
            'clear_formatting' => 'Ukloni oblikovanje',
            'code' => 'Kod',
            'custom_blocks' => 'Blokovi',
            'details' => 'Detalji',
            'h4' => 'Naslov 4',
            'h5' => 'Naslov 5',
            'h6' => 'Naslov 6',
            'grid' => 'Mreža',
            'grid_delete' => 'Obriši mrežu',
            'highlight' => 'Istakni',
            'horizontal_rule' => 'Vodoravna crta',
            'lead' => 'Uvodni tekst',
            'merge_tags' => 'Varijable',
            'paragraph' => 'Odlomak',
            'small' => 'Sitni tekst',
            'subscript' => 'Indeks',
            'superscript' => 'Eksponent',
            'table' => 'Tablica',
            'table_delete' => 'Obriši tablicu',
            'table_add_column_before' => 'Dodaj stupac prije',
            'table_add_column_after' => 'Dodaj stupac poslije',
            'table_delete_column' => 'Obriši stupac',
            'table_add_row_before' => 'Dodaj redak iznad',
            'table_add_row_after' => 'Dodaj redak ispod',
            'table_delete_row' => 'Obriši redak',
            'table_merge_cells' => 'Spoji ćelije',
            'table_split_cell' => 'Podijeli ćeliju',
            'table_toggle_header_row' => 'Uključi/isključi zaglavlje retka',
            'table_toggle_header_cell' => 'Uključi/isključi ćeliju zaglavlja',
            'text_color' => 'Boja teksta',
        ],
        'uploading_file_message' => 'Učitavanje datoteke...',
    ],
    'select' => [
        'actions' => [
            'clear' => [
                'label' => 'Poništi odabir',
            ],
            'create_option' => [
                'label' => 'Dodaj',
            ],
            'edit_option' => [
                'label' => 'Uredi',
            ],
            'remove_option' => [
                'label' => 'Ukloni :label',
            ],
        ],
        'error_message' => 'Opcije nije moguće učitati. Pokušajte ponovno.',
        'no_options_message' => 'Nema dostupnih opcija.',
        'required_description' => 'Odaberite opciju.',
        'search_label' => 'Pretraga',
    ],
    'tags_input' => [
        'actions' => [
            'delete' => [
                'label' => 'Obriši',
            ],
        ],
        'tag_added' => 'Dodano: :tag',
        'tag_removed' => 'Uklonjeno: :tag',
    ],
    'text_input' => [
        'actions' => [
            'copy' => [
                'label' => 'Kopiraj',
                'message' => 'Kopirano',
            ],
        ],
    ],
    'toggle_buttons' => [
        'required_description' => 'Odaberite barem jednu opciju.',
    ],
];

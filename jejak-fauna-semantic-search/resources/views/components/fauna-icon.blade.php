@props(['fauna'])

{{--
    Ikon fauna: dipilih dari kelompok, taksonomi, dan nama spesies agar setiap
    hewan mendapat ikon sesuai jenisnya (burung, reptil, amfibi, ikan, mamalia,
    primata, serangga, moluska, atau krustasea).
--}}
@php
    $kelompok = strtolower($fauna['kelompok'] ?? '');
    $taksonomi = strtolower(is_array($fauna['taksonomi'] ?? null) ? implode(' ', $fauna['taksonomi']) : ($fauna['taksonomi'] ?? ''));
    $nama = strtolower(($fauna['nama'] ?? '').' '.($fauna['nama_ilmiah'] ?? ''));
    $teks = $kelompok.' '.$taksonomi.' '.$nama;

    $kataKunci = [
        'burung' => ['aves', 'columbid', 'burung', 'merpati', 'sikatan', 'luntur', 'paok', 'pitta', 'kuau', 'puyuh', 'berencet', 'empuloh', 'rangkong', 'jambu fruit', 'perkici', 'cica', 'murai', 'kangkok'],
        'reptil' => ['reptil', ' reptile', 'crocodyl', 'tomistoma', 'batagur', 'orlitia', 'siebenrockiella', 'heosemys', 'notochelys', 'pelochelys', 'buaya', 'ular', 'kura-kura', 'tuntong', 'turtle', 'ophiophagus', 'elaphe'],
        'amfibi' => ['amfibi', 'bufonid', 'bombinatorid', 'katak', 'kodok', 'ansonia', 'barbourula', 'meristogenys', 'pelophryne', 'philautus', 'frog', 'toad'],
        'ikan' => ['ikan', ' fish', 'fish', 'betta', 'cyprinid', 'cyprinidae', 'clarias', 'barbodes', 'parosphromenus', 'sphaerichthys', 'pangio', 'pari', 'hiu', 'shark', 'ray', 'saw fish', 'sawfish', 'seahorse', 'kuda laut', 'arwana', 'botia', 'loach', 'stingray', 'eagle ray', 'catfish', 'goby', 'rasbora'],
        'primata' => ['primata', 'pongo', 'nasalis', 'hylobates', 'presbytis', 'nycticebus', 'loris', 'owa', 'lutung', 'beruk', 'kukang', 'kungkang', 'bekantan', 'orangutan', 'surili', 'tarsius', 'monkey', 'ape'],
        'mamalia' => ['mamalia', 'aonyx', 'arctictis', 'binturong', 'catopuma', 'kucing', 'rusa', 'banteng', 'gajah', 'babirusa', 'sus barbatus', 'elephas', 'bos javanicus', 'musang', 'rheithrosciurus', 'pteromyscus', 'petinomys', 'murina', 'beruang', 'macan', 'neofelis', 'paus', 'lumba', 'dugong', 'dolphin', 'otter'],
        'serangga' => ['libellulid', 'coenagrionid', 'gryllacris', 'amphicnemis', 'brachygonia', 'dragonfly', 'damselfly', 'capung', 'lalat', 'kumbang'],
        'moluska' => ['brotia', 'ctenodesma', 'discomya', 'elongaria', 'paludomus', 'pseudodon', 'rectidens', 'schistodesmus', 'pachychilid', 'siput', 'kerang', 'keong', 'bivalve', 'gastropod'],
        'krustasea' => ['gecarcinucidae', 'arachnothelphusa', 'adeleana', 'crustacean', 'kepiting', 'udang', 'crab', 'shrimp'],
    ];

    $jenis = 'mamalia';
    $cocok = null;
    foreach ($kataKunci as $kandidat => $daftar) {
        if (array_filter($daftar, fn ($kata) => str_contains($teks, $kata))) {
            $cocok = $kandidat;
            break;
        }
    }
    if ($cocok !== null) {
        $jenis = $cocok;
    }

    // Kelompok "Lainnya" di dataset: tentukan ikon dari nama ilmiah (famili/genus).
    if ($cocok === null && str_starts_with($kelompok, 'lainnya')) {
        $ilmiah = strtolower($fauna['nama_ilmiah'] ?? '');
        $familiPola = [
            'primata' => '/^(presbytis|trachypithecus|macaca|hylobates|pongo|nasalis|nycticebus|tarsius|symphalangus)/',
            'burung' => '/^(alcedo|halcyon|pitta|buceros|rhinoplax|treron|spilornis|gracupica|copsychus)/',
            'reptil' => '/^(crocodylus|tomistoma|batagur|orlitia|siebenrockiella|heosemys|notochelys|pelochelys|python)/',
            'amfibi' => '/^(ansonia|barbourula|meristogenys|pelophryne|philautus|bufo|polypedates)/',
            'ikan' => '/^(betta|puntius|channa|mystus|rasbora|parosphromenus|sphaerichthys|clarias|barbodes|dasyatis|harpago)/',
            'serangga' => '/^(libellula|amphicnemis|brachygonia|gryllacris|helsodorus)/',
            'moluska' => '/^(brotia|ctenodesma|discomya|elongaria|paludomus|pseudodon|rectidens|schistodesmus)/',
            'krustasea' => '/^(arachnothelphusa|adeleana|gecarcinucus)/',
        ];

        foreach ($familiPola as $kandidat => $pola) {
            if (preg_match($pola, $ilmiah)) {
                $jenis = $kandidat;
                break;
            }
        }
    }
@endphp

<span {{ $attributes->merge(['class' => 'fauna-icon', 'data-icon' => $jenis]) }} aria-hidden="true">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" focusable="false">
        @switch($jenis)
            @case('burung')
                <path d="M4.5 14.5c0-3.6 3.2-6.5 7.2-6.5 1 0 1.6-.4 2.1-1.2l1.3-2 1.4 2.4 2 .3-1.3 2 .3 1.9c-1 3.3-3.8 5.3-7.3 5.3H4.5"/>
                <path d="M8.4 13.7 4 16.2l1 2 2.6-.6"/>
                <circle cx="17.4" cy="9.4" r=".5" fill="currentColor"/>
                @break
            @case('reptil')
                <path d="M3 10.5c2.4-1 4.2-.6 5.6.9 1.5 1.7 3.3 2.2 5.2 1.6"/>
                <path d="M13.8 13c1.6-.5 3.4-.4 5.4.6l2.1 1.1-2.6.4-2.4 1.3"/>
                <path d="M6.5 12.2 4.3 15m3.4-1.1L6 16.4m4.1-2.9L9.4 16.8"/>
                <circle cx="19.2" cy="6.4" r="2.3"/>
                <circle cx="18.4" cy="6" r=".5" fill="currentColor"/>
                @break
            @case('amfibi')
                <ellipse cx="12" cy="14.5" rx="7" ry="4.6"/>
                <circle cx="8.2" cy="10.6" r="1.7"/>
                <circle cx="15.8" cy="10.6" r="1.7"/>
                <circle cx="8.2" cy="10.4" r=".45" fill="currentColor"/>
                <circle cx="15.8" cy="10.4" r=".45" fill="currentColor"/>
                <path d="M4.6 16.6 2 14.6m17.4 2 2.6-2"/>
                @break
            @case('ikan')
                <path d="M15.5 12c-1.8-3.1-4.4-4.7-7.6-4.7-1.7 0-3.2.5-4.4 1.6 1 1.4 1 4.8 0 6.2 1.2 1.1 2.7 1.6 4.4 1.6 3.2 0 5.8-1.6 7.6-4.7Z"/>
                <path d="M15.5 12c1.6.2 3-.3 4.2-1.7.9 1.1.9 2.3 0 3.4-1.2-1.4-2.6-1.9-4.2-1.7Z"/>
                <circle cx="7.4" cy="10.8" r=".6" fill="currentColor"/>
                @break
            @case('primata')
                <circle cx="6.3" cy="8.4" r="2.3"/>
                <circle cx="17.7" cy="8.4" r="2.3"/>
                <circle cx="12" cy="13.4" r="5.4"/>
                <path d="M10.2 11.6c.4-.6 1-.9 1.8-.9s1.4.3 1.8.9"/>
                <circle cx="9.8" cy="13.6" r=".55" fill="currentColor"/>
                <circle cx="14.2" cy="13.6" r=".55" fill="currentColor"/>
                <path d="M9.6 17.4c.8-.9 1.6-1.3 2.4-1.3s1.6.4 2.4 1.3"/>
                @break
            @case('serangga')
                <ellipse cx="12" cy="14" rx="1.7" ry="4.6"/>
                <circle cx="12" cy="7.6" r="2"/>
                <path d="M10.6 13c-2.6-.6-4.4-2.4-4.9-5 2.4.2 4.2 1.6 4.9 3.6m2.8 1.4c2.6-.6 4.4-2.4 4.9-5-2.4.2-4.2 1.6-4.9 3.6"/>
                <path d="M10.7 16.6c-2.2.4-3.8 1.6-4.4 3.2 2.2-.1 3.8-1 4.6-2.5m2.4-.7c2.2.4 3.8 1.6 4.4 3.2-2.2-.1-3.8-1-4.6-2.5"/>
                <path d="M11 6.2 9.6 4.4M13 6.2l1.4-1.8"/>
                @break
            @case('moluska')
                <path d="M12 4.2c4.3 0 7.4 3.4 7.4 7.4S16.3 19 12 19s-7.4-3.4-7.4-7.4S7.7 4.2 12 4.2Z"/>
                <path d="M12 7.2c2.6 0 4.4 2 4.4 4.4S14.6 16 12 16s-4.4-2-4.4-4.4S9.4 7.2 12 7.2Z"/>
                <path d="M3.6 19.6h16.8a2 2 0 0 0-2-2H5.6a2 2 0 0 0-2 2Z"/>
                @break
            @case('krustasea')
                <ellipse cx="12" cy="13.4" rx="4.6" ry="3.8"/>
                <path d="M7.6 11.6C5.6 10 4.4 8 4.6 5.8c2 .4 3.6 1.8 4.4 3.8m7.4 2c2-1.6 3.2-3.6 3-5.8-2 .4-3.6 1.8-4.4 3.8"/>
                <path d="M9.2 17.2 7 20.2m7.8-3 2.2 3"/>
                <circle cx="10.2" cy="12.4" r=".55" fill="currentColor"/>
                <circle cx="13.8" cy="12.4" r=".55" fill="currentColor"/>
                @break
            @default
                <ellipse cx="10" cy="17.2" rx="2.1" ry="2.6"/>
                <ellipse cx="5.9" cy="12.6" rx="2" ry="2.4"/>
                <ellipse cx="8.5" cy="8.2" rx="1.9" ry="2.3"/>
                <ellipse cx="13.7" cy="8.2" rx="1.9" ry="2.3"/>
                <ellipse cx="16.3" cy="12.6" rx="2" ry="2.4"/>
                <ellipse cx="10" cy="13.4" rx="2.9" ry="2.5"/>
        @endswitch
    </svg>
</span>

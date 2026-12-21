{{-- Image d'un navire vu de profil : <x-icone-navire nom="Cuirassé" />. Fichiers : public/modeles/icones --}}
@props(['nom'])
@php
    $fichier = Str::slug($nom); // « Cuirassé » → « cuirasse »
    $fichier = is_file(public_path("modeles/icones/{$fichier}.webp")) ? $fichier : 'croiseur';
@endphp
<img src="/modeles/icones/{{ $fichier }}.webp" alt="" {{ $attributes->merge(['class' => 'shrink-0 h-auto']) }}>

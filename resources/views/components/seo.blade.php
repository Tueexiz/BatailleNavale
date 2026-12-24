{{-- Ce que lisent Google et les réseaux sociaux. Seules la racine et les règles sont faites pour être trouvées. --}}
@props(['titre', 'description', 'chemin' => '/'])
@php
    $site = rtrim(config('app.url'), '/');
    $adresse = $site.$chemin;
    $jeu = [
        '@context' => 'https://schema.org',
        '@type' => ['VideoGame', 'WebApplication'],
        'name' => config('app.name'),
        'url' => $adresse,
        'description' => $description,
        'image' => $site.'/images/partage.jpg',
        'inLanguage' => 'fr',
        'genre' => ['Stratégie', 'Bataille navale'],
        'gamePlatform' => 'Navigateur web',
        'applicationCategory' => 'GameApplication',
        'operatingSystem' => 'Tous',
        'playMode' => ['SinglePlayer', 'MultiPlayer', 'CoOp'],
        'numberOfPlayers' => ['@type' => 'QuantitativeValue', 'minValue' => 1, 'maxValue' => 32],
        'offers' => ['@type' => 'Offer', 'price' => 0, 'priceCurrency' => 'EUR'],
        'author' => ['@type' => 'Person', 'name' => 'Robin Demesmay', 'url' => 'https://rdemesmay.fr/'],
    ];
@endphp
<title>{{ $titre }}</title>
<meta name="description" content="{{ $description }}">
<link rel="canonical" href="{{ $adresse }}">
<meta property="og:type" content="website">
<meta property="og:locale" content="fr_FR">
<meta property="og:site_name" content="{{ config('app.name') }}">
<meta property="og:title" content="{{ $titre }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:url" content="{{ $adresse }}">
<meta property="og:image" content="{{ $site }}/images/partage.jpg">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="Une flotte de navires en 3D sur la mer, avec le titre Bataille Navale">
<meta name="twitter:card" content="summary_large_image">
@if ($chemin === '/')
    <script type="application/ld+json">{!! json_encode($jeu, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@endif

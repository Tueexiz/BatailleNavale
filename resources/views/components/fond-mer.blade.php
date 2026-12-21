{{-- Décor 3D derrière une page : la flotte en mer, ou ses épaves (coulee). Voir resources/js/interface/fondMer.js --}}
@props(['coulee' => false, 'vue' => 'accueil', 'mot' => [], 'aDroite' => false])
<div x-data="fondMer(@js(['coulee' => $coulee, 'vue' => $vue, 'mot' => $mot, 'aDroite' => $aDroite]))" class="fixed inset-0 -z-[1]" aria-hidden="true">
    <div x-ref="scene" class="absolute inset-0"></div>
    {{ $slot }}
</div>

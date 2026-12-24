{{-- Le texte d'un chapitre de <x-vitrine> : visible seulement quand son chapitre est choisi --}}
@props(['cle', 'titre' => null])
<section x-show="chapitre === '{{ $cle }}'" x-cloak x-transition:enter="transition duration-500 ease-out"
         x-transition:enter-start="opacity-0 translate-y-4" {{ $attributes->class('space-y-4') }}>
    @if ($titre)
        <h2 class="sr-only">{{ $titre }}</h2>
    @endif
    {{ $slot }}
</section>

{{-- Maquette 04 : Boutique. Chaque article est un chapitre : son nom surgit de l'eau, près du navire concerné --}}
<x-app-layout>
    <x-slot name="titre">Boutique</x-slot>
    <x-slot name="surScene">1</x-slot>

    @php
        $chapitres = ['utilite' => ['nom' => 'À quoi ça sert ?', 'mot' => ['BOUTIQUE']]];
        foreach ($bateaux as $bateau) {
            $chapitres['bateau-'.$bateau->id] = [
                'nom' => $bateau->nom,
                'mot' => [mb_strtoupper($bateau->nom)],
                'vue' => $bateau->typeBateau->nom,
                'bateau' => $bateau->nom, // son modèle 3D remplace le navire de base
                'note' => $joueur->niveau < $bateau->niveau_requis ? 'niveau '.$bateau->niveau_requis : null,
                'groupe' => 'Bateaux',
            ];
        }
        foreach ($armes as $arme) {
            $chapitres['arme-'.$arme->id] = [
                'nom' => $arme->nom,
                // « SALVE / EN CROIX » : sur deux lignes si le nom est long
                'mot' => explode(' ', mb_strtoupper($arme->nom), mb_strlen($arme->nom) > 11 ? 2 : 1),
                'vue' => $arme->typeBateau?->nom ?? 'accueil',
                'note' => $joueur->niveau < $arme->niveau_requis ? 'niveau '.$arme->niveau_requis : null,
                'groupe' => 'Armes',
            ];
        }
    @endphp

    <x-vitrine titre="Boutique" :chapitres="$chapitres">
        @include('partials.messages')

        <x-vitrine-texte cle="utilite">
            <p class="vitrine-phrase">Des armes et des bateaux plus forts. Tu les gagnes en jouant, jamais avec de l'argent réel.</p>
            <ol class="space-y-2">
                <li><strong>Joue.</strong> Chaque partie rapporte des pièces et de l'expérience, même perdue.</li>
                <li><strong>Monte de niveau.</strong> Chaque niveau t'offre des pièces et débloque de nouveaux articles.</li>
                <li><strong>Équipe une arme.</strong> Une par navire. En bataille, elle part toute seule après quelques tirs.</li>
                <li><strong>Prends un meilleur bateau.</strong> Dès le niveau 5. Son arme est prête plus vite.</li>
            </ol>
            <p><a href="{{ route('profil', ['onglet' => 'inventaire']) }}" class="lien">Voir mon inventaire</a></p>
        </x-vitrine-texte>

        @foreach ($bateaux as $bateau)
            <x-vitrine-texte :cle="'bateau-'.$bateau->id">
                <h2 class="sr-only">{{ $bateau->nom }}</h2>
                <p class="vitrine-phrase">{{ $bateau->phraseBonus() }}</p>
                <dl class="vitrine-infos">
                    <div><dt>Remplace ton</dt><dd>{{ $bateau->typeBateau->nom }}</dd></div>
                    <div><dt>Taille</dt><dd>{{ $bateau->typeBateau->taille }} cases, comme avant</dd></div>
                </dl>
                @if (in_array($bateau->id, $mesBateaux))
                    <p class="font-titre text-2xl">Il est dans ta flotte</p>
                @else
                    @include('partials.achat', ['article' => $bateau, 'action' => route('boutique.bateau', $bateau).'#bateau-'.$bateau->id])
                @endif
                {{-- Le bonus porte sur l'arme : sans arme équipée, il ne sert à rien --}}
                @unless (in_array($bateau->type_bateau_id, $typesArmes))
                    <p>Ton {{ mb_strtolower($bateau->typeBateau->nom) }} n'a pas d'arme. <a href="{{ route('profil', ['onglet' => 'inventaire']) }}" class="lien">Équipe-en une</a> pour profiter du bonus.</p>
                @endunless
            </x-vitrine-texte>
        @endforeach

        @foreach ($armes as $arme)
            @php($nbPossedes = $possedes[$arme->id] ?? 0)
            <x-vitrine-texte :cle="'arme-'.$arme->id">
                <h2 class="sr-only">{{ $arme->nom }}</h2>
                <p class="vitrine-phrase">{{ $arme->description }}</p>
                <dl class="vitrine-infos">
                    <div><dt>Navire</dt><dd>{{ $arme->typeBateau?->nom ?? 'Au choix' }}</dd></div>
                    <div><dt>Recharge</dt><dd>{{ $arme->recharge_tirs }} tirs</dd></div>
                    <div><dt>Tu en as</dt><dd>{{ $nbPossedes }}</dd></div>
                </dl>
                @include('partials.achat', ['article' => $arme, 'action' => route('boutique.acheter', $arme).'#arme-'.$arme->id])
                @if ($nbPossedes)
                    <p><a href="{{ route('profil', ['onglet' => 'inventaire']) }}" class="lien">L'équiper</a></p>
                @endif
            </x-vitrine-texte>
        @endforeach
    </x-vitrine>
</x-app-layout>

{{-- Règles : un chapitre à la fois, écrit sur la mer --}}
<x-app-layout>
    <x-slot name="seo">
        <x-seo chemin="/regles" titre="Règles de la bataille navale : comment jouer, navires et grille"
            description="Règles de la bataille navale : placer ses 5 navires sur la grille de 10 sur 10, tirer, couler la flotte. Et en ligne : armes, séries de tirs, équipes." />
    </x-slot>
    <x-slot name="surScene">1</x-slot>

    <x-vitrine titre="Règles de la bataille navale" :chapitres="[
        'essentiel' => ['nom' => 'L\'essentiel', 'mot' => ['COMMENT', 'JOUER']],
        'flotte' => ['nom' => 'La flotte', 'mot' => ['FLOTTE'], 'vue' => 'equipe'],
        'combat' => ['nom' => 'Le combat', 'mot' => ['COMBAT'], 'vue' => 'Cuirassé'],
        'caisses' => ['nom' => 'Les caisses bonus', 'mot' => ['CAISSES'], 'vue' => 'Croiseur'],
        'armes' => ['nom' => 'Les armes spéciales', 'mot' => ['ARMES'], 'vue' => 'Porte-avions'],
        'series' => ['nom' => 'Les séries de tirs', 'mot' => ['SÉRIES'], 'vue' => 'Torpilleur'],
        'equipe' => ['nom' => 'En ligne et en équipe', 'mot' => ['ÉQUIPE'], 'vue' => 'equipe'],
        'classement' => ['nom' => 'Classement', 'mot' => ['GRADES'], 'vue' => 'Cuirassé'],
        'chrono' => ['nom' => 'Chrono et déconnexion', 'mot' => ['CHRONO'], 'vue' => 'Sous-marin'],
        'questions' => ['nom' => 'Questions', 'mot' => ['QUESTIONS']],
    ]">
        <x-vitrine-texte cle="essentiel" titre="Comment jouer à la bataille navale">
            <p class="vitrine-phrase">Coule les 5 navires ennemis avant de perdre les tiens.</p>
            <ol class="space-y-2">
                <li><strong>Place tes 5 navires.</strong> Glisse-les sur ta grille, appuie dessus pour les tourner.</li>
                <li><strong>Tire chez l'ennemi.</strong> Une case par tour. Une explosion : touché. Une gerbe d'eau : raté.</li>
                <li><strong>Coule toute sa flotte.</strong> Le premier qui y arrive gagne.</li>
            </ol>
        </x-vitrine-texte>

        <x-vitrine-texte cle="flotte" titre="Les 5 navires et la grille">
            <p class="vitrine-phrase">5 navires par joueur, posés à l'horizontale ou à la verticale.</p>
            <ul class="space-y-2">
                @foreach (['Porte-avions' => 5, 'Cuirassé' => 4, 'Croiseur' => 3, 'Sous-marin' => 3, 'Torpilleur' => 2] as $nom => $cases)
                    <li class="flex items-center gap-4">
                        <span class="w-32">{{ $nom }}</span>
                        {{-- La taille, dessinée en cases --}}
                        <span class="flex gap-1" aria-hidden="true">
                            @for ($i = 0; $i < $cases; $i++)
                                <span class="w-6 h-6 rounded-[3px] bg-blanc"></span>
                            @endfor
                        </span>
                        <span class="sr-only">{{ $cases }} cases</span>
                    </li>
                @endforeach
            </ul>
            <p>Ils ne peuvent ni sortir de la grille (10×10 en 1 contre 1), ni se chevaucher.</p>
        </x-vitrine-texte>

        <x-vitrine-texte cle="combat" titre="Tirer, toucher, couler">
            <p class="vitrine-phrase">On tire chacun son tour, une case à la fois.</p>
            <ul>
                <li><strong>Raté</strong> : il n'y avait que de l'eau.</li>
                <li><strong>Touché</strong> : un navire brûle sur cette case.</li>
                <li><strong>Coulé</strong> : toutes les cases du navire sont touchées.</li>
                <li><strong>Caisse</strong> : tu as trouvé un bonus.</li>
            </ul>
            <p>La partie s'arrête quand les 5 navires d'un camp sont coulés.</p>
        </x-vitrine-texte>

        <x-vitrine-texte cle="caisses" titre="Les caisses bonus">
            <p class="vitrine-phrase">Tire sur tes caisses pour gagner des pièces et de l'expérience.</p>
            <ul>
                <li>Pendant le placement, tu les caches toi-même <strong>sur la grille adverse</strong>. Ton adversaire ne les voit pas.</li>
                <li>Pose-les là où tu comptais tirer : tu ne gaspilles aucun tir.</li>
                <li>S'il y a un navire sur la même case, il est touché <strong>et</strong> tu prends la caisse.</li>
                <li>En équipe, la caisse revient à celui qui tire dessus.</li>
            </ul>
        </x-vitrine-texte>

        <x-vitrine-texte cle="armes" titre="Les armes spéciales">
            <p class="vitrine-phrase">Une arme par navire. Elle se charge quand tu tires, puis part toute seule.</p>
            <ul>
                <li>Chaque tir normal recharge d'un cran les armes de tes navires à flot.</li>
                <li>Arme chargée : elle se déclenche à ton tir suivant, puis la recharge recommence.</li>
                <li>Un navire coulé perd son arme. Protège les mieux armés.</li>
                <li>Les bateaux de la boutique rechargent leur arme plus vite. Ils gardent la même taille.</li>
            </ul>
            @auth
                <p><a href="{{ route('boutique') }}" class="lien">Voir les armes à la boutique</a></p>
            @endauth
        </x-vitrine-texte>

        <x-vitrine-texte cle="series" titre="Les séries de tirs">
            <p class="vitrine-phrase">Enchaîne les tirs réussis pour débloquer un bonus. Un tir dans l'eau remet à zéro.</p>
            <dl class="vitrine-series">
                <div><dt>3 <span>Éclaireurs</span></dt><dd>Une zone 3×3 de la grille ennemie est révélée.</dd></div>
                <div><dt>5 <span>Brouillage radar</span></dt><dd>L'adversaire ne voit pas le résultat de ses 2 prochains tirs. L'IA, elle, tire au hasard.</dd></div>
                <div><dt>7 <span>Barrage</span></dt><dd>3 tirs gratuits d'affilée.</dd></div>
                <div><dt>9 <span>Pression</span></dt><dd>L'adversaire n'a plus que {{ config('jeu.chrono.duree_tour_reduite') }} s par tour, pendant 3 tours. L'IA, elle, tire au hasard.</dd></div>
            </dl>
            <p>Ramasser une caisse compte comme un tir réussi.</p>
        </x-vitrine-texte>

        <x-vitrine-texte cle="equipe" titre="Jouer en ligne et en équipe">
            <p class="vitrine-phrase">Crée un salon, partage son code, et l'hôte lance quand tout le monde est prêt.</p>
            <ul>
                <li>De 1 contre 1 à 16 contre 16. La grille grandit avec l'équipe, de 10×10 à 40×40.</li>
                <li>Une équipe partage une seule grande grille : chacun y place sa flotte.</li>
                <li>Les équipes tirent à tour de rôle, un joueur à la fois. On commence quand tous ont placé leur flotte.</li>
                <li>Ta flotte est coulée ? Tu tires encore, mais sans armes spéciales.</li>
                <li>L'équipe qui coule <strong>toutes</strong> les flottes adverses gagne. Si un joueur abandonne, son équipe perd.</li>
            </ul>
        </x-vitrine-texte>

        <x-vitrine-texte cle="classement" titre="Classement et grades">
            <p class="vitrine-phrase">Gagne des duels en ligne pour passer de Matelot à Amiral.</p>
            <ul>
                <li>« Duel en ligne » te trouve un adversaire tout seul, le plus proche de ton classement.</li>
                <li>Une victoire rapporte environ 20 points, et plus contre un joueur mieux classé que toi.</li>
                <li>Une défaite coûte deux fois moins. Tu ne descends jamais sous zéro.</li>
                <li>Les parties contre l'IA, en équipe et en salon privé ne changent pas tes points.</li>
            </ul>
            @auth
                <p><a href="{{ route('classement') }}" class="lien">Voir le classement</a></p>
            @endauth
        </x-vitrine-texte>

        <x-vitrine-texte cle="chrono" titre="Chrono et déconnexion">
            <p class="vitrine-phrase">En ligne, tu as {{ config('jeu.chrono.duree_tour') }} secondes pour tirer. Contre l'IA, pas de chrono.</p>
            <ul>
                <li>Temps écoulé : ton tour passe et ta série retombe à zéro. C'est le serveur qui compte.</li>
                <li>Un joueur est déconnecté après {{ config('jeu.deconnexion.tours_manques_max') }} tours manqués ou {{ config('jeu.deconnexion.delai_inactivite') }} s sans signe de vie. S'il revient, il reprend sa place.</li>
                <li>En 1 contre 1, si l'autre ne revient pas, tu peux réclamer la victoire, avec ses récompenses.</li>
                <li>En équipe, les tours d'un absent passent. La victoire se réclame si toute l'équipe adverse est partie.</li>
            </ul>
        </x-vitrine-texte>

        <x-vitrine-texte cle="questions" titre="Questions fréquentes">
            <p class="vitrine-phrase">Gratuit, dans le navigateur, sur ordinateur et sur téléphone.</p>
            <dl class="space-y-3">
                <div><dt><strong>Peut-on jouer à deux, avec un ami ?</strong></dt><dd>Oui. Crée un salon et donne-lui le code : chacun joue sur son appareil.</dd></div>
                <div><dt><strong>Peut-on jouer seul ?</strong></dt><dd>Oui, contre l'IA, sans limite de temps.</dd></div>
                <div><dt><strong>Faut-il un compte ?</strong></dt><dd>Oui, avec une adresse email à confirmer. Il garde tes pièces, ton niveau et tes bateaux.</dd></div>
            </dl>
        </x-vitrine-texte>
    </x-vitrine>
</x-app-layout>

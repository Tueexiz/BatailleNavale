<x-app-layout>
    <x-slot name="titre">Règles</x-slot>

    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">
        <h1 class="font-titre text-3xl">Règles du jeu</h1>

        <section class="panneau p-6 space-y-2">
            <h2 class="titre-section">1. La flotte</h2>
            <p>Chaque joueur place 5 navires sur sa grille (10×10 en 1v1), horizontalement ou verticalement, sans dépasser ni se chevaucher :</p>
            <ul class="list-disc ps-6 text-slate-300">
                <li>Porte-avions : 5 cases</li>
                <li>Cuirassé : 4 cases</li>
                <li>Croiseur : 3 cases</li>
                <li>Sous-marin : 3 cases</li>
                <li>Torpilleur : 2 cases</li>
            </ul>
        </section>

        <section class="panneau p-6 space-y-2">
            <h2 class="titre-section">2. Les caisses bonus</h2>
            <p>Pendant le placement de ta flotte, tu caches aussi des caisses sur la grille adverse. Comme en bataille navale on ne tire que sur la grille adverse, <strong>ces caisses sont pour toi</strong> : quand tu tires sur une case où tu as posé une caisse, tu gagnes immédiatement de la monnaie et de l'XP.</p>
            <ul class="list-disc ps-6 text-slate-300">
                <li>Ton adversaire ne voit pas tes caisses.</li>
                <li>Le tir compte quand même normalement : si un navire est sur la même case, il est touché <em>et</em> tu ramasses la caisse.</li>
                <li>Astuce : place tes caisses là où tu comptes tirer de toute façon, pour ne pas gaspiller de tirs.</li>
                <li>En équipe : la caisse revient au coéquipier qui tire dessus.</li>
            </ul>
        </section>

        <section class="panneau p-6 space-y-2">
            <h2 class="titre-section">3. Le combat</h2>
            <p>On tire chacun son tour. Une case peut être : <span class="text-sky-300">eau</span>, <span class="text-slate-300">raté</span>, <span class="text-alerte">touché</span>, <span class="text-alerte font-bold">coulé</span> ou <span class="text-or">caisse découverte</span>. La partie se termine quand les 5 navires d'un camp sont coulés.</p>
        </section>

        <section class="panneau p-6 space-y-2">
            <h2 class="titre-section">4. Armes spéciales</h2>
            <p>Les armes s'achètent dans la boutique avec la monnaie et se débloquent avec le niveau. On en équipe une par navire.</p>
            <ul class="list-disc ps-6 text-slate-300">
                <li>Chaque <strong>tir normal</strong> recharge d'un cran les armes de tes navires encore à flot.</li>
                <li>Quand une arme est chargée (ex. 5 tirs), elle se déclenche <strong>automatiquement</strong> sur ton tir suivant, puis la recharge recommence.</li>
                <li>Un navire <strong>coulé perd son arme</strong> : protège tes navires les mieux armés !</li>
            </ul>
        </section>

        <section class="panneau p-6 space-y-2">
            <h2 class="titre-section">5. Séries de tirs</h2>
            <p>Enchaîne les tirs réussis sans rater (toucher un navire ou ramasser une caisse) pour débloquer des bonus :</p>
            <ul class="list-disc ps-6 text-slate-300">
                <li><strong>3 : Éclaireurs</strong>, une zone 3×3 de la grille ennemie est révélée.</li>
                <li><strong>5 : Brouillage radar</strong>, l'adversaire ne voit pas le résultat de ses 2 prochains tirs (case marquée <span class="text-purple-300 font-bold">?</span>) ; tout est révélé à son tour suivant. Contre l'IA : elle tire au hasard pendant 2 tours.</li>
                <li><strong>7 : Barrage</strong>, 3 tirs gratuits d'affilée.</li>
                <li><strong>9 : Pression</strong>, en ligne, le chrono de l'adversaire passe à <strong>10 s</strong> pendant 3 tours (contre l'IA : elle tire au hasard pendant 3 tours).</li>
            </ul>
            <p class="text-slate-400 text-sm">Un tir dans l'eau remet la série à zéro.</p>
        </section>

        <section class="panneau p-6 space-y-2">
            <h2 class="titre-section">6. En ligne et en équipe</h2>
            <p>Crée un salon (1v1 ou équipes de 2v2 à 16v16), partage son code, mets-toi prêt : l'hôte lance la partie.</p>
            <ul class="list-disc ps-6 text-slate-300">
                <li>Personne ne peut tirer tant que <strong>tous</strong> les joueurs n'ont pas validé leur placement.</li>
                <li>Chaque équipe a <strong>une grande grille commune</strong> : chaque joueur y place sa propre flotte, sans chevaucher celles de ses coéquipiers. La grille grandit avec l'équipe : 10×10 en 1v1, 15×15 en 2v2… 40×40 en 16v16.</li>
                <li>Les équipes jouent <strong>à tour de rôle</strong>, un joueur à la fois : équipe 1 joueur 1, équipe 2 joueur 1, équipe 1 joueur 2…</li>
                <li>Si ta flotte est coulée, tu <strong>continues de tirer</strong> à ton tour pour aider ton équipe (mais tu perds tes armes spéciales).</li>
                <li>L'équipe qui coule <strong>toutes</strong> les flottes adverses gagne. Abandonner fait perdre toute son équipe.</li>
            </ul>
        </section>

        <section class="panneau p-6 space-y-2">
            <h2 class="titre-section">7. Chrono, déconnexion et forfait</h2>
            <ul class="list-disc ps-6 text-slate-300">
                <li>En ligne, chaque tour dure <strong>{{ config('jeu.chrono.duree_tour') }} secondes</strong> (la barre devient rouge sous 5 s). Temps écoulé : ton tour passe et ta série retombe à zéro. Contre l'IA, pas de chrono.</li>
                <li>C'est le <strong>serveur</strong> qui chronomètre : changer l'heure de ton ordinateur ne sert à rien.</li>
                <li>Un joueur est <strong>déconnecté</strong> s'il laisse passer {{ config('jeu.deconnexion.tours_manques_max') }} tours d'affilée ou ne donne plus signe de vie pendant {{ config('jeu.deconnexion.delai_inactivite') }} s (onglet fermé). S'il revient, il reprend normalement.</li>
                <li>En 1v1, tu vois « Adversaire déconnecté » avec un compte à rebours ; à la fin, tu peux <strong>réclamer la victoire par forfait</strong> (avec les récompenses d'une victoire).</li>
                <li>En équipe, les tours d'un joueur absent passent au chrono. Si <strong>toute</strong> l'équipe adverse est déconnectée, ton équipe peut réclamer la victoire.</li>
            </ul>
        </section>
    </div>
</x-app-layout>

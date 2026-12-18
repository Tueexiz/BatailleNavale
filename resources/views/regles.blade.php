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
            <p>Les armes s'achètent dans la boutique avec la monnaie et se débloquent avec le niveau. Chaque arme équipée sur un bateau se recharge avec tes tirs normaux (ex. 5 tirs) puis se déclenche automatiquement au tir suivant.</p>
        </section>

        <section class="panneau p-6 space-y-2">
            <h2 class="titre-section">5. Séries de tirs</h2>
            <p>Enchaîne les tirs touchés sans rater pour débloquer des bonus : éclaireurs (3), brouillage radar (5), barrage (7), pression (9).</p>
        </section>
    </div>
</x-app-layout>

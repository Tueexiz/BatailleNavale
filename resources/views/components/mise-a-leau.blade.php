{{-- Ouverture des pages en 3D : une affiche pendant le chargement, puis la cinématique (jeu/chargement.js).
     À placer dans un composant Alpine qui contient chargement().
     Pendant le film, toucher l'écran ne fait rien : seul le bouton « Passer » (ou Échap) le coupe. --}}
<div class="ouverture" x-show="voile !== 'absent'" x-transition:leave="transition-opacity duration-300" x-transition:leave-end="opacity-0"
     :class="voile === 'film' && 'ouverture-film'">
    <img class="ouverture-affiche" :src="affiche" alt="" x-show="affiche" @@load="$el.dataset.la = 1">
    <div class="ouverture-etat">
        <p role="status" x-show="!panne" x-text="etapeEnCours">On remplit la mer</p>
        <div class="ouverture-barre" x-show="!panne" aria-hidden="true"><div :style="`transform: scaleX(${avancee})`" style="transform: scaleX(0.05)"></div></div>
        <p role="alert" x-show="panne" x-cloak>La 3D n'a pas démarré. Recharge la page, ou essaie un autre navigateur.
            <a href="{{ route('accueil') }}" class="underline underline-offset-4">Retour à l'accueil</a></p>
    </div>
    <button type="button" class="ouverture-passer" x-show="voile === 'film'" x-cloak @click="passerLeFilm()">Passer</button>
</div>

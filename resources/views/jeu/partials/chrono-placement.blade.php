{{-- Chrono de placement (parties en ligne). Utilise les méthodes de resources/js/jeu/chronoPlacement.js --}}
<template x-if="chrono">
    <div class="rounded-md border border-acier p-3 text-sm space-y-2" data-test="chrono-placement">
        <div class="flex justify-between items-baseline">
            <span class="titre-section">Temps de placement</span>
            <span class="font-titre text-lg" :class="secondesPlacement() <= 10 ? 'text-alerte' : 'text-radar'" x-text="texteChronoPlacement()"></span>
        </div>
        <div class="h-2 rounded-full bg-abysse overflow-hidden">
            <div class="h-full transition-all duration-300" :class="secondesPlacement() <= 10 ? 'bg-alerte' : 'bg-radar'"
                 :style="`width: ${pourcentagePlacement()}%`"></div>
        </div>
        <p class="text-xs text-slate-400">À 0, les flottes non validées sont placées au hasard et la bataille commence.</p>
    </div>
</template>

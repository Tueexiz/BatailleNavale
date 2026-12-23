{{-- Un tir du journal (variable Alpine : ligne.coup). Survol : sa case s'allume ; clic : la caméra y va --}}
<button type="button" class="coup" @pointerenter="montrerCase(ligne.coup)" @pointerleave="montrerCase(null)"
        @focus="montrerCase(ligne.coup)" @blur="montrerCase(null)" @click="allerVoir(ligne.coup)">
    <span class="coup-case" x-text="ligne.coup.case"></span>
    <x-signe resultat="ligne.coup.resultat" />
    <span :class="ligne.coup.resultat === 'touche' || ligne.coup.resultat === 'coule' ? 'font-semibold' : ''" x-text="ligne.coup.texte"></span>
    <span class="ms-auto ps-2 truncate text-encre/80" x-text="ligne.coup.qui"></span>
</button>

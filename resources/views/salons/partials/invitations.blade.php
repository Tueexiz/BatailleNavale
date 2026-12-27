{{-- Invitations à un salon reçues en direct (canal privé du joueur). Inclus dans layouts/app. --}}
@auth
    <div x-data="invitations({{ auth()->id() }}, '{{ route('presence') }}', {{ config('jeu.deconnexion.intervalle_presence') }})" class="fixed z-50 space-y-3 max-sm:top-14 max-sm:inset-x-3 sm:bottom-4 sm:right-4 sm:w-80">
        {{-- Un joueur cherche un duel : le premier qui accepte le rejoint --}}
        <template x-if="duel">
            <div class="panneau border p-4 border-encre">
                <p class="text-sm"><span class="font-titre" x-text="duel.de"></span>, <span x-text="duel.grade"></span>, cherche un adversaire.</p>
                <div class="mt-3 flex gap-2">
                    <a href="{{ route('recherche') }}" class="flex-1"><x-primary-button type="button" class="w-full !py-1.5">Relever le défi</x-primary-button></a>
                    <x-secondary-button @click="duel = null">Ignorer</x-secondary-button>
                </div>
            </div>
        </template>
        <template x-for="invitation in liste" :key="invitation.id">
            <div class="panneau border p-4 border-encre">
                <p class="text-sm"><span class="text-encre" x-text="invitation.de"></span> t'invite dans son salon
                    <span class="font-titre" x-text="invitation.mode"></span>.</p>
                <div class="mt-3 flex gap-2">
                    <form method="POST" action="{{ route('salons.rejoindre.code') }}" class="flex-1">
                        @csrf
                        <input type="hidden" name="code" :value="invitation.code">
                        <x-primary-button class="w-full !py-1.5">Rejoindre</x-primary-button>
                    </form>
                    <x-secondary-button @click="ignorer(invitation)">Ignorer</x-secondary-button>
                </div>
            </div>
        </template>
    </div>
@endauth

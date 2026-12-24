{{-- Le joueur revient de sa boîte mail : la page se recharge et l'envoie jouer si l'adresse est confirmée --}}
<x-guest-layout>
    <div x-data @visibilitychange.document="document.visibilityState === 'visible' && window.location.reload()">
        <h1 class="font-titre text-xl lg:text-2xl">Confirme ton adresse</h1>
        <p class="mt-2">Un lien est parti vers <span class="font-semibold break-all">{{ auth()->user()->email }}</span>. Ouvre-le et tu peux jouer.</p>
        <p class="mt-2 text-sm text-encre/80">Rien reçu ? Regarde dans les indésirables.</p>

        @if (session('status') === 'verification-link-sent')
            <p class="mt-3 text-sm font-semibold" role="status">Nouveau lien envoyé.</p>
        @endif
        <x-input-error :messages="$errors->get('email')" class="mt-3" />

        <form method="POST" action="{{ route('verification.send') }}" class="mt-4 lg:mt-6">
            @csrf
            <x-primary-button class="w-full">Renvoyer l'email</x-primary-button>
        </form>
        <div class="mt-3 flex items-center justify-between gap-4 text-sm text-encre/80">
            <a href="{{ route('profile.edit') }}" class="py-3 underline underline-offset-4 decoration-encre/40 hover:decoration-encre">Corriger l'adresse</a>
            <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="min-h-11 hover:text-encre">Se déconnecter</button></form>
        </div>
    </div>
</x-guest-layout>

{{-- Double vérification : le code reçu par email. one-time-code : l'iPhone le propose tout seul au-dessus du clavier --}}
<x-guest-layout>
    <h1 class="font-titre text-xl lg:text-2xl">Ton code de connexion</h1>
    <p class="mt-1 text-sm text-encre/80">Envoyé à <span class="font-semibold break-all">{{ $email }}</span></p>

    <form method="POST" action="{{ route('connexion.code') }}" class="mt-4 lg:mt-6 space-y-4">
        @csrf
        <div>
            <x-input-label for="code" value="Code à 6 chiffres" />
            <x-text-input id="code" class="block mt-1 w-full text-center font-titre !text-3xl tracking-[0.3em]" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus
                x-data @input="$el.value.length === 6 && $el.checkValidity() && $el.form.requestSubmit()" />
            <x-input-error :messages="$errors->get('code')" class="mt-2" />
        </div>
        <x-primary-button class="w-full">Se connecter</x-primary-button>
    </form>

    <div class="mt-4 flex items-center justify-between gap-4 text-sm text-encre/80">
        <form method="POST" action="{{ route('connexion.code.renvoyer') }}">@csrf<button type="submit" class="min-h-11 underline underline-offset-4 decoration-encre/40 hover:decoration-encre">Renvoyer un code</button></form>
        <a href="{{ route('login') }}" class="py-3 hover:text-encre">Annuler</a>
    </div>
</x-guest-layout>

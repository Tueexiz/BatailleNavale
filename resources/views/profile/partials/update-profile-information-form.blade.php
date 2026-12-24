<section>
    <header>
        <h2 class="titre-section">
            {{ __('Profile Information') }}
        </h2>

        <p class="mt-1 text-sm text-encre/80">
            {{ __("Update your account's profile information and email address.") }}
        </p>
    </header>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <form method="post" action="{{ route('profile.update') }}" class="mt-4 lg:mt-6 space-y-4 lg:space-y-6">
        @csrf
        @method('patch')

        <div>
            <x-input-label for="pseudo" value="Pseudo" />
            <x-text-input id="pseudo" name="pseudo" type="text" class="mt-1 block w-full" :value="old('pseudo', $user->pseudo)" required autofocus autocomplete="nickname" />
            <x-input-error class="mt-2" :messages="$errors->get('pseudo')" />
        </div>

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $user->email)" required autocomplete="username" />
            <x-input-error class="mt-2" :messages="$errors->get('email')" />

            @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                <div>
                    <p class="text-sm mt-2 text-encre">
                        {{ __('Your email address is unverified.') }}

                        <button form="send-verification" class="underline text-sm text-encre/80 hover:text-encre rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-encre">
                            {{ __('Click here to re-send the verification email.') }}
                        </button>
                    </p>

                    @if (session('status') === 'verification-link-sent')
                        <p class="mt-2 font-medium text-sm text-encre">
                            {{ __('A new verification link has been sent to your email address.') }}
                        </p>
                    @endif
                </div>
            @endif
        </div>

        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('Save') }}</x-primary-button>

            @if (session('status') === 'profile-updated')
                <p
                    x-data="{ show: true }"
                    x-show="show"
                    x-transition
                    x-init="setTimeout(() => show = false, 2000)"
                    class="text-sm text-encre/80"
                >{{ __('Saved.') }}</p>
            @endif
        </div>
    </form>
</section>

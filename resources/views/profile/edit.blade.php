<x-app-layout>
    <x-slot name="titre">Paramètres du compte</x-slot>

    <x-fond-mer :mot="['COMPTE']" vue="page" />

    <div class="pb-10 sous-titre-en-mer">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-5">
            <h1 class="sr-only">Ton compte</h1>
            <div class="panneau p-4 sm:p-8">
                <div class="max-w-xl">
                    @include('profile.partials.update-profile-information-form')
                </div>
            </div>

            <div class="panneau p-4 sm:p-8">
                <div class="max-w-xl">
                    @include('profile.partials.update-password-form')
                </div>
            </div>

            <div class="panneau p-4 sm:p-8">
                <div class="max-w-xl">
                    @include('profile.partials.delete-user-form')
                </div>
            </div>
        </div>
    </div>
</x-app-layout>

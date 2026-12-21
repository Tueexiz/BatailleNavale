{{-- Messages flash : "succes" ou "erreur", posés par les contrôleurs avec ->with(...) --}}
@if (session('succes'))
    <div class="rounded-lg border border-encre/60 bg-blanc text-encre px-4 py-3 text-sm">{{ session('succes') }}</div>
@endif
@if (session('erreur'))
    <div class="rounded-lg border border-braise bg-blanc text-braise px-4 py-3 text-sm">{{ session('erreur') }}</div>
@endif
@if ($errors->any())
    <div class="rounded-lg border border-braise bg-blanc text-braise px-4 py-3 text-sm">{{ $errors->first() }}</div>
@endif

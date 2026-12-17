{{-- Messages flash : "succes" ou "erreur", posés par les contrôleurs avec ->with(...) --}}
@if (session('succes'))
    <div class="rounded-lg border border-radar/60 bg-radar/10 text-radar px-4 py-3 text-sm">{{ session('succes') }}</div>
@endif
@if (session('erreur'))
    <div class="rounded-lg border border-alerte/60 bg-alerte/10 text-alerte px-4 py-3 text-sm">{{ session('erreur') }}</div>
@endif
@if ($errors->any())
    <div class="rounded-lg border border-alerte/60 bg-alerte/10 text-alerte px-4 py-3 text-sm">{{ $errors->first() }}</div>
@endif

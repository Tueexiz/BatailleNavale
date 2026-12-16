<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center justify-center px-5 py-2.5 bg-radar border border-transparent rounded-md font-titre text-sm text-abysse uppercase tracking-widest hover:brightness-110 focus:outline-none focus:ring-2 focus:ring-radar focus:ring-offset-2 focus:ring-offset-abysse disabled:opacity-40 transition']) }}>
    {{ $slot }}
</button>

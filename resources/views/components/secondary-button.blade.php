<button {{ $attributes->merge(['type' => 'button', 'class' => 'inline-flex items-center px-4 py-2 bg-transparent border border-acier rounded-md font-semibold text-xs text-slate-200 uppercase tracking-widest hover:border-radar hover:text-radar focus:outline-none focus:ring-2 focus:ring-radar disabled:opacity-25 transition']) }}>
    {{ $slot }}
</button>

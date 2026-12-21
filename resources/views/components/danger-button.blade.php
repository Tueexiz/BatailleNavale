<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center justify-center px-6 py-2 rounded-full bg-braise text-blanc text-sm font-semibold hover:bg-encre transition-colors']) }}>
    {{ $slot }}
</button>

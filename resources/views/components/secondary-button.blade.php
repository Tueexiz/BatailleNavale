<button {{ $attributes->merge(['type' => 'button', 'class' => 'inline-flex items-center justify-center bouton-discret !px-4 !py-2 text-sm disabled:opacity-40']) }}>
    {{ $slot }}
</button>

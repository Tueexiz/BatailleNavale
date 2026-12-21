<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center justify-center bouton-vif disabled:opacity-40']) }}>
    {{ $slot }}
</button>

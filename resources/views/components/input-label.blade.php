@props(['value'])

<label {{ $attributes->merge(['class' => 'block font-medium text-sm text-encre/80']) }}>
    {{ $value ?? $slot }}
</label>

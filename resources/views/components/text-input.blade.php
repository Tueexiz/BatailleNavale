@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'bg-white/60 border-encre/40 text-encre placeholder-encre/60 focus:border-encre focus:ring-encre rounded-md shadow-sm']) }}>

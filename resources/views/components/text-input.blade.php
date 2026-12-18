@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'bg-abysse border-acier text-slate-100 placeholder-slate-500 focus:border-radar focus:ring-radar rounded-md shadow-sm']) }}>

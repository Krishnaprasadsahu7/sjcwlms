@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'rounded-lg border-slate-300 text-sm shadow-sm placeholder:text-slate-400 focus:border-primary focus:ring-primary disabled:bg-slate-50 disabled:text-slate-500']) }}>

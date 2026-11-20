@props(['active' => false, 'icon' => null])

<a {{ $attributes->merge(['class' => 'side-link'.($active ? ' side-link-active' : '')]) }} @if($active) aria-current="page" @endif>
    @if ($icon)<x-icon :name="$icon" class="h-5 w-5 {{ $active ? 'text-white' : 'opacity-70' }}" />@endif
    <span>{{ $slot }}</span>
</a>

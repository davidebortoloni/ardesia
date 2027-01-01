@use(Ardesia\Pagination\Page)
@props(Page $page, string $label = 'Pages')

@if ($page->lastPage > 1)
<nav {{ $attributes->merge(['class' => 'pagination', 'aria-label' => $label]) }}>
    <ul>
        @foreach ($page->links() as $link)
        <li>
            @if ($link['active'])
            <a href="{{ $link['url'] }}" aria-current="page">{{ $link['label'] }}</a>
            @elseif ($link['url'] !== null)
            <a href="{{ $link['url'] }}">{!! $link['label'] !!}</a>
            @else
            <span>{!! $link['label'] !!}</span>
            @endif
        </li>
        @endforeach
    </ul>
</nav>
@endif

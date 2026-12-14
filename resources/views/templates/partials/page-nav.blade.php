{{-- Om oss and Kontakt in the header of every template (App\Support\MagazinePages). Integritetspolicy is only linked
     from the footer (decided 14 December 2026). The caller passes classes for its own header; text style and colour
     come from the surrounding bar, so every theme works. --}}
@php($headerLinks = array_diff_key($pageLinks ?? [], ['integritetspolicy' => true]))
@if (! empty($headerLinks))
    <nav aria-label="Information" class="{{ $class ?? '' }}">
        <ul class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1">
            @foreach ($headerLinks as $link)
                <li><a href="{{ $link['url'] }}" class="hover:underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current">{{ $link['title'] }}</a></li>
            @endforeach
        </ul>
    </nav>
@endif

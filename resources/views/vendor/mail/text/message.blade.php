<x-mail::layout>
    {{-- Header --}}
    <x-slot:header>
        <x-mail::header :url="config('app.url')">
            CotaTrans
        </x-mail::header>
    </x-slot:header>

    {{-- Body --}}
    {{ $slot }}

    {{-- Subcopy --}}
    @isset($subcopy)
        <x-slot:subcopy>
            <x-mail::subcopy>
                {{ $subcopy }}
            </x-mail::subcopy>
        </x-slot:subcopy>
    @endisset

    {{-- Footer --}}
    <x-slot:footer>
        <x-mail::footer>
Restez informé de vos trajets sur notre chaîne WhatsApp : {{ \App\Support\Services::chaine() }}

CotaTrans · {{ \App\Support\Services::DESCRIPTION }}
{{ \App\Support\Services::MISSION }}
Nos services : {{ implode(', ', array_keys(\App\Support\Services::liens())) }}. {{ route('services') }}

© {{ date('Y') }} CotaTrans
        </x-mail::footer>
    </x-slot:footer>
</x-mail::layout>

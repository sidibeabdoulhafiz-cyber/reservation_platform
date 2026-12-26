@props(['fete' => false])
@php
    $waNum = preg_replace('/\D/', '', (string) \App\Models\Setting::get('whatsapp_numero'));
    $reseaux = collect(\App\Filament\Pages\Settings::RESEAUX)
        ->mapWithKeys(fn ($nom, $cle) => [$nom => \App\Models\Setting::get($cle)])
        ->filter()
        ->reject(fn ($u, $nom) => str_starts_with($nom, 'WhatsApp'));
@endphp
<x-mail::layout>
{{-- En-tête --}}
<x-slot:header>
<x-mail::header :url="config('app.url')" :banniere="$fete ? \App\Support\Fetes::banniereMail() : null">
CotaTrans
</x-mail::header>
</x-slot:header>

{{-- Contenu --}}
{!! $slot !!}

{{-- Sous-texte --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Pied de page --}}
<x-slot:footer>
<x-mail::footer>
<span style="display:block;font-size:14px;font-weight:700;color:#0C4173;">Restez informé de vos trajets</span>
<span style="display:block;margin:2px 0 12px;">Horaires, changements et nouveautés sur notre chaîne WhatsApp.</span>
<a href="{{ \App\Support\Services::chaine() }}" target="_blank" rel="noopener" style="display:inline-block;padding:12px 20px;border:1.5px solid #25D366;border-radius:10px;background:#25D366;color:#052E1A;font-size:14px;font-weight:700;text-decoration:none;">Suivre la chaîne WhatsApp</a>

**CotaTrans** · {{ \App\Support\Services::DESCRIPTION }}<br>
{{ \App\Support\Services::MISSION }}

@foreach (\App\Support\Services::liens() as $nom => $lien)<a class="lien" href="{{ $lien }}">{{ $nom }}</a> @endforeach


@if (strlen($waNum) >= 8)
<a class="lien" href="https://wa.me/{{ $waNum }}">Nous écrire sur WhatsApp</a>
@endif
<a class="lien" href="{{ url('/contact') }}">Nous contacter</a> <a class="lien" href="{{ url('/mes-reservations') }}">Mes réservations</a><br>
@if ($reseaux->isNotEmpty())
@foreach ($reseaux as $nom => $lien)<a class="lien" href="{{ $lien }}">{{ $nom }}</a> @endforeach<br>
@endif
<span style="font-size:12px;color:#64748b;">Vous recevez cet e-mail car vous utilisez CotaTrans ou nous avez contactés.</span>
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>

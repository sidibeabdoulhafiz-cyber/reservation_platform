@php
    $evt = $billet->depart?->evenement ?? $billet->typeBillet?->evenement;
    $arret = $billet->depart?->tarifs->firstWhere('zone_id', $reservation->zone_id);
    $pdf = $billet->lienPublic('billet.pdf');
@endphp
<x-layouts.site :title="'Billet de '.($billet->nom_passager ?: 'passager').($evt ? ' · '.$evt->titre : '')" :noindex="true"
    :description="'Billet QR personnel pour '.($evt?->titre ?? 'votre trajet').', avec CotaTrans.'">
    <div class="narrow">
        <header class="page-head"><div>
            <p class="kicker" style="margin:0 0 4px">Billet personnel</p>
            <h1>{{ $billet->nom_passager ?: 'Passager' }}</h1>
        </div></header>

        @if ($valable)
            <p class="hint" style="margin-top:-12px">Présentez ce QR code {{ $billet->depart ? 'à l’agent avant de monter' : 'à l’entrée' }}. Gardez-le pour vous : il ne passe qu’une fois.</p>
            <x-billet :billet="$billet" :reservation="$reservation" />
            <div class="actions noprint">
                <a class="btn" href="{{ $pdf }}&amp;dl=1"><x-ico name="download" size="18" /> Enregistrer le PDF</a>
                @if ($billet->depart)
                    <a class="btn btn-ghost" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query={{ rawurlencode(trim(($arret?->point_rdv ?: $reservation->zone?->nom).', Abidjan')) }}"><x-ico name="navigation" size="18" /> Itinéraire vers l’arrêt</a>
                @endif
            </div>
        @else
            <section class="panel" style="text-align:center">
                <h2 style="font-size:1.2rem">Ce billet n’est plus valable</h2>
                <p style="margin:0">Il a été annulé, ou la réservation n’est pas confirmée. Contactez la personne qui vous l’a envoyé.</p>
            </section>
        @endif
    </div>
</x-layouts.site>

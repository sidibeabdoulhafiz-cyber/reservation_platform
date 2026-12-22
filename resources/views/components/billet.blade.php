@props(['billet', 'reservation' => null, 'rang' => null])

@php
    $reservation ??= $billet->reservation;
    $evt = $billet->depart?->evenement ?? $billet->typeBillet?->evenement;
    $arret = $billet->depart ? $billet->depart->tarifs->firstWhere('zone_id', $reservation?->zone_id) : null;
    $statut = $billet->statut;
@endphp

<article {{ $attributes->merge(['class' => 'billet-card']) }}>
    <div class="ticket">
        <div class="top">
            <div class="tag">{{ $billet->depart ? 'CotaTrans · Aller-retour' : 'CotaTrans · Entrée' }}</div>
            <div class="zone">{{ $evt?->titre ?? 'Billet' }}</div>
            <div class="who"><b class="quand">{{ $evt?->surPlusieursJours() ? ucfirst((string) $billet->dateVoyage()) : $evt?->debut_at?->locale('fr')->translatedFormat('l j F · H\hi') }}</b> · {{ $evt?->lieu }}</div>
        </div>
        <div class="perf"></div>
        <div class="bot billet-body">
            <div class="qr-box">
                <div class="qr-svg" @if ($statut !== \App\Enums\BilletStatus::Valide) style="opacity:.25" @endif>{!! \App\Support\QrCode::svg($billet->numero, 220) !!}</div>
                <div class="mono num">{{ $billet->numero }}</div>
                @if ($statut !== \App\Enums\BilletStatus::Valide)
                    <span class="stamp">{{ $statut->getLabel() }}</span>
                @endif
            </div>
            <dl class="infos">
                @if ($reservation?->aEncaisser())
                    <div class="a-payer"><dt>À payer à la montée</dt><dd>{{ number_format((int) $reservation->montant, 0, ',', ' ') }} FCFA{{ $reservation->quantite > 1 ? ' pour les '.$reservation->quantite.' places' : '' }}</dd></div>
                @endif
                @if ($evt?->surPlusieursJours())
                    <div class="votre-jour"><dt>Date choisie</dt><dd>{{ ucfirst((string) $billet->dateVoyage()) }}</dd></div>
                @endif
                <div><dt>Passager</dt><dd>{{ $billet->nom_passager ?: 'Passager' }}</dd></div>
                @if ($billet->depart)
                    <div class="legs" aria-label="Contrôles">
                        <span @class(['leg', 'done' => $billet->aller_scanne_at])>@if ($billet->aller_scanne_at)<x-ico name="check" size="14" />@endif Aller{{ $billet->aller_scanne_at ? ' · '.$billet->aller_scanne_at->format('H\hi') : '' }}</span>
                        <span @class(['leg', 'done' => $billet->retour_scanne_at])>@if ($billet->retour_scanne_at)<x-ico name="check" size="14" />@endif Retour{{ $billet->retour_scanne_at ? ' · '.$billet->retour_scanne_at->format('H\hi') : '' }}</span>
                    </div>
                @endif
                @if ($billet->depart)
                    <div><dt>Montée</dt><dd>{{ $reservation?->zone?->nom ?? '—' }}@if ($arret?->heure()) · {{ $arret->heure() }}@endif</dd></div>
                    @if ($arret?->point_rdv)
                        <div><dt>Point de RDV</dt><dd>{{ $arret->point_rdv }}</dd></div>
                    @endif
                    <div><dt>Départ</dt><dd>{{ $billet->depart->nom }} · {{ $billet->depart->depart_at->locale('fr')->translatedFormat('D j M · H\hi') }}</dd></div>
                    @if ($billet->depart->retourTexte())
                        <div><dt>Retour</dt><dd>{{ $billet->depart->retourTexte('D j M · H\hi') }}</dd></div>
                    @endif
                    @if ($billet->siege)
                        <div><dt>Siège</dt><dd>{{ $billet->siege }}</dd></div>
                    @endif
                @endif
                @if ($billet->typeBillet)
                    <div><dt>Catégorie</dt><dd>{{ $billet->typeBillet->nom }}</dd></div>
                    @if ($billet->typeBillet->libelleValidite() && ! $evt?->surPlusieursJours())<div><dt>Valable</dt><dd><b>{{ ucfirst($billet->typeBillet->libelleValidite()) }}</b></dd></div>@endif
                @endif
            </dl>
        </div>
    </div>
    @if ($rang)
        <p class="billet-rang">{{ $rang }}</p>
    @endif
</article>

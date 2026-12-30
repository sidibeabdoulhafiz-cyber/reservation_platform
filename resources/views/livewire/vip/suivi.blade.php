<div class="narrow vip-suivi">
    @php
        $v = $this->vip;
        $s = $v->statut;
        $rang = match ($s) {
            \App\Enums\StatutVip::Demande, \App\Enums\StatutVip::AttenteConfirmation, \App\Enums\StatutVip::DevisEnvoye => 1,
            \App\Enums\StatutVip::AttentePaiement => 2,
            \App\Enums\StatutVip::Confirmee => 3,
            \App\Enums\StatutVip::VehiculeAffecte => 4,
            \App\Enums\StatutVip::Terminee => 5,
            default => 0,
        };
        $paye = $v->montantPaye();
        $reste = $v->resteAPayer();
        $enCours = $v->paiements->first(fn ($p) => in_array($p->statut, [\App\Enums\ReservationStatus::APayer, \App\Enums\ReservationStatus::EnVerification], true));
        $acompte = $v->montantAcompte();
        $f = fn (int $x) => number_format($x, 0, ',', ' ');
    @endphp

    <a href="{{ route('reservations.index') }}" class="back noprint"><x-ico name="arrow-left" size="18" /> Mes réservations</a>

    @if ($rang > 0)
        <ol class="progress noprint" aria-label="Avancement">
            @foreach (['Demande', 'Paiement', 'Confirmée', 'Véhicule', 'Terminée'] as $i => $lib)
                <li @class(['done' => $rang > $i + 1, 'on' => $rang === $i + 1])>{{ $lib }}</li>
            @endforeach
        </ol>
    @endif

    <header class="vip-tete">
        <span class="vip-badge"><x-ico name="crown" size="14" /> Transport privé</span>
        <h1>
            @switch($s)
                @case(\App\Enums\StatutVip::Demande) Demande reçue @break
                @case(\App\Enums\StatutVip::AttenteConfirmation) Nous vérifions la disponibilité @break
                @case(\App\Enums\StatutVip::DevisEnvoye) Votre devis est prêt @break
                @case(\App\Enums\StatutVip::AttentePaiement) Réglez pour confirmer votre véhicule @break
                @case(\App\Enums\StatutVip::Confirmee) C’est confirmé ! @break
                @case(\App\Enums\StatutVip::VehiculeAffecte) Votre véhicule est prêt @break
                @case(\App\Enums\StatutVip::Terminee) Bon retour ! @break
                @default Réservation annulée
            @endswitch
        </h1>
        <p class="hint" style="margin:0">
            @switch($s)
                @case(\App\Enums\StatutVip::Demande) Notre équipe prépare un devis et vous répond rapidement (e-mail et alerte). @break
                @case(\App\Enums\StatutVip::AttenteConfirmation) Nous confirmons le véhicule et le tarif, puis vous pourrez payer. @break
                @case(\App\Enums\StatutVip::DevisEnvoye) Acceptez la proposition ci-dessous pour réserver. @break
                @case(\App\Enums\StatutVip::AttentePaiement) Le véhicule vous est réservé dès le paiement reçu. @break
                @case(\App\Enums\StatutVip::Confirmee) Nous affectons votre véhicule et votre chauffeur ; vous serez prévenu. @break
                @case(\App\Enums\StatutVip::VehiculeAffecte) Votre chauffeur vous attend à l’heure prévue. @break
                @case(\App\Enums\StatutVip::Terminee) Merci d’avoir voyagé avec CotaTrans. @break
                @default {{ $v->motif_annulation ?: 'Cette réservation n’est plus active.' }}
            @endswitch
        </p>
    </header>

    @error('vip') <div class="alert alert-err" role="alert"><x-ico name="alert" /> {{ $message }}</div> @enderror

    <section class="panel vip-carte">
        <div class="rhead">
            <div>
                <div class="mono muted">{{ $v->ref }}</div>
                <h2 style="margin:2px 0 0">{{ $v->categorie?->nom ?? 'Transport privé' }} · {{ $v->nb_personnes }} pers.</h2>
            </div>
            <span class="badge vip-statut-{{ $s->value }}">{{ $s->getLabel() }}</span>
        </div>
        <ol class="vip-route">
            <li><span class="pt"></span><div><small>{{ $v->depart_at->locale('fr')->translatedFormat('D j M · H\hi') }}</small><b>{{ $v->commune_depart }}</b>@if ($v->adresse_depart)<small>{{ $v->adresse_depart }}</small>@endif</div></li>
            <li><span class="pt fin"></span><div><small>{{ $v->evenement?->titre ?? 'Destination' }}</small><b>{{ $v->destination }}</b></div></li>
            @if ($v->aller_retour)
                <li><span class="pt ret"></span><div><small>Retour{{ $v->retour_at ? ' · '.$v->retour_at->locale('fr')->translatedFormat('D j M · H\hi') : '' }}</small><b>{{ $v->commune_depart }}</b></div></li>
            @endif
        </ol>
        @if ($v->vehicule)
            <div class="vip-chauffeur">
                <span class="vip-avatar">@if ($v->conducteur?->photoUrl())<img src="{{ $v->conducteur->photoUrl() }}" alt="">@else<x-ico name="user" size="22" />@endif</span>
                <div>
                    <b>{{ $v->conducteur?->name ?? 'Chauffeur à confirmer' }}</b>
                    <small>{{ $v->vehicule->nom }}{{ $v->vehicule->marque_modele ? ' · '.$v->vehicule->marque_modele : '' }}{{ $v->vehicule->immatriculation ? ' · '.$v->vehicule->immatriculation : '' }}</small>
                </div>
                @if ($v->conducteur?->tel)
                    <a class="vip-appel" href="tel:{{ $v->conducteur->tel }}" aria-label="Appeler le chauffeur"><x-ico name="phone" size="20" /></a>
                @endif
            </div>
        @endif
        <div class="vip-montants">
            <div><span>Tarif</span><b>{{ $v->prix_final ? $f($v->prix_final).' F' : ($v->prix_estime ? '≈ '.$f($v->prix_estime).' F' : 'Sur devis') }}</b></div>
            @if ($paye > 0)
                <div><span>Déjà payé</span><b style="color:var(--ok)">{{ $f($paye) }} F</b></div>
                <div><span>Reste à payer</span><b>{{ $f($reste) }} F</b></div>
            @endif
        </div>
        @if ($v->message_client)
            <p class="vip-message"><x-ico name="chat" size="16" /> {{ $v->message_client }}</p>
        @endif
    </section>

    @if ($s === \App\Enums\StatutVip::DevisEnvoye)
        <button type="button" class="cta" wire:click="accepterDevis" wire:confirm="Accepter ce devis de {{ $f((int) $v->prix_final) }} FCFA ?" wire:loading.attr="disabled">Accepter le devis de {{ $f((int) $v->prix_final) }} FCFA</button>
    @endif

    @if ($v->peutPayer())
        <section class="panel vip-payer">
            @if ($enCours)
                <p class="hint" style="margin:0 0 10px">Paiement de {{ $f((int) $enCours->montant) }} F {{ $enCours->statut === \App\Enums\ReservationStatus::EnVerification ? 'en vérification' : 'commencé' }}.</p>
                <a class="cta" href="{{ route('reservations.show', $enCours) }}">{{ $enCours->statut === \App\Enums\ReservationStatus::EnVerification ? 'Voir le paiement' : 'Reprendre le paiement' }}</a>
            @else
                <button type="button" class="cta" wire:click="payer('total')" wire:loading.attr="disabled">
                    {{ $paye > 0 ? 'Payer le solde' : 'Payer' }} <span class="amt">{{ $f($reste) }} F</span>
                </button>
                @if ($acompte)
                    <button type="button" class="btn btn-ghost vip-acompte" wire:click="payer('acompte')" wire:loading.attr="disabled">
                        Payer seulement l’acompte ({{ \App\Support\TransportVip::acomptePct() }} %) : {{ $f($acompte) }} F
                    </button>
                    <p class="hint" style="margin:8px 0 0">Le solde est à régler au plus tard {{ \App\Support\TransportVip::soldeAvantHeures() }} h avant le départ.</p>
                @endif
            @endif
            <p class="hint" style="margin:10px 0 0"><x-ico name="wallet" size="15" style="vertical-align:-2px" /> Wave, Orange Money, MTN, Moov ou carte, comme pour le car.</p>
        </section>
    @endif

    @if ($v->paiements->isNotEmpty())
        <section class="panel">
            <h3 style="margin-top:0">Paiements</h3>
            <ul class="vip-paiements">
                @foreach ($v->paiements as $p)
                    <li><a href="{{ route('reservations.show', $p) }}">{{ ucfirst($p->nature_paiement ?? 'paiement') }} · {{ $f((int) $p->montant) }} F</a> <span class="badge {{ $p->statut->value }}">{{ $p->statut->getLabel() }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif

    @if (! $s->estFinal() && $paye === 0 && ! $enCours)
        <p class="hint noprint" style="text-align:center">
            Vous avez changé d’avis ?
            <button type="button" class="linklike" wire:click="annuler" wire:confirm="Annuler cette demande de transport privé ?">Annuler la demande</button>
        </p>
    @endif

    <style>
        .vip-suivi .back { display: inline-block; color: var(--muted); text-decoration: none; font-weight: 600; font-size: 14px; margin-bottom: 14px; }
        .vip-suivi .progress { display: flex; list-style: none; padding: 0; margin: 0 0 18px; gap: 4px; }
        .vip-suivi .progress li { flex: 1; text-align: center; font: 600 11px var(--body); text-transform: uppercase; letter-spacing: .04em; color: var(--muted); padding-top: 10px; border-top: 4px solid var(--line); }
        .vip-suivi .progress li.done { color: var(--brand); border-color: var(--brand); }
        .vip-suivi .progress li.on { color: var(--accent-dark); border-color: var(--accent); }
        .vip-tete { margin-bottom: 16px; }
        .vip-tete h1 { margin: 10px 0 4px; }
        .vip-badge { display: inline-flex; align-items: center; gap: 6px; background: linear-gradient(90deg, var(--accent), #ffb37a); color: #fff; font: 700 12px var(--body); text-transform: uppercase; letter-spacing: .06em; border-radius: 99px; padding: 4px 10px; }
        .vip-carte { margin-bottom: 16px; }
        .vip-carte .rhead { display: flex; justify-content: space-between; gap: 12px; align-items: flex-start; margin-bottom: 14px; }
        .vip-route { list-style: none; margin: 0 0 14px; padding: 0 0 0 4px; display: grid; gap: 14px; position: relative; }
        .vip-route li { display: flex; gap: 12px; align-items: flex-start; position: relative; }
        .vip-route li:not(:last-child)::after { content: ''; position: absolute; left: 5px; top: 16px; bottom: -14px; border-left: 2px dotted #c9d1dc; }
        .vip-route .pt { flex: none; width: 12px; height: 12px; border-radius: 50%; background: var(--brand); margin-top: 4px; }
        .vip-route .pt.fin { background: var(--accent); }
        .vip-route .pt.ret { background: var(--accent); }
        .vip-route small { display: block; color: var(--muted); font-size: 13px; }
        .vip-chauffeur { display: flex; align-items: center; gap: 12px; padding: 12px; border-radius: 14px; background: var(--soft); margin-bottom: 14px; }
        .vip-chauffeur small { display: block; color: var(--muted); }
        .vip-avatar { width: 46px; height: 46px; border-radius: 50%; display: grid; place-items: center; background: #fff; overflow: hidden; color: var(--brand); flex: none; }
        .vip-avatar img { width: 100%; height: 100%; object-fit: cover; }
        .vip-appel { margin-left: auto; width: 46px; height: 46px; border-radius: 50%; display: grid; place-items: center; background: var(--accent); color: #fff; }
        .vip-montants { display: grid; gap: 6px; border-top: 1px solid var(--line); padding-top: 12px; }
        .vip-montants div { display: flex; justify-content: space-between; }
        .vip-montants span { color: var(--muted); }
        .vip-message { background: var(--accent-soft); border: 1px solid #fcd3b5; border-radius: 12px; padding: 10px 12px; margin: 12px 0 0; }
        .vip-payer { margin-bottom: 16px; }
        .vip-acompte { width: 100%; margin-top: 10px; justify-content: center; }
        .vip-paiements { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
        .vip-paiements li { display: flex; justify-content: space-between; gap: 8px; align-items: center; }
    </style>
</div>

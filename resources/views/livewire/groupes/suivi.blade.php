<div class="narrow vip-suivi">
    @php
        $g = $this->groupe;
        $s = $g->statut;
        $E = \App\Enums\StatutVoyageGroupe::class;
        $rang = match ($s) {
            $E::Demande => 1,
            $E::DevisEnvoye => 2,
            $E::AttentePaiement => 3,
            $E::Confirme => 4,
            $E::Termine => 5,
            default => 0,
        };
        $paye = $g->montantPaye();
        $reste = $g->resteAPayer();
        $enCours = $g->paiements->first(fn ($p) => in_array($p->statut, [\App\Enums\ReservationStatus::APayer, \App\Enums\ReservationStatus::EnVerification], true));
        $acompte = $g->montantAcompte();
        $f = fn (int $x) => number_format($x, 0, ',', ' ');
        $proprietaire = auth()->check() && (! $g->user_id || $g->user_id === auth()->id() || auth()->user()->estAdmin());
    @endphp

    @auth
        <a href="{{ route('reservations.index') }}" class="back noprint"><x-ico name="arrow-left" size="18" /> Mes réservations</a>
    @endauth

    @if (session('succes'))
        <div class="alert alert-ok" role="status"><x-ico name="check-circle" /> {{ session('succes') }}</div>
    @endif

    @if ($rang > 0)
        <ol class="progress noprint" aria-label="Avancement">
            @foreach (['Demande', 'Devis', 'Paiement', 'Confirmé', 'Terminé'] as $i => $lib)
                <li @class(['done' => $rang > $i + 1, 'on' => $rang === $i + 1])>{{ $lib }}</li>
            @endforeach
        </ol>
    @endif

    <header class="vip-tete">
        <span class="vip-badge"><x-ico name="users" size="14" /> Voyage de groupe</span>
        <h1>
            @switch($s)
                @case($E::Demande) Demande reçue, devis en préparation @break
                @case($E::DevisEnvoye) Votre devis est prêt @break
                @case($E::AttentePaiement) Réglez pour confirmer votre voyage @break
                @case($E::Confirme) C’est confirmé ! @break
                @case($E::Termine) Bon retour ! @break
                @default Voyage annulé
            @endswitch
        </h1>
        <p class="hint" style="margin:0">
            @switch($s)
                @case($E::Demande) Notre équipe étudie votre trajet et vous envoie un devis rapidement (e-mail et cette page). @break
                @case($E::DevisEnvoye) Acceptez la proposition ci-dessous pour réserver vos véhicules. @break
                @case($E::AttentePaiement) Vos véhicules sont réservés dès le paiement reçu. @break
                @case($E::Confirme) Nous vous communiquons les véhicules et les chauffeurs avant le départ. @break
                @case($E::Termine) Merci d’avoir voyagé avec CotaTrans. @break
                @default {{ $g->motif_annulation ?: 'Ce voyage n’est plus actif.' }}
            @endswitch
        </p>
    </header>

    @error('groupe') <div class="alert alert-err" role="alert"><x-ico name="alert" /> {{ $message }}</div> @enderror

    <section class="panel vip-carte">
        <div class="rhead">
            <div>
                <div class="mono muted">{{ $g->ref }}</div>
                <h2 style="margin:2px 0 0">{{ $g->nb_personnes }} personnes{{ $g->nb_vehicules ? ' · '.$g->nb_vehicules.' véhicule'.($g->nb_vehicules > 1 ? 's' : '') : '' }}</h2>
                @if ($g->organisation)<div class="hint" style="margin:0">{{ $g->organisation }}</div>@endif
            </div>
            <span class="badge">{{ $s->getLabel() }}</span>
        </div>
        <ol class="vip-route">
            <li><span class="pt"></span><div><small>Aller · {{ $g->aller_at->locale('fr')->translatedFormat('D j M Y · H\hi') }}</small><b>{{ $g->ville_depart }}</b>@if ($g->lieu_depart)<small>{{ $g->lieu_depart }}</small>@endif</div></li>
            <li><span class="pt fin"></span><div><small>Destination</small><b>{{ $g->ville_arrivee }}</b>@if ($g->lieu_arrivee)<small>{{ $g->lieu_arrivee }}</small>@endif</div></li>
            @if ($g->aller_retour)
                <li><span class="pt ret"></span><div><small>Retour{{ $g->retour_at ? ' · '.$g->retour_at->locale('fr')->translatedFormat('D j M Y · H\hi') : '' }}</small><b>{{ $g->ville_depart }}</b></div></li>
            @endif
        </ol>
        @foreach ($g->affectations as $a)
            <div class="vip-chauffeur">
                <span class="vip-avatar">@if ($a->conducteur?->photoUrl())<img src="{{ $a->conducteur->photoUrl() }}" alt="">@else<x-ico name="bus" size="22" />@endif</span>
                <div>
                    <b>{{ $a->conducteur?->name ?? 'Chauffeur à confirmer' }}</b>
                    <small>{{ $a->vehicule?->nom ?? 'Véhicule à confirmer' }}{{ $a->vehicule?->capacite ? ' · '.$a->vehicule->capacite.' places' : '' }}{{ $a->vehicule?->immatriculation ? ' · '.$a->vehicule->immatriculation : '' }}{{ $a->note ? ' · '.$a->note : '' }}</small>
                </div>
                @if ($a->conducteur?->tel && $s === $E::Confirme)
                    <a class="vip-appel" href="tel:{{ $a->conducteur->tel }}" aria-label="Appeler le chauffeur"><x-ico name="phone" size="20" /></a>
                @endif
            </div>
        @endforeach
        <div class="vip-montants">
            <div><span>Tarif</span><b>{{ $g->prix_final ? $f($g->prix_final).' F' : 'Devis en préparation' }}</b></div>
            @if ($paye > 0)
                <div><span>Déjà payé</span><b style="color:var(--ok)">{{ $f($paye) }} F</b></div>
                <div><span>Reste à payer</span><b>{{ $f($reste) }} F</b></div>
            @endif
        </div>
        @if ($g->message_client)
            <p class="vip-message"><x-ico name="chat" size="16" /> {{ $g->message_client }}</p>
        @endif
    </section>

    @if ($s === $E::DevisEnvoye)
        <button type="button" class="cta" wire:click="accepterDevis" wire:confirm="Accepter ce devis de {{ $f((int) $g->prix_final) }} FCFA ?" wire:loading.attr="disabled">Accepter le devis de {{ $f((int) $g->prix_final) }} FCFA</button>
        <p class="hint" style="text-align:center">Une question sur le devis ? Appelez-nous ou écrivez-nous sur WhatsApp en indiquant la référence {{ $g->ref }}.</p>
    @endif

    @if ($g->peutPayer())
        <section class="panel vip-payer">
            @if ($enCours && $proprietaire)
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
                @endif
                @guest
                    <p class="hint" style="margin:8px 0 0">Pour payer en ligne, connectez-vous ou créez un compte gratuit : vous revenez ensuite sur cette page.</p>
                @endguest
            @endif
            <p class="hint" style="margin:10px 0 0"><x-ico name="wallet" size="15" style="vertical-align:-2px" /> Wave, Orange Money, MTN, Moov ou carte. Virement possible pour les entreprises et associations : contactez-nous.</p>
        </section>
    @endif

    @if ($proprietaire && $g->paiements->isNotEmpty())
        <section class="panel">
            <h3 style="margin-top:0">Paiements</h3>
            <ul class="vip-paiements">
                @foreach ($g->paiements as $p)
                    <li><a href="{{ route('reservations.show', $p) }}">{{ ucfirst($p->nature_paiement ?? 'paiement') }} · {{ $f((int) $p->montant) }} F</a> <span class="badge {{ $p->statut->value }}">{{ $p->statut->getLabel() }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif

    <p class="hint noprint" style="text-align:center"><x-ico name="lock" size="14" style="vertical-align:-2px" /> Gardez le lien de cette page : il vous permet de suivre votre demande. Ne le partagez qu’avec les organisateurs du voyage.</p>

    @if (! $s->estFinal() && $s !== $E::Confirme && $paye === 0 && ! $enCours)
        <p class="hint noprint" style="text-align:center">
            Vous avez changé d’avis ?
            <button type="button" class="linklike" wire:click="annuler" wire:confirm="Annuler cette demande de voyage de groupe ?">Annuler la demande</button>
        </p>
    @endif

    @include('livewire.groupes.partials.suivi-styles')
</div>

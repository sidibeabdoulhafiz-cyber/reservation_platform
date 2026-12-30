<div class="narrow vip-suivi">
    @php
        $t = $this->dossier;
        $s = $t->statut;
        $E = \App\Enums\StatutTransportRegulier::class;
        $rang = match ($s) {
            $E::Demande => 1,
            $E::DevisEnvoye => 2,
            $E::Accepte => 3,
            $E::EnCours => 4,
            $E::Termine => 5,
            default => 0,
        };
        $f = fn (int $x) => number_format($x, 0, ',', ' ');
    @endphp

    @auth
        <a href="{{ route('reservations.index') }}" class="back noprint"><x-ico name="arrow-left" size="18" /> Mes réservations</a>
    @endauth

    @if (session('succes'))
        <div class="alert alert-ok" role="status"><x-ico name="check-circle" /> {{ session('succes') }}</div>
    @endif

    @if ($rang > 0)
        <ol class="progress noprint" aria-label="Avancement">
            @foreach (['Demande', 'Devis', 'Accepté', 'En cours', 'Terminé'] as $i => $lib)
                <li @class(['done' => $rang > $i + 1, 'on' => $rang === $i + 1])>{{ $lib }}</li>
            @endforeach
        </ol>
    @endif

    <header class="vip-tete">
        <span class="vip-badge"><x-ico name="bus" size="14" /> Transport régulier</span>
        <h1>
            @switch($s)
                @case($E::Demande) Demande reçue, devis en préparation @break
                @case($E::DevisEnvoye) Votre devis est prêt @break
                @case($E::Accepte) Devis accepté, contrat en préparation @break
                @case($E::EnCours) Votre transport est en place @break
                @case($E::Termine) Contrat terminé @break
                @default Demande annulée
            @endswitch
        </h1>
        <p class="hint" style="margin:0">
            @switch($s)
                @case($E::Demande) Notre équipe étudie les circuits et vous envoie un devis (e-mail et cette page). @break
                @case($E::DevisEnvoye) Acceptez la proposition ci-dessous ; nous préparons ensuite le contrat avec vous. @break
                @case($E::Accepte) Nous vous contactons pour la signature du contrat et la date de démarrage. @break
                @case($E::EnCours) Retrouvez ci-dessous les véhicules et chauffeurs affectés. @break
                @case($E::Termine) Merci de votre confiance. @break
                @default {{ $t->motif_annulation ?: 'Cette demande n’est plus active.' }}
            @endswitch
        </p>
    </header>

    @error('regulier') <div class="alert alert-err" role="alert"><x-ico name="alert" /> {{ $message }}</div> @enderror

    <section class="panel vip-carte">
        <div class="rhead">
            <div>
                <div class="mono muted">{{ $t->ref }}</div>
                <h2 style="margin:2px 0 0">{{ $t->etablissement }}</h2>
                <div class="hint" style="margin:0">{{ $t->libelleType() }} · {{ $t->commune_etablissement }}</div>
            </div>
            <span class="badge">{{ $s->getLabel() }}</span>
        </div>
        <ul class="vip-paiements" style="margin-bottom:14px">
            <li><span class="muted">Personnes</span><b>{{ $t->effectif }}</b></li>
            <li><span class="muted">Trajets</span><b>{{ $t->libelleService() }}</b></li>
            @if ($t->heure_arrivee)<li><span class="muted">Arrivée le matin</span><b>{{ $t->heure_arrivee }}</b></li>@endif
            @if ($t->heure_depart)<li><span class="muted">Départ le soir</span><b>{{ $t->heure_depart }}</b></li>@endif
            <li><span class="muted">Jours</span><b>{{ ucfirst($t->libelleJours()) }}</b></li>
            <li><span class="muted">Période</span><b>{{ ucfirst($t->libellePeriode()) }}</b></li>
            <li><span class="muted">Ramassage</span><b style="text-align:right">{{ implode(', ', (array) $t->zones) }}</b></li>
        </ul>
        @foreach ($t->affectations as $a)
            <div class="vip-chauffeur">
                <span class="vip-avatar">@if ($a->conducteur?->photoUrl())<img src="{{ $a->conducteur->photoUrl() }}" alt="">@else<x-ico name="bus" size="22" />@endif</span>
                <div>
                    <b>{{ $a->note ?: ($a->conducteur?->name ?? 'Circuit') }}</b>
                    <small>{{ $a->vehicule?->nom ?? 'Véhicule à confirmer' }}{{ $a->vehicule?->capacite ? ' · '.$a->vehicule->capacite.' places' : '' }}{{ $a->conducteur ? ' · '.$a->conducteur->name : '' }}</small>
                </div>
                @if ($a->conducteur?->tel && $s === $E::EnCours)
                    <a class="vip-appel" href="tel:{{ $a->conducteur->tel }}" aria-label="Appeler le chauffeur"><x-ico name="phone" size="20" /></a>
                @endif
            </div>
        @endforeach
        <div class="vip-montants">
            <div><span>Tarif</span><b>{{ $t->prix_mensuel ? $f($t->prix_mensuel).' F / mois' : 'Devis en préparation' }}</b></div>
            @if ($t->nb_vehicules)
                <div><span>Véhicules</span><b>{{ $t->nb_vehicules }}</b></div>
            @endif
        </div>
        @if ($t->message_client)
            <p class="vip-message"><x-ico name="chat" size="16" /> {{ $t->message_client }}</p>
        @endif
    </section>

    @if ($s === $E::DevisEnvoye)
        <button type="button" class="cta" wire:click="accepterDevis" wire:confirm="Accepter ce devis de {{ $f((int) $t->prix_mensuel) }} FCFA par mois ?" wire:loading.attr="disabled">Accepter le devis de {{ $f((int) $t->prix_mensuel) }} FCFA par mois</button>
        <p class="hint" style="text-align:center">Le contrat et la facturation mensuelle sont établis ensuite avec vous. Une question ? Indiquez la référence {{ $t->ref }}.</p>
    @endif

    <p class="hint noprint" style="text-align:center"><x-ico name="lock" size="14" style="vertical-align:-2px" /> Gardez le lien de cette page : il vous permet de suivre votre demande.</p>

    @if (in_array($s, [$E::Demande, $E::DevisEnvoye, $E::Accepte], true))
        <p class="hint noprint" style="text-align:center">
            Vous avez changé d’avis ?
            <button type="button" class="linklike" wire:click="annuler" wire:confirm="Annuler cette demande de transport régulier ?">Annuler la demande</button>
        </p>
    @endif

    @include('livewire.groupes.partials.suivi-styles')
</div>

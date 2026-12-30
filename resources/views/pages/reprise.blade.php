<x-layouts.site title="Confirmer mon voyage" :noindex="true">
    <div class="narrow">
        <section class="panel" style="margin-top:20px">
            <h1 style="font-size:1.6rem;margin-top:0">{{ match ($etat) {
                'question' => 'Votre voyage est maintenu. Vous venez ?',
                'confirme' => 'C’est confirmé, bon voyage !',
                'refuse' => 'C’est noté, vous serez remboursé',
                'rembourse' => 'Cette réservation a été remboursée',
                'passe' => 'Ce départ est passé',
                default => 'Réservation à vérifier',
            } }}</h1>
            @if (session('reprise_erreur'))<p class="alert" role="alert">{{ session('reprise_erreur') }}</p>@endif

            @if (in_array($etat, ['question', 'confirme'], true))
                <p style="margin:0"><b>{{ $r->depart->evenement?->titre }}</b></p>
                <p style="margin:6px 0 0">Rendez-vous : <b>{{ $rendezVous }}</b></p>
                <p style="margin:6px 0 0">{{ $r->quantite }} place{{ $r->quantite > 1 ? 's' : '' }} · réservation {{ $r->ref }}@if ($r->depart->vehicule) · véhicule : {{ $r->depart->vehicule->nom }}@endif</p>
            @endif

            @if ($etat === 'question')
                <p>Vous n’avez rien à repayer. Vos QR codes seront réactivés dès que vous confirmez.</p>
                <form method="POST" action="{{ $lien }}" style="display:grid;gap:10px;margin-top:18px">
                    @csrf
                    <button type="submit" name="reponse" value="oui" class="btn" style="width:100%">Oui, je viens</button>
                    <button type="submit" name="reponse" value="non" class="btn btn-ghost" style="width:100%">Non, je préfère être remboursé</button>
                </form>
                <p class="hint">Si nous devons vous regrouper dans un autre véhicule, vous serez informé. Votre arrêt ne changera pas.</p>
            @elseif ($etat === 'confirme')
                <p>{{ $r->quantite > 1 ? 'Vos QR codes sont valables. Chaque passager présente le sien' : 'Votre QR code est valable. Présentez-le' }} à la montée dans le car.</p>
                <div style="display:grid;gap:10px;margin-top:18px">
                    @foreach ($r->billets->where('statut', '!=', \App\Enums\BilletStatus::Annule)->values() as $i => $b)
                        <a class="btn" style="width:100%" href="{{ $b->lienPublic() }}">Ouvrir le billet{{ $r->quantite > 1 ? ' '.($i + 1) : '' }}</a>
                    @endforeach
                </div>
            @elseif ($etat === 'refuse')
                <p>Notre équipe vous contacte pour vous rendre {{ number_format((int) $r->montant, 0, ',', ' ') }} FCFA. <b>Vous n’avez rien d’autre à faire.</b></p>
                <details>
                    <summary style="min-height:44px;display:flex;align-items:center;cursor:pointer;text-decoration:underline">J’ai changé d’avis, je veux voyager</summary>
                    <p>Votre place sera réactivée et vous ne serez plus remboursé.</p>
                    <form method="POST" action="{{ $lien }}">@csrf<button type="submit" name="reponse" value="oui" class="btn" style="width:100%">Oui, je viens finalement</button></form>
                </details>
            @else
                <p>Une question ? <a href="{{ route('contact') }}">Contactez-nous</a>.</p>
            @endif
        </section>
    </div>
</x-layouts.site>

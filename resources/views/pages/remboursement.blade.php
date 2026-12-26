<x-layouts.site title="Mon remboursement" :noindex="true">
    <div class="narrow">
        <section class="panel" style="margin-top:20px">
            <h1 style="font-size:1.6rem;margin-top:0">{{ match ($etat) {
                'question' => $r->rembourse_at ? 'Avez-vous bien reçu votre remboursement ?' : 'Avez-vous été remboursé ?',
                'non' => 'C’est noté, notre équipe s’en occupe',
                'recu' => 'Merci, tout est réglé',
                default => 'Rien à confirmer',
            } }}</h1>
            @if ($etat !== 'rien')
                <p style="margin:0"><b>{{ $r->titreAvecDate() ?: 'Votre réservation' }}</b></p>
                <p style="margin:6px 0 0">Réservation {{ $r->ref }} · <b>{{ number_format((int) $r->montant, 0, ',', ' ') }} FCFA</b></p>
                @if ($r->rembourse_at)<p style="margin:6px 0 0">Remboursement noté le {{ $r->rembourse_at->format('d/m/Y') }}{{ $r->rembourse_reference ? ' · référence '.$r->rembourse_reference : '' }}</p>@endif
            @endif

            @if ($etat === 'question')
                <p style="margin:14px 0 0">Regardez l’historique de votre compte mobile money avant de répondre.</p>
                <form method="POST" action="{{ $lien }}" style="display:grid;gap:10px;margin-top:18px">
                    @csrf
                    <button type="submit" name="reponse" value="oui" class="btn" style="width:100%">Oui, j’ai reçu l’argent</button>
                    <button type="submit" name="reponse" value="non" class="btn btn-ghost" style="width:100%">Non, je n’ai rien reçu</button>
                </form>
            @elseif ($etat === 'non')
                <p style="margin:14px 0">Vous nous avez dit ne pas avoir reçu l’argent. Nous vérifions et nous vous contactons. S’il est arrivé entre-temps, dites-le-nous :</p>
                <form method="POST" action="{{ $lien }}">@csrf<button type="submit" name="reponse" value="oui" class="btn" style="width:100%">J’ai reçu l’argent</button></form>
            @elseif ($etat === 'recu')
                <p style="margin:14px 0 0">Votre dossier est clos. Une question ? <a href="{{ route('contact') }}">Contactez-nous</a>.</p>
            @else
                <p>Cette réservation n’attend pas de remboursement. Une question ? <a href="{{ route('contact') }}">Contactez-nous</a>.</p>
            @endif
        </section>
    </div>
</x-layouts.site>

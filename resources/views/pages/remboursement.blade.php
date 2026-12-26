<x-layouts.site title="Mon remboursement" :noindex="true">
    <div class="narrow">
        <section class="panel" style="margin-top:20px">
            <h1 style="font-size:1.6rem;margin-top:0">{{ match ($etat) {
                'question' => $r->peutAvoirContinue() ? 'Remboursé, ou avez-vous continué avec nous ?' : 'Avez-vous été remboursé ?',
                'reste' => $r->remboursement_a_faire ? 'C’est noté, vous continuez avec nous' : 'Merci d’avoir continué avec nous !',
                'non' => 'C’est noté, notre équipe s’en occupe',
                'recu' => 'Merci, tout est réglé',
                default => 'Rien à confirmer',
            } }}</h1>
            @if ($etat !== 'rien')
                <p style="margin:0"><b>{{ $r->titreAvecDate() ?: 'Votre réservation' }}</b></p>
                <p style="margin:6px 0 0">Réservation {{ $r->ref }} · <b>{{ number_format((int) $r->montant, 0, ',', ' ') }} FCFA</b></p>
                @if ($r->rembourse_at && $etat !== 'reste')<p style="margin:6px 0 0">Remboursement noté le {{ $r->rembourse_at->format('d/m/Y') }}{{ $r->rembourse_reference ? ' · référence '.$r->rembourse_reference : '' }}</p>@endif
            @endif

            @if ($etat === 'question')
                <p style="margin:14px 0 0">Avant de dire « rien reçu », regardez l’historique de votre compte mobile money.{{ $r->peutAvoirContinue() ? ' Si vous avez gardé votre voyage, choisissez « J’ai continué avec CotaTrans » : il n’y a alors rien à rembourser.' : '' }}</p>
                <form method="POST" action="{{ $lien }}" style="display:grid;gap:10px;margin-top:18px">
                    @csrf
                    <button type="submit" name="reponse" value="oui" class="btn" style="width:100%">Oui, j’ai reçu l’argent</button>
                    @if ($r->peutAvoirContinue())<button type="submit" name="reponse" value="reste" class="btn btn-ghost" style="width:100%">J’ai continué avec CotaTrans</button>@endif
                    <button type="submit" name="reponse" value="non" class="btn btn-ghost" style="width:100%">Je n’ai rien reçu, j’attends l’argent</button>
                </form>
            @elseif ($etat === 'non')
                <p style="margin:14px 0">Vous nous avez dit ne pas avoir reçu l’argent. Nous vérifions et nous vous contactons. S’il est arrivé entre-temps, dites-le-nous :</p>
                <form method="POST" action="{{ $lien }}">@csrf<button type="submit" name="reponse" value="oui" class="btn" style="width:100%">J’ai reçu l’argent</button></form>
            @elseif ($etat === 'reste')
                <p style="margin:14px 0 0">{{ $r->remboursement_a_faire ? 'Notre équipe vérifie votre place et vous répond. Attendez sa confirmation avant de vous déplacer.' : 'Il n’y a rien à rembourser, votre dossier est à jour.' }} Une erreur ? <a href="{{ route('contact') }}">Contactez-nous</a>.</p>
            @elseif ($etat === 'recu')
                <p style="margin:14px 0 0">Votre dossier est clos. Une question ? <a href="{{ route('contact') }}">Contactez-nous</a>.</p>
            @else
                <p>Cette réservation n’attend pas de remboursement. Une question ? <a href="{{ route('contact') }}">Contactez-nous</a>.</p>
            @endif
        </section>
    </div>
</x-layouts.site>

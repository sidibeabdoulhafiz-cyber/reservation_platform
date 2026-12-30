<x-layouts.site title="Mon remboursement" :noindex="true">
    <div class="narrow">
        <section class="panel" style="margin-top:20px">
            <h1 style="font-size:1.6rem;margin-top:0">{{ match ($etat) {
                'confirmer' => $aConfirmer === 'oui' ? 'L’argent est bien arrivé ?' : 'Vous avez gardé votre voyage ?',
                'question' => $r->peutAvoirContinue() ? 'Remboursé, ou avez-vous continué avec nous ?' : 'Avez-vous été remboursé ?',
                'reste' => $r->remboursement_a_faire ? 'C’est noté, vous continuez avec nous' : 'Merci d’avoir continué avec nous !',
                'non' => 'C’est noté, notre équipe s’en occupe',
                'recu' => $r->peutCorrigerReponse() ? 'Merci, c’est noté' : 'Merci, tout est réglé',
                default => 'Rien à confirmer',
            } }}</h1>
            @if ($etat !== 'rien')
                <p style="margin:0"><b>{{ $r->titreAvecDate() ?: 'Votre réservation' }}</b></p>
                <p style="margin:6px 0 0">Réservation {{ $r->ref }} · <b>{{ number_format((int) $r->montant, 0, ',', ' ') }} FCFA</b></p>
                @if ($r->rembourse_at && $etat !== 'reste')<p style="margin:6px 0 0">Remboursement noté le {{ $r->rembourse_at->format('d/m/Y') }}{{ $r->rembourse_reference ? ' · référence '.$r->rembourse_reference : '' }}</p>@endif
            @endif

            @if ($etat === 'confirmer')
                <p style="margin:14px 0 0">{{ $aConfirmer === 'oui' ? 'Confirmez seulement si vous avez reçu les '.number_format((int) $r->montant, 0, ',', ' ').' FCFA. Rien n’est encore enregistré.' : 'Confirmez seulement si vous avez voyagé, ou allez voyager, avec CotaTrans. Vous ne serez pas remboursé. Rien n’est encore enregistré.' }}</p>
                <form method="POST" action="{{ $lien }}" style="display:grid;gap:10px;margin-top:18px">
                    @csrf
                    <input type="hidden" name="reponse" value="{{ $aConfirmer }}"><input type="hidden" name="confirme" value="1">
                    <button type="submit" class="btn" style="width:100%">{{ $aConfirmer === 'oui' ? 'Oui, je confirme avoir reçu l’argent' : 'Oui, je confirme' }}</button>
                    <a href="{{ $lien }}" class="btn btn-ghost" style="width:100%">Non, revenir aux choix</a>
                </form>
            @elseif ($etat === 'question')
                <p style="margin:14px 0 0">Avant de dire « rien reçu », regardez l’historique de votre compte mobile money.{{ $r->peutAvoirContinue() ? ' Si vous avez gardé votre voyage, choisissez « J’ai continué avec CotaTrans » : il n’y a alors rien à rembourser.' : '' }}</p>
                <form method="POST" action="{{ $lien }}" style="display:grid;gap:10px;margin-top:18px">
                    @csrf
                    <button type="submit" name="reponse" value="oui" class="btn" style="width:100%">Oui, j’ai reçu l’argent</button>
                    @if ($r->peutAvoirContinue())<button type="submit" name="reponse" value="reste" class="btn btn-ghost" style="width:100%">J’ai continué avec CotaTrans</button>@endif
                    <button type="submit" name="reponse" value="non" class="btn btn-ghost" style="width:100%">Je n’ai rien reçu, j’attends l’argent</button>
                </form>
            @elseif ($etat === 'non')
                <p style="margin:14px 0"><b>Vous attendez toujours votre argent : c’est bien enregistré.</b> Vous n’avez rien d’autre à faire, notre équipe vous contacte.</p>
                <p style="margin:0 0 14px">Touchez le bouton ci-dessous seulement si l’argent est arrivé depuis.</p>
                <form method="POST" action="{{ $lien }}">@csrf<button type="submit" name="reponse" value="oui" class="btn btn-ghost" style="width:100%">L’argent est arrivé depuis</button></form>
                <p style="margin:14px 0 0">Besoin d’aide ? <a href="{{ route('contact') }}">Contactez-nous</a>.</p>
            @elseif ($etat === 'reste')
                <p style="margin:14px 0 0">{{ $r->remboursement_a_faire ? 'Notre équipe vérifie votre place et vous répond. Attendez sa confirmation avant de vous déplacer.' : 'Il n’y a rien à rembourser, votre dossier est à jour.' }} Une erreur ? <a href="{{ route('contact') }}">Contactez-nous</a>.</p>
                @if ($r->remboursementAConfirmer())
                    <form method="POST" action="{{ $lien }}" style="margin-top:14px">@csrf<button type="submit" name="reponse" value="non" class="btn btn-ghost" style="width:100%">Je me suis trompé, j’attends l’argent</button></form>
                @endif
            @elseif ($etat === 'recu')
                <p style="margin:14px 0 0">{{ $r->peutCorrigerReponse() ? 'Vous nous avez dit avoir reçu l’argent.' : 'Votre dossier est clos.' }} Une question ? <a href="{{ route('contact') }}">Contactez-nous</a>.</p>
                @if ($r->peutCorrigerReponse())
                    <form method="POST" action="{{ $lien }}" style="margin-top:14px">@csrf<button type="submit" name="reponse" value="non" class="btn btn-ghost" style="width:100%">Je me suis trompé, je n’ai rien reçu</button></form>
                @endif
            @else
                <p>Cette réservation n’attend pas de remboursement. Une question ? <a href="{{ route('contact') }}">Contactez-nous</a>.</p>
            @endif
        </section>
    </div>
</x-layouts.site>

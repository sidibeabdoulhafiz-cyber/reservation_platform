<div class="narrow suivi">
    @php
        $r = $this->reservation;
        $etape = $this->etape;
        $evt = $r->depart?->evenement ?? $r->typeBillet?->evenement;
        $ordre = ['payer' => 1, 'jourj' => 1, 'attendre' => 2, 'billets' => 3, 'close' => 0];
        $pos = $ordre[$etape];
        // Paiement d'un transport sur devis (privé ou voyage de groupe) : ni billet QR ni place de car.
        $estVip = $r->estPaiementDeDossier();
        $estGroupe = $r->type === \App\Enums\ReservationType::Groupe;
        $nomDossier = $estGroupe ? 'voyage de groupe' : 'transport privé';
        $lienDossier = $r->lienDossier();
        $choixJourJ = $etape === 'payer' && \App\Support\PaiementJourJ::refus($r) === null;
        $montantTxt = number_format($r->montant, 0, ',', ' ').' FCFA';
    @endphp

    <a href="{{ route('reservations.index') }}" class="back noprint"><x-ico name="arrow-left" size="18" /> Mes réservations</a>
    @php
        $autresEnCours = auth()->user()->reservations()->where('id', '!=', $r->id)
            ->whereIn('statut', [\App\Enums\ReservationStatus::APayer->value, \App\Enums\ReservationStatus::EnVerification->value])->count();
    @endphp
    @if ($autresEnCours > 0)
        <a href="{{ route('reservations.index') }}" class="alert noprint" style="display:block;margin:8px 0">
            <x-ico name="ticket" size="16" /> Vous avez {{ $autresEnCours }} autre{{ $autresEnCours > 1 ? 's' : '' }} réservation{{ $autresEnCours > 1 ? 's' : '' }} en cours : les voir
        </a>
    @endif

    @if ($r->remboursement_a_faire && ! $r->rembourse_at && (int) $r->user_id === (int) auth()->id())
        <section class="panel noprint" style="margin-bottom:20px">
            <h2 style="font-size:1.15rem;margin:0 0 6px">{{ ['non' => 'Vous attendez votre remboursement', 'reste' => 'Vous continuez avec nous'][$r->rembourse_client] ?? 'Remboursement en cours' }}</h2>
            <p style="margin:0 0 12px">@if ($r->rembourse_client === 'reste')Notre équipe vérifie votre place et vous répond. Attendez sa confirmation avant de vous déplacer.@else Vous devez recevoir <b>{{ $montantTxt }}</b>. Dès que l’argent est arrivé, dites-le-nous ici.@endif</p>
            <button type="button" class="btn" data-q-ouvrir>{{ $r->rembourse_client === 'reste' ? 'Changer ma réponse' : 'Répondre' }}</button>
        </section>
    @elseif ($r->rembourse_at)
        <div class="alert" role="status" style="margin:8px 0 20px"><span>Remboursement de <b>{{ $montantTxt }}</b> noté le {{ $r->rembourse_at->format('d/m/Y') }}.{{ $r->rembourse_reference ? ' Référence : '.$r->rembourse_reference.'.' : '' }}</span></div>
        @if ($r->remboursementAConfirmer() && (int) $r->user_id === (int) auth()->id())
            <section class="panel noprint" style="margin-bottom:20px">
                <h2 style="font-size:1.15rem;margin:0 0 6px">{{ $r->reclame() ? 'Vous dites ne pas avoir reçu l’argent' : 'Avez-vous bien reçu l’argent ?' }}</h2>
                <p style="margin:0 0 12px">{{ $r->reclame() ? 'Notre équipe vérifie le virement et vous contacte. Vous n’avez rien d’autre à faire. Répondez de nouveau seulement si l’argent est arrivé depuis.' : 'Regardez l’historique de votre compte mobile money, puis répondez-nous.' }}</p>
                <button type="button" class="btn" data-q-ouvrir>Répondre</button>
            </section>
        @elseif ($r->peutCorrigerReponse() && (int) $r->user_id === (int) auth()->id())
            <p class="noprint" style="margin:-8px 0 20px">Vous nous avez dit avoir reçu l’argent. <a href="{{ $r->lienRemboursement() }}" style="display:inline-block;padding:10px 0">Ce n’est pas exact ? Corriger ma réponse</a></p>
        @endif
    @elseif ((int) $r->user_id === (int) auth()->id() && \App\Support\QuestionAbsence::concerne($r))
        <section class="panel noprint" style="margin-bottom:20px">
            <h2 style="font-size:1.15rem;margin:0 0 6px">Avez-vous voyagé avec nous ?</h2>
            <p style="margin:0 0 12px">Votre QR code n’a pas été scanné. Dites-nous ce qui s’est passé.</p>
            <button type="button" class="btn" data-q-ouvrir>Répondre</button>
        </section>
    @endif

    @if ($etape !== 'close')
        <ol class="progress noprint" aria-label="Avancement">
            <li class="done">Réservé</li>
            <li @class(['on' => $pos === 1, 'done' => $pos > 1])>{{ $etape === 'jourj' ? 'Payer à bord' : 'Paiement' }}</li>
            <li @class(['on' => $pos === 2, 'done' => $pos > 2])>Vérification</li>
            <li @class(['on' => $pos === 3, 'done' => $pos === 3])>{{ $estVip ? 'Confirmé' : 'Billets' }}</li>
        </ol>
    @endif

    <header class="hero noprint">
        @if ($estVip && $etape === 'billets')
            <h1>Paiement reçu, merci !</h1>
            <p>Votre {{ $nomDossier }} est confirmé. Retrouvez le détail et votre chauffeur sur votre réservation.</p>
        @elseif ($etape === 'jourj')
            <h1>Vos places sont réservées</h1>
            <p>Vous payez <b>{{ $montantTxt }}</b> le jour J, à la montée dans le car. Vos billets sont prêts ci-dessous.</p>
        @elseif ($choixJourJ)
            <h1>Comment voulez-vous payer ?</h1>
            <p>Payez maintenant, ou gardez vos places et payez le jour J à la montée dans le car.</p>
        @elseif ($etape === 'payer')
            <h1>{{ $estVip ? 'Payez votre '.$nomDossier : 'Payez pour confirmer vos places' }}</h1>
            @if (\App\Services\SasPay::actif())
                <p>Payez en ligne par Wave, Orange Money, MTN, Moov ou carte bancaire. Vos billets arrivent automatiquement dès le paiement confirmé.</p>
            @else
                <p>Deux étapes : vous payez sur Wave, puis vous nous envoyez la capture du reçu.</p>
            @endif
        @elseif ($etape === 'attendre')
            <h1>Paiement en vérification</h1>
            <p>Notre équipe vérifie votre reçu. Vos billets s’afficheront ici automatiquement et vous seront envoyés par e-mail.</p>
        @elseif ($etape === 'billets')
            <h1>C’est validé, bon voyage !</h1>
            <p>Un QR code par passager. Il est contrôlé à la montée de l’aller, puis à celle du retour.</p>
        @else
            @if ($r->enReprise())
                <h1>Votre voyage est maintenu</h1>
                <p>L’annulation est levée. Confirmez que vous venez pour réactiver vos QR codes.</p>
                <a class="btn" href="{{ $r->lienReprise() }}">Confirmer ma place</a>
            @else
                <h1>Réservation {{ strtolower($r->statut->getLabel()) }}</h1>
                <p>Cette réservation n’est plus active.</p>
            @endif
        @endif
    </header>

    @if ($etape !== 'close')
        <x-activer-push />
    @endif

    {{-- Résumé : trajet, passagers, montant --}}
    <section class="panel resume noprint">
        <div class="rhead">
            <div>
                <div class="mono muted">{{ $r->ref }}</div>
                <h2 style="margin:2px 0 0">{{ $estVip ? $r->libelleOffre() : $evt?->titre }}</h2>
                @if ($estVip)
                    <div class="hint" style="margin:2px 0 0">{{ $r->resumeDossier() }}</div>
                @elseif ($r->type !== \App\Enums\ReservationType::Transport)
                    <div class="hint" style="margin:2px 0 0">{{ $r->typeBillet?->nom }}</div>
                @endif
                @if (! $estVip && $evt?->surPlusieursJours())
                    <div class="date-choisie"><x-ico name="calendar" size="16" /> {{ ucfirst((string) $r->dateVoyage()) }}</div>
                @endif
            </div>
            <span class="badge {{ $r->statut->value }}">{{ $r->statut->getLabel() }}</span>
        </div>

        @if ($r->type === \App\Enums\ReservationType::Transport)
            <x-trajet :reservation="$r" class="resume-trajet" />
            @if ($etape !== 'close')
                @php $placesR = (int) $r->depart?->placesRestantes(); @endphp
                <div class="alert" role="status" style="margin:14px 0 0">
                    @if ($r->renfort_at)
                        <b>Un véhicule supplémentaire pour votre groupe.</b> Le premier véhicule n’avait plus assez de places : un autre sera mis à votre disposition. {{ $r->statut === \App\Enums\ReservationStatus::Payee ? 'Nous vous prévenons dès qu’il est affecté.' : 'Payez pour le confirmer.' }}
                    @elseif ($r->depart && $r->depart->depart_at->isFuture())
                        <b>{{ $placesR > 0 ? 'Il reste '.$placesR.' place'.($placesR > 1 ? 's' : '').' dans votre véhicule'.($placesR > 1 ? ' : invitez vos proches.' : '.') : 'Votre véhicule est complet.' }}</b>
                    @endif
                    @if ($r->depart?->depart_at->isFuture())
                        <br>Remboursement garanti : si CotaTrans doit annuler le départ, vous êtes remboursé à 100 %.
                    @endif
                </div>
            @endif
        @endif

        <div class="rbody">
            <div @if ($estVip) style="visibility:hidden" @endif>
                <span class="k">{{ $r->quantite }} passager{{ $r->quantite > 1 ? 's' : '' }}</span>
                <ul class="pax-names">
                    @foreach ($r->nomsPassagers() as $nomPax)
                        <li><x-ico name="user" size="15" /> {{ $nomPax }}</li>
                    @endforeach
                </ul>
            </div>
            <div class="rtotal">
                <span class="k">Total</span>
                <strong>{{ number_format($r->montant, 0, ',', ' ') }} FCFA</strong>
                <small class="muted">{{ $r->quantite }} × @if ($r->remiseUnitaire() > 0)<s>{{ number_format($r->prix_initial, 0, ',', ' ') }}</s> @endif{{ number_format($r->prix_unitaire, 0, ',', ' ') }} F</small>
                @if ($r->remiseUnitaire() > 0)
                    <small style="color:var(--ok);font-weight:600">Promotion : −{{ number_format($r->remiseUnitaire() * $r->quantite, 0, ',', ' ') }} F</small>
                @endif
            </div>
        </div>
    </section>


    @if ($etape === 'payer')
        @php $refus = $r->paiements->first(fn ($p) => $p->statut === \App\Enums\PaiementStatus::Refuse); @endphp
        @if ($refus?->motif_refus)
            <div class="alert alert-err" role="alert"><div><strong>Reçu refusé :</strong> {{ $refus->motif_refus }}<br>Envoyez un reçu valide avant la fin du délai.</div></div>
        @endif

        @if ($r->expire_at && ! $r->jour_j_at)
            <div class="countdown" x-data="{ fin: {{ $r->expire_at->getTimestamp() * 1000 }}, reste: '', urgent: false, t: null,
                    tick() { const s = Math.max(0, Math.floor((this.fin - Date.now()) / 1000)); this.reste = String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0'); this.urgent = s < 300; if (s === 0) { clearInterval(this.t); $wire.$refresh(); } } }"
                 x-init="tick(); t = setInterval(() => tick(), 1000)" :class="{ urgent }">
                <x-ico name="clock" size="18" style="vertical-align:-3px" /> {{ $estVip ? 'Délai de paiement :' : 'Places bloquées encore' }} <strong class="mono" x-text="reste"></strong> (jusqu’à {{ $r->expire_at->format('H\hi') }})
            </div>
        @endif

        <div @class(['choix-paiement' => $choixJourJ && \App\Services\SasPay::actif()])>
        @if ($choixJourJ)
            <section class="panel paystep jourj-choix" data-choix-jour-j>
                <div class="ps-head"><span class="num"><x-ico name="bus" size="18" /></span><h3>Payer le jour J</h3></div>
                <p>Rien à payer aujourd’hui. Vous réglez <b>{{ $montantTxt }}</b> à l’agent CotaTrans avant de monter, en espèces ou par mobile money.</p>
                <button type="button" class="cta cta-jourj" wire:click="choisirJourJ" wire:loading.attr="disabled" wire:target="choisirJourJ">
                    <span wire:loading.remove wire:target="choisirJourJ">Réserver et payer le jour J</span>
                    <span wire:loading wire:target="choisirJourJ">Réservation…</span>
                </button>
                <p class="hint">Vous recevez vos billets QR tout de suite. Si vous changez d’avis, annulez depuis cette page pour laisser la place à quelqu’un d’autre.</p>
                @error('jour_j') <p class="err" role="alert">{{ $message }}</p> @enderror
                @error('places') <p class="err" role="alert">{{ $message }}</p> @enderror
            </section>
        @endif

        @if (\App\Services\SasPay::actif())
        <section class="panel paystep" @if ($r->saspay_session_id) wire:poll.10s.visible="verifierPaiementEnLigne" @endif>
            <div class="ps-head"><span class="num">1</span><h3>Payez {{ number_format($r->montant, 0, ',', ' ') }} FCFA en ligne</h3></div>
            <p>Wave, Orange Money, MTN, Moov ou carte bancaire. Vos billets arrivent automatiquement dès le paiement confirmé.</p>
            @if ($r->saspay_session_id)
                <p class="hint">Paiement commencé. S’il a été refusé (solde insuffisant par exemple), rechargez votre compte puis reprenez-le. Si vous avez déjà payé, vos billets s’affichent ici tout seuls.</p>
            @endif
            <button type="button" class="cta" wire:click="payerEnLigne" wire:loading.attr="disabled">{{ $r->saspay_session_id ? 'Reprendre le paiement' : 'Payer maintenant' }}</button>
            <p class="hint">Orange Money : composez d’abord <strong>#144*82#</strong> pour obtenir le code demandé au paiement.</p>
            @error('paiement_en_ligne') <p class="err" role="alert">{{ $message }}</p> @enderror
        </section>
        @else
        <section class="panel paystep">
            <div class="ps-head"><span class="num">1</span><h3>Payez {{ number_format($r->montant, 0, ',', ' ') }} FCFA sur Wave</h3></div>
            @if ($lien = $this->lienWave())
                @php $montantPrerempli = \App\Support\Wave::montantActif(); @endphp
                <a class="cta wave" href="{{ $lien }}" target="_blank" rel="noopener">
                    <span class="wave-l"><x-ico name="wallet" size="22" /> Payer avec Wave</span>
                    <span class="amt">{{ number_format($r->montant, 0, ',', ' ') }} F</span>
                </a>
                <ol class="wave-steps">
                    <li>Wave s’ouvre {{ $montantPrerempli ? 'avec le montant déjà rempli' : '' }} : vérifiez <b>{{ number_format($r->montant, 0, ',', ' ') }} FCFA</b>{{ $montantPrerempli ? '' : ' et saisissez-le' }}, puis confirmez.</li>
                    <li>Faites une capture d’écran du reçu Wave.</li>
                    <li>Revenez sur cette page et envoyez la capture à l’étape 2.</li>
                </ol>
                @php $telClient = preg_replace('/\D/', '', (string) $r->user->tel); if (strlen($telClient) === 10) { $telClient = '225'.$telClient; } @endphp
                <div class="wave-qr" x-data="{ copie: false }">
                    <div class="wave-qr-img" aria-hidden="true">{!! \App\Support\QrCode::svgEcran($lien, 200) !!}</div>
                    <div class="wave-qr-txt">
                        <p><b>Vous êtes sur ordinateur ?</b> Ouvrez l’<b>appareil photo</b> de votre téléphone (pas le scanner de l’application Wave) et visez ce code, puis touchez le lien qui apparaît : Wave s’ouvre avec le bon montant.</p>
                        <div class="wave-alt">
                            @if (strlen($telClient) >= 11)
                                <a class="btn btn-ghost btn-sm" target="_blank" rel="noopener" href="https://wa.me/{{ $telClient }}?text={{ rawurlencode('Mon lien de paiement CotaTrans ('.number_format($r->montant, 0, ',', ' ').' FCFA) : '.$lien) }}"><x-social name="whatsapp" size="16" /> M’envoyer le lien sur WhatsApp</a>
                            @endif
                            <button type="button" class="btn btn-ghost btn-sm" @click="navigator.clipboard?.writeText(@js($lien)); copie = true; setTimeout(() => copie = false, 2000)"><x-ico name="link" size="16" /> <span x-text="copie ? 'Lien copié !' : 'Copier le lien'">Copier le lien</span></button>
                        </div>
                    </div>
                </div>
            @else
                <div class="alert alert-warn">Le lien de paiement n’est pas encore configuré. Contactez CotaTrans.</div>
            @endif
        </section>

        <form class="panel paystep" wire:submit="submitProof"
              x-data="preuvePaiement({ attendu: {{ (int) $r->montant }}, prix: {{ (int) $r->prix_unitaire }} })">
            <div class="ps-head"><span class="num">2</span><h3>Envoyez la capture du reçu</h3></div>

            <label class="drop" :class="{ filled: apercu }">
                <input type="file" accept="image/jpeg,image/png,image/webp" x-ref="file" @change="choisir($event)">
                <span class="drop-empty" x-show="!apercu">
                    <span class="drop-ico" aria-hidden="true"><x-ico name="camera" size="28" /></span>
                    <b>Ajouter la capture du reçu Wave</b>
                    <small>Le montant et l’ID de transaction sont lus automatiquement</small>
                </span>
                <span class="drop-filled" x-show="apercu" x-cloak>
                    <img :src="apercu" alt="Aperçu du reçu">
                    <span>
                        <b x-text="envoi ? 'Envoi… ' + progress + '%' : 'Capture ajoutée ✓'"></b>
                        <small>Touchez pour changer d’image</small>
                    </span>
                </span>
            </label>
            <div class="barre" x-show="envoi" x-cloak><span :style="'width:' + progress + '%'"></span></div>
            @error('capture') <span class="err">{{ $message }}</span> @enderror

            {{-- Lecture automatique --}}
            <div class="ocr" x-show="etat !== 'vide'" x-cloak aria-live="polite">
                <div class="ocr-run" x-show="etat === 'lecture'">
                    <span class="spin" aria-hidden="true"></span>
                    <span>Lecture du reçu… <strong x-text="lecturePct + '%'"></strong></span>
                </div>
                <div class="ocr-ok" x-show="etat === 'lu'"><x-ico name="check-circle" size="18" /> Reçu lu automatiquement. Vérifiez les informations ci-dessous.</div>
                <div class="ocr-bad" x-show="etat === 'ecart'" role="alert">
                    <x-ico name="alert" size="18" /> <span x-text="message"></span>
                    <button type="button" class="linklike" @click="reinitialiser()">Changer de capture</button>
                </div>
                <div class="ocr-warn" x-show="etat === 'partiel' || etat === 'echec'">
                    <x-ico name="info" size="18" /> <span x-text="message"></span>
                    <button type="button" class="linklike" @click="relancer()" x-show="etat === 'echec'">Relancer la lecture</button>
                </div>
            </div>

            <div class="lu-grid">
                <label class="field">
                    <span>Montant payé (FCFA) <em class="lu-tag" x-show="montantLu" x-cloak>lu sur le reçu</em></span>
                    <input type="number" inputmode="numeric" min="1" step="1" wire:model="montant_declare"
                           :readonly="montantLu" :class="{ 'is-lu': montantLu }" :aria-readonly="montantLu ? 'true' : 'false'">
                    @error('montant_declare') <span class="err">{{ $message }}</span> @enderror
                </label>
                <label class="field">
                    <span>ID de transaction <em class="lu-tag" x-show="idLu" x-cloak>lu sur le reçu</em></span>
                    <input type="text" wire:model="transaction_id" placeholder="Ex. T_ABCD1234EFGH" autocomplete="off" autocapitalize="characters" spellcheck="false"
                           :readonly="idLu" :class="{ 'is-lu': idLu }" :aria-readonly="idLu ? 'true' : 'false'">
                    @error('transaction_id') <span class="err">{{ $message }}</span> @enderror
                </label>
            </div>
            <p class="hint" style="margin-top:0">Montant exact à payer : <strong>{{ number_format($r->montant, 0, ',', ' ') }} FCFA</strong>. La preuve n’est acceptée que si le reçu indique ce montant.</p>

            <button class="cta center" type="submit" style="margin-top:12px" wire:loading.attr="disabled" wire:target="submitProof,capture" x-bind:disabled="envoi || etat === 'lecture' || etat === 'ecart' || (etat !== 'vide' && ! montantOk)">
                <span wire:loading.remove wire:target="submitProof" x-text="etat === 'lecture' ? 'Lecture du reçu…' : (etat === 'ecart' ? 'Montant incorrect' : 'Envoyer la preuve')">Envoyer la preuve</span>
                <span wire:loading wire:target="submitProof">Envoi en cours…</span>
            </button>
        </form>
        @endif
        </div>

        <p class="hint noprint" style="text-align:center">
            {{ $estVip ? 'Vous avez changé d’avis ?' : 'Vous avez changé d’avis ? Vous n’avez rien payé, vous pouvez annuler sans frais.' }}<br>
            <button type="button" class="btn btn-ghost" style="min-height:44px;margin-top:10px" wire:click="annuler" wire:confirm="{{ $estVip ? 'Annuler ce paiement ? Votre demande de '.$nomDossier.' reste active.' : 'Annuler cette réservation et libérer les places ?' }}">{{ $estVip ? 'Annuler ce paiement' : 'Annuler la réservation' }}</button>
        </p>
    @elseif ($etape === 'attendre')
        <section class="panel wait" wire:poll.8s.visible>
            <div class="spinner" aria-hidden="true"></div>
            <div>
                <h3>Preuve de paiement reçue</h3>
                <p class="hint" style="margin:0">En général, la vérification prend quelques minutes. Vous pouvez fermer cette page : vos billets vous seront envoyés par e-mail à <strong>{{ auth()->user()->email }}</strong>.</p>
            </div>
        </section>
    @elseif ($etape === 'billets' && $estVip)
        @if ($lienDossier)
            <a class="cta" href="{{ $lienDossier }}">Voir mon {{ $nomDossier }}</a>
        @endif
    @elseif ($etape === 'billets' || $etape === 'jourj')
        @if ($etape === 'jourj')
            <section class="panel noprint jourj-rappel" @if ($r->saspay_session_id) wire:poll.10s.visible="verifierPaiementEnLigne" @endif>
                <x-ico name="wallet" size="24" />
                <div>
                    <h3>{{ $montantTxt }} à payer à la montée</h3>
                    <p class="hint" style="margin:0">En espèces ou par mobile money, pour {{ $r->quantite > 1 ? 'les '.$r->quantite.' places' : 'votre place' }} en une fois.</p>
                </div>
                @if (\App\Services\SasPay::actif())
                    <button type="button" class="btn btn-ghost btn-sm" wire:click="payerEnLigne" wire:loading.attr="disabled">Payer maintenant</button>
                @else
                    <button type="button" class="btn btn-ghost btn-sm" wire:click="payerAvantLeDepart">Payer maintenant</button>
                @endif
                @error('paiement_en_ligne') <p class="err" role="alert">{{ $message }}</p> @enderror
            </section>
        @endif
        <div class="actions noprint">
            <a class="btn btn-ghost" href="{{ route('reservations.imprimer', $r) }}" target="_blank"><x-ico name="printer" size="18" /> Imprimer / PDF</a>
            @if ($r->depart && ! $r->renfort_at && (int) $r->user_id === (int) auth()->id() && \App\Support\Discussion::ouverte($r->depart))
                <a class="btn" href="{{ route('discussion', $r->depart) }}"><x-ico name="chat" size="18" /> {{ $r->depart->idsControleurs() ? 'Écrire à l’agent de bord' : 'Écrire à l’équipe CotaTrans' }}</a>
            @endif
            @if ($r->depart)
                @php $arretRdv = $r->depart->tarifs()->where('zone_id', $r->zone_id)->first(); @endphp
                <a class="btn btn-ghost" href="{{ route('reservations.agenda', $r) }}"><x-ico name="calendar-plus" size="18" /> Ajouter à mon agenda</a>
                <a class="btn btn-ghost" target="_blank" rel="noopener"
                   href="https://www.google.com/maps/search/?api=1&query={{ rawurlencode(trim(($arretRdv?->point_rdv ?: $r->zone?->nom).', Abidjan')) }}"><x-ico name="navigation" size="18" /> Itinéraire vers l’arrêt</a>
            @endif
            @if ($evt)
                <a class="btn btn-ghost" href="{{ $evt->urlPublique() }}"><x-ico name="plus" size="18" /> Réserver d’autres places</a>
            @endif
            @if ($evt?->lien_whatsapp)
                <a class="btn btn-wa" href="{{ $evt->lien_whatsapp }}" target="_blank" rel="noopener"><x-ico name="chat" size="18" /> Rejoindre le groupe WhatsApp</a>
            @endif
        </div>

        @if ($r->depart && $r->zone_id && $r->depart->arrive_at === null && (int) $r->user_id === (int) auth()->id())
            @include('livewire.reservations.changer-ramassage')
        @endif

        @if ($r->depart && $r->depart->arrive_at === null)
            <a class="panel noprint suivre-car" href="{{ route('trajet', ['r' => $r->ref]) }}">
                <x-ico name="route" size="22" />
                <span><b>Suivre mon car en direct</b><small>Où est le car, distance de votre arrêt, itinéraire Google Maps</small></span>
                <x-ico name="arrow-right" size="18" />
            </a>
        @endif

        <div class="billets">
            @if ($sien = $r->billetDuPayeur())
                <x-billet :billet="$sien" :reservation="$r" wire:key="b-{{ $sien->id }}" />
            @endif
        </div>
        @if (($proches = $r->billetsProches())->isNotEmpty())
            @include('livewire.reservations.billets-proches')
        @endif

        @error('annulation') <p class="err noprint" role="alert">{{ $message }}</p> @enderror
        @if ($etape === 'jourj' && $r->annulableParClient())
            <section class="panel noprint" id="annuler" style="text-align:center;scroll-margin-top:90px">
                <h3 style="margin:0 0 4px">Vous ne venez plus ?</h3>
                <p class="hint" style="margin:0 0 12px">Vous n’avez rien payé : annulez sans frais, {{ $r->quantite > 1 ? 'vos '.$r->quantite.' places seront proposées' : 'votre place sera proposée' }} à d’autres clients.</p>
                <button type="button" class="btn btn-ghost" style="min-height:44px" wire:click="annuler" wire:loading.attr="disabled" wire:target="annuler" wire:confirm="Annuler votre voyage ? {{ $r->quantite > 1 ? 'Vos '.$r->quantite.' places seront libérées' : 'Votre place sera libérée' }} et {{ $r->quantite > 1 ? 'vos QR codes ne marcheront plus' : 'votre QR code ne marchera plus' }}. Vous n’avez rien payé, il n’y a donc rien à rembourser.">Annuler ma réservation</button>
            </section>
        @endif

        @if ($evt)
            <div class="panel noprint invite">
                <h3>Vos amis y vont aussi ?</h3>
                <p class="hint" style="margin:0">Partagez l’événement : ils réservent leur place dans le même car.</p>
                <x-partage :url="$evt->urlPublique()" titre=""
                    :texte="'J’ai réservé mon aller-retour pour '.$evt->titre.' avec CotaTrans 🚌 Réservez votre place :'" />
            </div>
        @endif
        @if ($evt?->lien_whatsapp)
            <p class="hint noprint" style="text-align:center;margin-top:16px">Le groupe WhatsApp est facultatif : infos de dernière minute et prochains événements.</p>
        @endif
    @else
        <div class="panel" style="text-align:center">
            <p>{{ $estVip ? 'Ce paiement n’est plus actif.' : ($r->annulee_client_at ? 'Votre annulation est enregistrée et les places sont libérées. Vous n’avez rien à payer.' : 'Les places ont été libérées.') }}</p>
            @if ($estVip && $lienDossier)
                <a class="btn" href="{{ $lienDossier }}">Voir mon {{ $nomDossier }}</a>
            @endif
            @if ($evt)
                <a class="btn" href="{{ $evt->urlPublique() }}">Réserver à nouveau</a>
            @endif
        </div>
    @endif

    <style>
        @media (min-width: 720px) { .choix-paiement { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; align-items: stretch; } .choix-paiement > .panel { margin: 0 0 16px; } }
        .choix-paiement { display: grid; }
        .choix-paiement .jourj-choix { order: 2; }
        .cta-jourj { background: var(--brand); }
        .cta-jourj:hover { background: var(--brand-deep); }
        .jourj-rappel { display: flex; flex-wrap: wrap; align-items: center; gap: 14px; margin-bottom: 16px; border: 1.5px solid var(--accent); background: var(--accent-soft); }
        .jourj-rappel > div { flex: 1 1 200px; }
        .jourj-rappel h3 { margin: 0 0 2px; }
        .back { display: inline-block; color: var(--muted); text-decoration: none; font-weight: 600; font-size: 14px; margin-bottom: 14px; }
        .progress { display: flex; list-style: none; padding: 0; margin: 0 0 18px; gap: 4px; }
        .progress li { flex: 1; text-align: center; font: 600 11px var(--body); text-transform: uppercase; letter-spacing: .04em; color: var(--muted); padding-top: 10px; border-top: 4px solid var(--line); }
        .progress li.done { color: var(--brand); border-color: var(--brand); }
        .progress li.on { color: var(--accent-dark); border-color: var(--accent); }
        .resume { margin-bottom: 16px; }
        .resume h2 { font-size: 1.3rem; }
        .rhead { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; }
        .rbody { display: flex; justify-content: space-between; gap: 16px; margin-top: 16px; padding-top: 14px; border-top: 1px solid var(--line); flex-wrap: wrap; }
        .resume-trajet { margin-top: 16px; padding: 14px; background: var(--soft); border-radius: 12px; }
        .suivre-car { display: flex; align-items: center; gap: 12px; text-decoration: none; color: var(--brand); margin-bottom: 16px; }
        .suivre-car span { flex: 1; display: grid; color: var(--fg); }
        .suivre-car small { color: var(--muted); }
        .pax-names { list-style: none; padding: 0; margin: 4px 0 0; display: grid; gap: 4px; }
        .pax-names li { display: flex; gap: 6px; align-items: center; font-weight: 500; }
        .pax-names .ico { color: var(--brand); }
        .rtotal { text-align: right; display: grid; }
        .rtotal strong { font: 700 1.35rem var(--display); color: var(--brand); }
        .rbody .k { display: block; color: var(--muted); font-size: 12px; text-transform: uppercase; letter-spacing: .04em; }
        .countdown { background: var(--warn-soft); border: 1px solid #f3d39b; color: var(--warn); border-radius: 14px; padding: 10px 14px; margin-bottom: 16px; font-size: 14px; }
        .countdown.urgent { background: var(--err-soft); border-color: #f4b8b3; color: var(--err); }
        .paystep { margin-bottom: 16px; }
        .ps-head { display: flex; align-items: center; gap: 10px; margin-bottom: 14px; }
        .ps-head h3 { margin: 0; }
        .ps-head .num { width: 28px; height: 28px; border-radius: 50%; background: var(--brand); color: #fff; display: grid; place-items: center; font: 600 14px var(--body); flex: none; }
        .cta.wave { background: #1dc8ff; color: #04263a; min-height: 58px; font-size: 17px; }
        .wave-l { display: inline-flex; align-items: center; gap: 10px; font-weight: 800; }
        .wave-steps { margin: 14px 0 0; padding-left: 22px; display: grid; gap: 6px; color: var(--muted); font-size: 14.5px; }
        .wave-steps b { color: var(--fg); }
        .wave-qr { display: none; align-items: center; gap: 16px; margin-top: 16px; padding: 14px; border: 1px dashed var(--line); border-radius: 14px; }
        .wave-qr-img { flex: none; width: 168px; height: 168px; background: #fff; border-radius: 10px; border: 1px solid var(--line); }
        .wave-qr-img svg rect:first-of-type { fill: #fff; }
        .wave-qr-txt { display: grid; gap: 10px; }
        .wave-alt { display: flex; flex-wrap: wrap; gap: 8px; }
        .wave-qr-img svg { width: 100%; height: 100%; display: block; }
        .wave-qr p { margin: 0; font-size: 14.5px; color: var(--muted); }
        .wave-qr p b { color: var(--fg); }
        @media (min-width: 900px) and (hover: hover) { .wave-qr { display: flex; } }
        .cta.wave:hover { background: #0bb4ea; }
        .drop { position: relative; display: block; border: 2px dashed var(--line); border-radius: 16px; background: var(--soft); cursor: pointer; transition: border-color .15s; }
        .drop:hover, .drop:focus-within { border-color: var(--accent); }
        .drop.filled { border-style: solid; border-color: var(--ok); background: var(--ok-soft); }
        .drop input { position: absolute; inset: 0; opacity: 0; cursor: pointer; width: 100%; height: 100%; }
        .drop-empty { display: grid; justify-items: center; gap: 4px; padding: 26px 16px; text-align: center; }
        .drop-empty .drop-ico { color: var(--brand); width: 56px; height: 56px; border-radius: 50%; background: var(--brand-soft); display: grid; place-items: center; margin-bottom: 4px; }
        .drop-empty small, .drop-filled small { color: var(--muted); }
        .drop-filled { display: flex; align-items: center; gap: 14px; padding: 12px; }
        .drop-filled img { width: 64px; height: 84px; object-fit: cover; border-radius: 10px; border: 1px solid var(--line); }
        .drop-filled b { display: block; color: var(--ok); }
        .barre { margin-top: 8px; }
        .ocr { margin-top: 12px; border-radius: 12px; font-size: 14.5px; }
        .ocr > div { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; padding: 10px 12px; border-radius: 12px; }
        .ocr-run { background: var(--brand-soft); color: var(--brand); }
        .ocr-ok { background: var(--ok-soft); color: var(--ok); }
        .ocr-warn { background: var(--warn-soft); color: var(--warn); }
        .ocr-bad { background: #fdecec; color: #b42318; font-weight: 600; }
        .spin { width: 16px; height: 16px; border-radius: 50%; border: 2.5px solid currentColor; border-right-color: transparent; animation: spin .8s linear infinite; }
        .lu-grid { display: grid; gap: 0 14px; margin-top: 14px; }
        @media (min-width: 520px) { .lu-grid { grid-template-columns: 1fr 1.3fr; } }
        .lu-tag { font-style: normal; font: 600 11.5px var(--body); background: var(--ok-soft); color: var(--ok); border-radius: 99px; padding: 2px 8px; margin-left: 6px; }
        .field input.is-lu { background: var(--soft); border-color: #b7e2cf; color: var(--fg); font-weight: 600; cursor: default; }
        .wait { display: flex; gap: 16px; align-items: center; }
        .spinner { width: 36px; height: 36px; border-radius: 50%; border: 4px solid var(--line); border-top-color: var(--accent); animation: spin 1s linear infinite; flex: none; }
        @keyframes spin { to { transform: rotate(360deg); } }
        .actions { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 16px; }
        .billets { display: grid; gap: 18px; }
        .invite { margin-top: 18px; text-align: center; }
        .invite .partage { justify-content: center; }
    </style>
</div>

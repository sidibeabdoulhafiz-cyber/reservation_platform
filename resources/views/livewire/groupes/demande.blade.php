<div>
    <nav class="svc-fil" aria-label="Fil d’Ariane">
        <a href="{{ route('home') }}">Accueil</a> ›
        @if ($equipes)
            <span>Transport des équipes et des clubs</span>
        @elseif ($dest)
            <a href="{{ route('groupe.demande') }}">Voyage de groupe</a> › <span>Abidjan – {{ $dest['ville'] }}</span>
        @else
            <span>Voyage de groupe</span>
        @endif
    </nav>

    <div class="page-form">
        <section class="form-intro">
            @if ($equipes)
                <h1>Le transport des équipes et des clubs</h1>
                <p class="lead-txt">Match à domicile, déplacement, tournoi ou stage : un car avec chauffeur emmène vos joueurs, votre staff et vos supporters au stade, puis ramène tout le monde. À Abidjan et partout en Côte d’Ivoire.</p>
            @elseif ($dest)
                <h1>Location de car Abidjan – {{ $dest['ville'] }} pour votre groupe</h1>
                <p class="lead-txt">Vous partez à plusieurs vers {{ $dest['ville'] }}, {{ $dest['phrase'] }} ? CotaTrans met à votre disposition un car ou un minicar avec chauffeur, rien que pour votre groupe. Environ {{ $dest['km'] }} km et {{ $dest['duree'] }} de route au départ d’Abidjan.</p>
            @else
                <h1>Voyage de groupe en car, de ville en ville en Côte d’Ivoire</h1>
                <p class="lead-txt">Mariage, funérailles, séminaire, sortie d’église, voyage scolaire ou match à l’extérieur : louez un car avec chauffeur pour voyager ensemble, d’Abidjan vers Yamoussoukro, Bouaké, San-Pédro, Korhogo et partout en Côte d’Ivoire.</p>
            @endif
            <ul class="perks">
                <li><x-ico name="bus" /> <span><b>Un car rien que pour vous</b>, du minicar au car grand confort, plusieurs véhicules pour les grands groupes</span></li>
                <li><x-ico name="route" /> <span><b>Départ où vous voulez</b> : {{ $equipes ? 'votre siège, votre terrain ou un quartier central' : 'devant votre église, votre entreprise, votre quartier' }}</span></li>
                <li><x-ico name="repeat" /> <span><b>Aller simple ou aller-retour</b>, le jour même ou après plusieurs jours sur place</span></li>
                <li><x-ico name="wallet" /> <span><b>Paiement Mobile Money</b> (Wave, Orange Money, MTN, Moov) ou carte, acompte possible</span></li>
            </ul>
            <p class="hint">Devis gratuit sous 24 h, sans engagement. Pas besoin de compte : vous suivez votre demande avec un lien personnel.</p>
        </section>

        <section class="panel form-card" id="demande">
            <h2>Demander mon devis</h2>
            @error('groupe') <div class="alert alert-err" role="alert"><x-ico name="alert" /> {{ $message }}</div> @enderror
            <form wire:submit="envoyer" novalidate>
                <div class="hp" aria-hidden="true"><label>Site web <input type="text" wire:model="site_web" tabindex="-1" autocomplete="off"></label></div>
                <datalist id="villes-ci">
                    @foreach ($villes as $v)<option value="{{ $v }}">@endforeach
                </datalist>

                <fieldset>
                    <legend>Le trajet</legend>
                    <div class="grid2">
                        <label class="field">Ville de départ *
                            <input type="text" wire:model.blur="ville_depart" list="villes-ci" autocomplete="off">
                            @error('ville_depart') <span class="err">{{ $message }}</span> @enderror
                        </label>
                        <label class="field">Destination *
                            <input type="text" wire:model.blur="ville_arrivee" list="villes-ci" autocomplete="off" placeholder="{{ $equipes ? 'Ex. Abidjan ou Bouaké' : 'Ex. Bouaké' }}">
                            @error('ville_arrivee') <span class="err">{{ $message }}</span> @enderror
                        </label>
                        <label class="field">Lieu de départ
                            <input type="text" wire:model.blur="lieu_depart" placeholder="{{ $equipes ? 'Ex. Siège du club, Cocody' : 'Ex. Église de la Riviera 2' }}">
                        </label>
                        <label class="field">Lieu d’arrivée
                            <input type="text" wire:model.blur="lieu_arrivee" placeholder="{{ $equipes ? 'Ex. Nom du stade' : 'Facultatif' }}">
                        </label>
                        <label class="field">Date de l’aller *
                            <input type="date" wire:model.blur="jour" min="{{ now()->addDay()->toDateString() }}">
                            @error('jour') <span class="err">{{ $message }}</span> @enderror
                            @error('aller_at') <span class="err">{{ $message }}</span> @enderror
                        </label>
                        <label class="field">Heure de départ *
                            <input type="time" wire:model.blur="heure">
                            @error('heure') <span class="err">{{ $message }}</span> @enderror
                        </label>
                    </div>
                    <label class="svc-check"><input type="checkbox" wire:model.live="aller_retour"> Aller-retour</label>
                    @if ($aller_retour)
                        <div class="grid2">
                            <label class="field">Date du retour *
                                <input type="date" wire:model.blur="retour_jour" min="{{ $jour ?: now()->addDay()->toDateString() }}">
                                @error('retour_jour') <span class="err">{{ $message }}</span> @enderror
                                @error('retour_at') <span class="err">{{ $message }}</span> @enderror
                            </label>
                            <label class="field">Heure du retour *
                                <input type="time" wire:model.blur="retour_heure">
                                @error('retour_heure') <span class="err">{{ $message }}</span> @enderror
                            </label>
                        </div>
                    @endif
                </fieldset>

                <fieldset>
                    <legend>Le groupe</legend>
                    <div class="grid2">
                        <label class="field">Nombre de personnes *
                            <input type="number" inputmode="numeric" min="5" wire:model.blur="nb_personnes" placeholder="Ex. 45">
                            @error('nb_personnes') <span class="err">{{ $message }}</span> @enderror
                        </label>
                        <label class="field">Occasion
                            <select wire:model.blur="motif">
                                <option value="">Choisir…</option>
                                @foreach ($motifs as $k => $lib)<option value="{{ $k }}">{{ $lib }}</option>@endforeach
                            </select>
                        </label>
                    </div>
                    <label class="field">{{ $equipes ? 'Précisions (heure du match, matériel, autres dates…)' : 'Précisions (bagages, arrêts, attente sur place, climatisation…)' }}
                        <textarea rows="3" wire:model.blur="besoins" maxlength="1500"></textarea>
                        @error('besoins') <span class="err">{{ $message }}</span> @enderror
                    </label>
                </fieldset>

                <fieldset>
                    <legend>Vos coordonnées</legend>
                    <div class="grid2">
                        <label class="field">Nom complet *
                            <input type="text" wire:model.blur="contact_nom" autocomplete="name">
                            @error('contact_nom') <span class="err">{{ $message }}</span> @enderror
                        </label>
                        <label class="field">Téléphone / WhatsApp *
                            <input type="tel" wire:model.blur="contact_tel" inputmode="tel" autocomplete="tel">
                            @error('contact_tel') <span class="err">{{ $message }}</span> @enderror
                        </label>
                        <label class="field">E-mail
                            <input type="email" wire:model.blur="contact_email" autocomplete="email" placeholder="Pour recevoir le devis">
                            @error('contact_email') <span class="err">{{ $message }}</span> @enderror
                        </label>
                        <label class="field">Organisation
                            <input type="text" wire:model.blur="organisation" autocomplete="organization" placeholder="{{ $equipes ? 'Nom du club ou de l’équipe' : 'Église, entreprise, association…' }}">
                        </label>
                    </div>
                </fieldset>

                <button type="submit" class="cta center" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="envoyer">Recevoir mon devis gratuit</span>
                    <span wire:loading wire:target="envoyer">Envoi…</span>
                </button>
                <p class="hint" style="text-align:center">En envoyant ce formulaire, vous acceptez d’être recontacté par CotaTrans. <a href="{{ route('confidentialite') }}">Confidentialité</a></p>
            </form>
        </section>
    </div>

    <section class="svc-sec">
        <h2>Comment ça marche ?</h2>
        <ol class="svc-etapes">
            <li><b>Vous décrivez votre voyage</b><span>Trajet, dates, nombre de personnes : deux minutes suffisent.</span></li>
            <li><b>Vous recevez votre devis</b><span>Un prix clair pour le ou les véhicules, par e-mail et sur votre lien de suivi.</span></li>
            <li><b>Vous confirmez et partez</b><span>Paiement Mobile Money ou carte, puis le nom et le numéro de votre chauffeur avant le départ.</span></li>
        </ol>
    </section>

    @unless ($equipes)
    <section class="svc-sec">
        <h2>Pour qui ?</h2>
        <p>Nos cars avec chauffeur transportent tous les groupes qui voyagent ensemble en Côte d’Ivoire.</p>
        <div class="svc-cartes">
            <div class="svc-carte"><x-ico name="users" size="22" /><div><b>Familles</b><small>Mariages, baptêmes, funérailles au village, retours de fêtes.</small></div></div>
            <div class="svc-carte"><x-ico name="flag" size="22" /><div><b>Entreprises</b><small>Séminaires, team building, sorties du personnel à Assinie ou Grand-Bassam.</small></div></div>
            <div class="svc-carte"><x-ico name="sparkles" size="22" /><div><b>Églises et associations</b><small>Pèlerinages à Yamoussoukro, conventions, sorties de fidèles.</small></div></div>
            <div class="svc-carte"><x-ico name="ticket" size="22" /><div><b>Écoles et universités</b><small>Sorties pédagogiques, voyages d’études, compétitions scolaires.</small></div></div>
            <a class="svc-carte" href="{{ route('groupe.equipes') }}"><x-ico name="ball" size="22" /><div><b>Équipes et clubs</b><small>Joueurs, staff et supporters vers les stades.</small></div></a>
            <div class="svc-carte"><x-ico name="sun" size="22" /><div><b>Tourisme</b><small>Excursions à Man, San-Pédro, Assinie ou dans le parc de la Comoé.</small></div></div>
        </div>
    </section>

    @endunless
    <section class="svc-sec">
        <h2>Destinations fréquentes au départ d’Abidjan</h2>
        <p>Location de car Abidjan – Bouaké, Abidjan – Yamoussoukro, Abidjan – San-Pédro… Les distances sont indiquées à titre indicatif.</p>
        <div class="svc-cartes">
            @foreach ($destinations as $d)
                <a class="svc-carte" href="{{ route('groupe.destination', $d['slug']) }}" @if ($dest && $dest['slug'] === $d['slug']) aria-current="page" @endif>
                    <x-ico name="pin" size="22" />
                    <div><b>Abidjan – {{ $d['ville'] }}</b><small>Environ {{ $d['km'] }} km · {{ $d['duree'] }} de route</small></div>
                </a>
            @endforeach
        </div>
    </section>

    <section class="svc-sec" aria-labelledby="faq-groupe">
        <h2 id="faq-groupe">Questions fréquentes</h2>
        <div class="svc-faq">
            @foreach ($faq as $q => $r)
                <details @if ($loop->first) open @endif><summary>{{ $q }}</summary><p>{{ $r }}</p></details>
            @endforeach
        </div>
    </section>

    <section class="svc-sec">
        <h2>Nos autres services</h2>
        <div class="svc-autres">
            <a href="{{ route('services') }}"><x-ico name="sparkle" size="18" /> Tous nos services</a>
            <a href="{{ route($equipes ? 'groupe.demande' : 'groupe.equipes') }}"><x-ico name="{{ $equipes ? 'route' : 'ball' }}" size="18" /> {{ $equipes ? 'Voyage de groupe' : 'Transport des équipes et des clubs' }}</a>
            <a href="{{ route('regulier.scolaire') }}"><x-ico name="bus" size="18" /> Transport scolaire à Abidjan</a>
            <a href="{{ route('regulier.personnel') }}"><x-ico name="users" size="18" /> Transport du personnel</a>
            <a href="{{ route('home') }}#evenements"><x-ico name="ticket" size="18" /> Transport vers les événements</a>
            @if (\App\Support\TransportVip::actif())
                <a href="{{ route('vip.demande') }}"><x-ico name="crown" size="18" /> Transport privé VIP</a>
            @endif
        </div>
    </section>

    @include('livewire.pages.partials.form-styles')
    @include('livewire.groupes.partials.styles')
</div>

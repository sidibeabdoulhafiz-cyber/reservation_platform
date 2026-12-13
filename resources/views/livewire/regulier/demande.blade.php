<div>
    <nav class="svc-fil" aria-label="Fil d’Ariane">
        <a href="{{ route('home') }}">Accueil</a> › <span>{{ $personnel ? 'Transport du personnel' : 'Transport scolaire' }}</span>
    </nav>

    <div class="page-form">
        <section class="form-intro">
            @if ($personnel)
                <p class="kicker">Entreprises · Devis gratuit</p>
                <h1>Transport du personnel à Abidjan</h1>
                <p class="lead-txt">Vos employés arrivent à l’heure, reposés, sans dépendre des gbakas ni des taxis. CotaTrans organise le ramassage quotidien de votre personnel, matin et soir, dans toutes les communes d’Abidjan.</p>
                <ul class="perks">
                    <li><x-ico name="clock" /> <span><b>Ponctualité</b> : des horaires fixes, calés sur vos heures de prise de poste</span></li>
                    <li><x-ico name="route" /> <span><b>Circuits sur mesure</b> selon les quartiers de vos équipes : Yopougon, Abobo, Cocody, Bingerville…</span></li>
                    <li><x-ico name="bus" /> <span><b>Cars et minicars avec chauffeur</b>, un véhicule et un chauffeur attitrés par circuit</span></li>
                    <li><x-ico name="wallet" /> <span><b>Forfait mensuel</b> et facture au nom de l’entreprise</span></li>
                </ul>
            @else
                <p class="kicker">Écoles et universités · Devis gratuit</p>
                <h1>Transport scolaire et universitaire à Abidjan</h1>
                <p class="lead-txt">Écoles, collèges, lycées, universités et grandes écoles : confiez le ramassage de vos élèves et étudiants à CotaTrans. Des cars avec chauffeur, matin et soir, dans toutes les communes d’Abidjan.</p>
                <ul class="perks">
                    <li><x-ico name="shield" /> <span><b>Sécurité</b> : chauffeurs professionnels et liste des élèves de chaque circuit</span></li>
                    <li><x-ico name="route" /> <span><b>Points de ramassage</b> proches des familles, avec l’heure de passage</span></li>
                    <li><x-ico name="clock" /> <span><b>Arrivée avant la sonnerie</b>, retour après les cours, le mercredi et le samedi compris si besoin</span></li>
                    <li><x-ico name="wallet" /> <span><b>Forfait mensuel</b> pour l’établissement, à l’année scolaire ou au trimestre</span></li>
                </ul>
            @endif
            <p class="hint">Devis gratuit sous 48 h ouvrées, sans engagement. Vous suivez votre demande avec un lien personnel, sans créer de compte.</p>
        </section>

        <section class="panel form-card" id="demande">
            <h2>Demander un devis</h2>
            @error('regulier') <div class="alert alert-err" role="alert"><x-ico name="alert" /> {{ $message }}</div> @enderror
            <form wire:submit="envoyer" novalidate>
                <div class="hp" aria-hidden="true"><label>Site web <input type="text" wire:model="site_web" tabindex="-1" autocomplete="off"></label></div>
                <datalist id="communes-abj">
                    @foreach ($communes as $c)<option value="{{ $c }}">@endforeach
                </datalist>

                <fieldset>
                    <legend>L’établissement</legend>
                    <label class="field">Vous êtes *
                        <select wire:model.blur="type_client">
                            @foreach ($types as $k => $lib)<option value="{{ $k }}">{{ $lib }}</option>@endforeach
                        </select>
                        @error('type_client') <span class="err">{{ $message }}</span> @enderror
                    </label>
                    <div class="grid2">
                        <label class="field">Nom de l’établissement *
                            <input type="text" wire:model.blur="etablissement" autocomplete="organization" placeholder="{{ $personnel ? 'Ex. Société ABC' : 'Ex. Groupe scolaire Les Lauriers' }}">
                            @error('etablissement') <span class="err">{{ $message }}</span> @enderror
                        </label>
                        <label class="field">Commune *
                            <input type="text" wire:model.blur="commune_etablissement" list="communes-abj" autocomplete="off" placeholder="Ex. Cocody">
                            @error('commune_etablissement') <span class="err">{{ $message }}</span> @enderror
                        </label>
                    </div>
                    <label class="field">Adresse ou repère
                        <input type="text" wire:model.blur="adresse_etablissement" placeholder="Facultatif">
                    </label>
                </fieldset>

                <fieldset>
                    <legend>Le service</legend>
                    <div class="grid2">
                        <label class="field">{{ $personnel ? 'Nombre d’employés' : 'Nombre d’élèves / étudiants' }} *
                            <input type="number" inputmode="numeric" min="5" wire:model.blur="effectif" placeholder="Ex. 120">
                            @error('effectif') <span class="err">{{ $message }}</span> @enderror
                        </label>
                        <label class="field">Trajets
                            <select wire:model.live="service">
                                @foreach ($services as $k => $lib)<option value="{{ $k }}">{{ $lib }}</option>@endforeach
                            </select>
                        </label>
                        @if ($service !== 'soir')
                            <label class="field">Arrivée souhaitée le matin
                                <input type="time" wire:model.blur="heure_arrivee">
                                @error('heure_arrivee') <span class="err">{{ $message }}</span> @enderror
                            </label>
                        @endif
                        @if ($service !== 'matin')
                            <label class="field">Départ le soir
                                <input type="time" wire:model.blur="heure_depart">
                                @error('heure_depart') <span class="err">{{ $message }}</span> @enderror
                            </label>
                        @endif
                    </div>
                    <div class="field">Jours *
                        <div class="svc-jours">
                            @foreach ($joursListe as $k => $lib)
                                <label><input type="checkbox" value="{{ $k }}" wire:model="jours"> {{ $lib }}</label>
                            @endforeach
                        </div>
                        @error('jours') <span class="err">{{ $message }}</span> @enderror
                    </div>
                    <div class="field">Communes de ramassage *
                        <div class="svc-jours">
                            @foreach (array_slice($communes, 0, 13) as $c)
                                <label><input type="checkbox" value="{{ $c }}" wire:model="zones"> {{ $c }}</label>
                            @endforeach
                        </div>
                        <input type="text" wire:model.blur="autres_zones" placeholder="Autres quartiers (séparés par des virgules) : Riviera, Angré, Niangon…">
                        @error('zones') <span class="err">{{ $message }}</span> @enderror
                    </div>
                    <div class="grid2">
                        <label class="field">Début souhaité *
                            <input type="date" wire:model.blur="date_debut" min="{{ now()->toDateString() }}">
                            @error('date_debut') <span class="err">{{ $message }}</span> @enderror
                        </label>
                        <label class="field">Fin (facultatif)
                            <input type="date" wire:model.blur="date_fin">
                            @error('date_fin') <span class="err">{{ $message }}</span> @enderror
                        </label>
                    </div>
                    <label class="field">Précisions (horaires différents selon les jours, accompagnateur, nombre de sites…)
                        <textarea rows="3" wire:model.blur="besoins" maxlength="2000"></textarea>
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
                        <label class="field">Fonction
                            <input type="text" wire:model.blur="contact_fonction" placeholder="{{ $personnel ? 'Ex. Responsable RH' : 'Ex. Directeur des études' }}">
                        </label>
                        <label class="field">Téléphone / WhatsApp *
                            <input type="tel" wire:model.blur="contact_tel" inputmode="tel" autocomplete="tel">
                            @error('contact_tel') <span class="err">{{ $message }}</span> @enderror
                        </label>
                        <label class="field">E-mail *
                            <input type="email" wire:model.blur="contact_email" autocomplete="email">
                            @error('contact_email') <span class="err">{{ $message }}</span> @enderror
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
            <li><b>Vous nous décrivez vos besoins</b><span>Effectif, communes de ramassage, horaires et jours de service.</span></li>
            <li><b>Nous construisons les circuits</b><span>Points de ramassage, horaires de passage et devis mensuel détaillé.</span></li>
            <li><b>Le service démarre</b><span>Véhicules et chauffeurs attitrés, un interlocuteur unique, une facture par mois.</span></li>
        </ol>
    </section>

    <section class="svc-sec">
        <h2>{{ $personnel ? 'Un transport d’entreprise fiable' : 'Pourquoi un transport scolaire organisé ?' }}</h2>
        @if ($personnel)
            <p>Retards, fatigue, frais de transport remboursés au cas par cas : le trajet domicile-travail pèse sur vos équipes et sur votre productivité. Avec un transport du personnel organisé, vos employés montent dans un car près de chez eux et arrivent ensemble à l’heure, du Plateau à Yopougon, de Cocody à la zone industrielle de Vridi.</p>
        @else
            <p>Les embouteillages d’Abidjan et la recherche d’un taxi ou d’un gbaka font perdre du temps et de la tranquillité aux familles. Avec un transport scolaire organisé, les élèves partent d’un point de ramassage proche de la maison, avec un chauffeur connu, et arrivent ensemble avant le début des cours.</p>
        @endif
        <div class="svc-cartes">
            <div class="svc-carte"><x-ico name="users" size="22" /><div><b>{{ $personnel ? 'Entreprises et usines' : 'Écoles primaires et maternelles' }}</b><small>{{ $personnel ? 'Prise de poste matin, équipes du soir, sites en zone industrielle.' : 'Ramassage de proximité et horaires adaptés aux plus petits.' }}</small></div></div>
            <div class="svc-carte"><x-ico name="flag" size="22" /><div><b>{{ $personnel ? 'Administrations et ONG' : 'Collèges et lycées' }}</b><small>{{ $personnel ? 'Navettes entre plusieurs sites, séminaires, journées de formation.' : 'Circuits par commune, retour après les cours ou les activités.' }}</small></div></div>
            <div class="svc-carte"><x-ico name="ticket" size="22" /><div><b>{{ $personnel ? 'Hôtels, cliniques, commerces' : 'Universités et grandes écoles' }}</b><small>{{ $personnel ? 'Horaires décalés, week-ends et jours fériés sur demande.' : 'Navettes étudiantes vers les campus, cités et résidences.' }}</small></div></div>
        </div>
    </section>

    <section class="svc-sec" aria-labelledby="faq-regulier">
        <h2 id="faq-regulier">Questions fréquentes</h2>
        <div class="svc-faq">
            @foreach ($faq as $q => $r)
                <details @if ($loop->first) open @endif><summary>{{ $q }}</summary><p>{{ $r }}</p></details>
            @endforeach
        </div>
    </section>

    <section class="svc-sec">
        <h2>Nos autres services</h2>
        <div class="svc-autres">
            @if ($personnel)
                <a href="{{ route('regulier.scolaire') }}"><x-ico name="bus" size="18" /> Transport scolaire à Abidjan</a>
            @else
                <a href="{{ route('regulier.personnel') }}"><x-ico name="users" size="18" /> Transport du personnel</a>
            @endif
            <a href="{{ route('groupe.demande') }}"><x-ico name="route" size="18" /> Voyage de groupe de ville en ville</a>
            <a href="{{ route('home') }}#evenements"><x-ico name="ticket" size="18" /> Transport vers les événements</a>
        </div>
    </section>

    @include('livewire.pages.partials.form-styles')
    @include('livewire.groupes.partials.styles')
</div>

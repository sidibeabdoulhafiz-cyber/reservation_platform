@php
    /** @var array $config  mode, zones, itineraires, evenement (titre, date) */
    $base = \Illuminate\Support\Str::beforeLast($getStatePath(), '.');
    $config = $getViewData()['config'] ?? [];
@endphp
<div x-data="ctImportDeparts(@js($config), @js($base))" class="cti" wire:ignore>
    <style>
        .cti { display: grid; gap: .75rem; font-size: .875rem; }
        .cti-zone { position: relative; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .35rem; padding: 1.1rem; border: 1.5px dashed rgba(100,116,139,.45); border-radius: .9rem; cursor: pointer; text-align: center; transition: background .15s, border-color .15s; }
        .cti-zone:hover, .cti-zone.sur { background: rgba(59,130,246,.06); border-color: rgb(59,130,246); }
        .cti-zone b { font-size: .95rem; }
        .cti-petit { font-size: .75rem; opacity: .7; }
        .cti-ligne { display: flex; gap: .5rem; align-items: center; flex-wrap: wrap; }
        .cti-btn { display: inline-flex; align-items: center; gap: .3rem; border: 1px solid rgba(100,116,139,.35); border-radius: .5rem; padding: .3rem .65rem; background: transparent; cursor: pointer; font-weight: 600; font-size: .8rem; color: inherit; }
        .cti-btn:hover { background: rgba(100,116,139,.1); }
        .cti-btn.primaire { background: rgb(var(--primary-600, 37 99 235)); border-color: transparent; color: #fff; }
        .cti-btn.danger { color: rgb(220,38,38); }
        .cti textarea, .cti input, .cti select { width: 100%; border: 1px solid rgba(100,116,139,.35); border-radius: .45rem; padding: .35rem .5rem; background: transparent; color: inherit; font: inherit; }
        .cti textarea { min-height: 7rem; font-family: ui-monospace, monospace; font-size: .8rem; }
        @media (max-width: 860px) { .cti textarea, .cti input, .cti select { font-size: 16px; } }   /* moins de 16 px : l'iPhone zoome */
        .cti input:focus, .cti textarea:focus, .cti select:focus { outline: 2px solid rgba(59,130,246,.5); outline-offset: 0; }
        .cti-barre { height: .35rem; border-radius: 99px; background: rgba(100,116,139,.2); overflow: hidden; }
        .cti-barre div { height: 100%; background: rgb(59,130,246); transition: width .2s; }
        .cti-puces { display: flex; gap: .4rem; flex-wrap: wrap; }
        .cti-puce { border-radius: 99px; padding: .15rem .6rem; font-weight: 600; font-size: .75rem; background: rgba(100,116,139,.14); }
        .cti-puce.ok { background: rgba(22,163,74,.14); color: rgb(21,128,61); }
        .cti-puce.alerte { background: rgba(245,158,11,.18); color: rgb(146,64,14); }
        .dark .cti-puce.ok { color: rgb(134,239,172); } .dark .cti-puce.alerte { color: rgb(253,186,116); }
        .cti-carte { border: 1px solid rgba(100,116,139,.3); border-radius: .8rem; overflow: hidden; }
        .cti-tete { display: flex; gap: .5rem; align-items: center; padding: .55rem .7rem; background: rgba(100,116,139,.07); flex-wrap: wrap; }
        .cti-tete input { font-weight: 700; max-width: 16rem; }
        .cti-table { width: 100%; border-collapse: collapse; }
        .cti-table th { text-align: left; font-size: .7rem; font-weight: 600; opacity: .65; padding: .35rem .4rem; }
        .cti-table td { padding: .2rem .3rem; vertical-align: middle; border-top: 1px solid rgba(100,116,139,.15); }
        .cti-table td.num { width: 1.6rem; text-align: center; opacity: .55; font-size: .75rem; }
        .cti-table .manque input { border-color: rgb(245,158,11); background: rgba(245,158,11,.08); }
        .cti-etat { font-size: .68rem; font-weight: 700; border-radius: 99px; padding: .05rem .4rem; white-space: nowrap; }
        .cti-etat.connu { background: rgba(22,163,74,.14); color: rgb(21,128,61); }
        .cti-etat.nouveau { background: rgba(59,130,246,.14); color: rgb(37,99,235); }
        .dark .cti-etat.connu { color: rgb(134,239,172); } .dark .cti-etat.nouveau { color: rgb(147,197,253); }
        .cti-mini { border: 0; background: transparent; cursor: pointer; padding: .15rem .3rem; border-radius: .3rem; color: inherit; opacity: .6; }
        .cti-mini:hover { opacity: 1; background: rgba(100,116,139,.15); }
        .cti-suggestion { font-size: .75rem; background: rgba(59,130,246,.08); border-radius: .4rem; padding: .2rem .5rem; }
        /* Téléphone : chaque arrêt devient une petite carte (nom en entier, puis prix / heure, puis rendez-vous). */
        @media (max-width: 640px) {
            .cti-table thead { display: none; }
            .cti-table tr { display: grid; grid-template-columns: 1.3rem 1fr 1fr; gap: .3rem .4rem; padding: .45rem .5rem; border-top: 1px solid rgba(100,116,139,.18); }
            .cti-table td { border: 0; padding: 0; }
            .cti-table td.num { grid-row: span 3; padding-top: .45rem; }
            .cti-table td.nom, .cti-table td.opt { grid-column: 2 / 4; }
            .cti-table td.act { grid-column: 2 / 4; text-align: right; }
            .cti-tete input { max-width: none; flex: 1 1 100%; }
        }
    </style>

    {{-- 1. Le document --}}
    <label class="cti-zone" :class="{ sur: survol }" x-on:dragover.prevent="survol = true" x-on:dragleave.prevent="survol = false"
           x-on:drop.prevent="survol = false; lireFichiers($event.dataTransfer.files)">
        <x-filament::icon icon="heroicon-o-document-arrow-up" class="h-6 w-6" />
        <b x-text="fichiers || 'Choisir ou glisser des images, des captures ou un PDF'"></b>
        <span class="cti-petit">Plusieurs fichiers possibles (une page par image). Lecture dans votre navigateur : rien n’est envoyé ailleurs.</span>
        <input type="file" style="position:absolute;width:1px;height:1px;opacity:0;overflow:hidden;pointer-events:none" multiple accept="application/pdf,image/jpeg,image/png,image/webp" x-on:change="lireFichiers($event.target.files)">
    </label>
    <div x-show="etat" x-cloak>
        <div class="cti-petit" x-text="etat"></div>
        <div class="cti-barre" x-show="pct > 0 && pct < 100"><div :style="'width:' + pct + '%'"></div></div>
    </div>
    <details :open="!resultat">
        <summary class="cti-petit" style="cursor:pointer">… ou collez un texte (message WhatsApp, notes, tableau copié)</summary>
        <div style="margin-top:.4rem;display:grid;gap:.4rem">
            <textarea x-model="texte" placeholder="Abobo&#10;Bobo devant le zoo 16h30 - 2000 F&#10;Carrefour Azur 16h40 - 2000 F&#10;Mairie 16h50 - 1500 F&#10;Agripac 17h - 1500 F&#10;&#10;Yopougon : Siporex, Yopougon Palais, Lubafrique&#10;Prix 2500 F"></textarea>
            <div><button type="button" class="cti-btn primaire" x-on:click="analyser()">Analyser le texte</button></div>
        </div>
    </details>

    {{-- 2. L'aperçu, modifiable --}}
    <template x-if="resultat">
        <div style="display:grid;gap:.6rem">
            <template x-if="resultat.blocs.length > 1">
                <label class="cti-ligne"><span class="cti-petit" style="white-space:nowrap" x-text="config.mode === 'evenement' ? 'Événements trouvés :' : 'Ce document contient plusieurs événements :'"></span>
                    <select x-model.number="blocChoisi" x-show="config.mode !== 'evenement'">
                        <template x-for="(b, i) in resultat.blocs" :key="i"><option :value="i" x-text="(b.titre || 'Sans titre') + (b.date ? ' · ' + b.date : '') + ' · ' + b.departs.length + ' départ(s)'"></option></template>
                    </select>
                    <span x-show="config.mode === 'evenement'" class="cti-petit" x-text="resultat.blocs.map(b => b.titre || 'Sans titre').join(', ') + ' : chacun sera créé en brouillon.'"></span>
                </label>
            </template>

            <div class="cti-puces">
                <span class="cti-puce" x-text="departs().length + ' départ' + (departs().length > 1 ? 's' : '')"></span>
                <span class="cti-puce" x-text="compte().arrets + ' arrêt' + (compte().arrets > 1 ? 's' : '')"></span>
                <span class="cti-puce ok" x-show="compte().connus" x-text="compte().connus + ' déjà connu' + (compte().connus > 1 ? 's' : '')"></span>
                <span class="cti-puce" x-show="compte().nouveaux" x-text="compte().nouveaux > 1 ? compte().nouveaux + ' nouveaux arrêts (seront créés)' : '1 nouvel arrêt (sera créé)'"></span>
                <span class="cti-puce alerte" x-show="compte().sansPrix" x-text="compte().sansPrix + ' sans prix (prix par défaut ci-dessous)'"></span>
            </div>

            <template x-for="(d, di) in departs()" :key="d._id">
                <div class="cti-carte">
                    <div class="cti-tete">
                        <input type="text" x-model="d.nom" x-on:input.debounce.300ms="sync()" aria-label="Nom du départ">
                        <span class="cti-petit" x-text="d.arrets.length + ' arrêt' + (d.arrets.length > 1 ? 's' : '')"></span>
                        <template x-if="d.itineraire">
                            <span class="cti-suggestion">Ressemble à « <span x-text="d.itineraire.nom"></span> »
                                <button type="button" class="cti-btn" style="padding:.1rem .4rem" x-on:click="reprendre(d)">Reprendre ses prix</button></span>
                        </template>
                        <span style="flex:1"></span>
                        <button type="button" class="cti-mini" title="Monter" x-show="di > 0" x-on:click="deplacer(departs(), di, -1)">↑</button>
                        <button type="button" class="cti-mini" title="Descendre" x-show="di < departs().length - 1" x-on:click="deplacer(departs(), di, 1)">↓</button>
                        <button type="button" class="cti-btn danger" x-on:click="departs().splice(di, 1); sync()">Retirer</button>
                    </div>
                    <table class="cti-table">
                        <thead><tr><th></th><th>Arrêt</th><th style="width:7.5rem">Prix (F)</th><th style="width:6.5rem">Heure</th><th class="opt">Point de rendez-vous</th><th style="width:4.5rem"></th></tr></thead>
                        <tbody>
                            <template x-for="(a, ai) in d.arrets" :key="a._id">
                                <tr>
                                    <td class="num" x-text="ai + 1"></td>
                                    <td class="nom"><div class="cti-ligne" style="flex-wrap:nowrap">
                                        <input type="text" x-model="a.nom" x-on:change="reconnaitre(a); sync()" aria-label="Arrêt">
                                        <span class="cti-etat" :class="a.connu ? 'connu' : 'nouveau'" x-text="a.connu ? 'connu' : 'nouveau'" :title="a.connu ? 'Arrêt déjà enregistré' : 'Sera créé avec ce prix'"></span>
                                    </div></td>
                                    <td :class="{ manque: a.prix === null || a.prix === '' }"><input type="number" min="0" step="25" inputmode="numeric" x-model.number="a.prix" x-on:input.debounce.300ms="sync()" placeholder="—" aria-label="Prix"></td>
                                    <td><input type="time" x-model="a.heure" x-on:change="sync()" aria-label="Heure"></td>
                                    <td class="opt"><input type="text" x-model="a.rdv" x-on:input.debounce.300ms="sync()" placeholder="ex. devant le zoo" aria-label="Point de rendez-vous"></td>
                                    <td class="act" style="white-space:nowrap">
                                        <button type="button" class="cti-mini" title="Monter" x-show="ai > 0" x-on:click="deplacer(d.arrets, ai, -1)">↑</button>
                                        <button type="button" class="cti-mini" title="Descendre" x-show="ai < d.arrets.length - 1" x-on:click="deplacer(d.arrets, ai, 1)">↓</button>
                                        <button type="button" class="cti-mini" title="Supprimer l’arrêt" x-on:click="d.arrets.splice(ai, 1); sync()">✕</button>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                    <div style="padding:.4rem .6rem"><button type="button" class="cti-btn" x-on:click="ajouterArret(d)">+ Arrêt</button></div>
                </div>
            </template>
            <div class="cti-ligne">
                <button type="button" class="cti-btn" x-on:click="ajouterDepart()">+ Départ</button>
                <span class="cti-petit">Corrigez ici avant de valider : rien n’est créé tant que vous n’avez pas cliqué sur le bouton en bas.</span>
            </div>
            <template x-if="resultat.ignorees.length">
                <details><summary class="cti-petit" style="cursor:pointer" x-text="resultat.ignorees.length + ' ligne(s) non utilisée(s) (titres, destination…)'"></summary>
                    <ul class="cti-petit" style="margin:.3rem 0 0 1rem;list-style:disc"><template x-for="l in resultat.ignorees"><li x-text="l"></li></template></ul>
                </details>
            </template>
        </div>
    </template>
</div>

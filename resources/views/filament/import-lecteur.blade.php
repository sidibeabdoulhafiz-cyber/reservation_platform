@php $base = \Illuminate\Support\Str::beforeLast($getStatePath(), '.'); @endphp
<div x-data="{
        etat: '', pct: 0, nom: '',
        async lire(f) {
            if (!f) return;
            this.nom = f.name; this.pct = 0;
            const ok = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];
            if (!ok.includes(f.type) || f.size > 15 * 1024 * 1024) { this.etat = 'Fichier non accepté (PDF, JPG, PNG ou WebP, 15 Mo max).'; return; }
            try {
                if (!window.CtOcr) await new Promise((r, k) => { const s = document.createElement('script'); s.src = '/js/cotatrans-ocr.js'; s.onload = r; s.onerror = k; document.head.appendChild(s); });
                if (f.type === 'application/pdf') {
                    this.etat = 'Lecture du PDF…';
                    $wire.set('{{ $base }}.texte', await window.CtOcr.lirePdf(f));
                    this.etat = 'PDF lu : vérifiez le texte ci-dessous, puis « Lire et préparer ».';
                } else {
                    this.etat = 'Lecture de l’image (OCR)… 10 à 40 secondes';
                    const lignes = await window.CtOcr.lireImage(f, (p) => this.pct = Math.round(p * 100));
                    const a = window.CtOcr.analyserAffiche(lignes);
                    if (a.titre) $wire.set('{{ $base }}.titre', a.titre);
                    if (a.jour) $wire.set('{{ $base }}.jour', a.jour);
                    if (a.heure) $wire.set('{{ $base }}.heure', a.heure);
                    if (a.lieu) $wire.set('{{ $base }}.lieu', a.lieu);
                    $wire.set('{{ $base }}.texte', [...new Set(lignes.sort((x, y) => x.y - y.y).map((l) => l.texte))].join('\n'));
                    $wire.upload('affiche', f, () => {}, () => { this.etat = 'Affiche non enregistrée (envoi impossible).'; });
                    this.etat = 'Image lue. Vérifiez et complétez les champs (un titre en forme de logo ne se lit pas toujours).';
                }
            } catch (e) { this.etat = 'Lecture impossible sur cet appareil : collez le texte ou remplissez les champs.'; }
        }
    }" class="space-y-2">
    <label class="flex cursor-pointer items-center justify-center gap-2 rounded-xl border border-dashed border-gray-300 px-4 py-5 text-sm font-medium hover:bg-gray-50 dark:border-white/20 dark:hover:bg-white/5">
        <x-filament::icon icon="heroicon-o-document-arrow-up" class="h-5 w-5" />
        <span x-text="nom || 'Choisir un PDF ou une affiche (image)'"></span>
        <input type="file" class="sr-only" accept="application/pdf,image/jpeg,image/png,image/webp" x-on:change="lire($event.target.files[0])">
    </label>
    <div x-show="etat" class="text-sm text-gray-600 dark:text-gray-300">
        <span x-text="etat"></span>
        <div x-show="pct > 0 && pct < 100" class="mt-1 h-1.5 w-full overflow-hidden rounded bg-gray-200"><div class="h-full bg-primary-500" :style="'width:' + pct + '%'"></div></div>
    </div>
    <p class="text-xs text-gray-500">Lecture faite dans votre navigateur (OCR Tesseract.js et pdf.js). Le document n’est envoyé nulle part, sauf l’affiche si vous la choisissez comme image de l’événement.</p>
</div>

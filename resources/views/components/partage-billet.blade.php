@props(['billet'])
@php $pdf = $billet->lienPublic('billet.pdf'); @endphp
{{-- Envoyer UN billet : le fichier PDF (partage du téléphone), ou un lien personnel sur WhatsApp. --}}
<div {{ $attributes->merge(['class' => 'partage-billet']) }}
     x-data="{ occupe: false, info: '', fichier: null,
               charger() { return this.fichier ??= fetch(@js($pdf)).then(r => { if (! r.ok) throw new Error(); return r.blob(); }).then(b => new File([b], @js($billet->nomFichier()), { type: 'application/pdf' })).catch(e => { this.fichier = null; throw e; }); },
               telecharger(f) { const u = URL.createObjectURL(f), a = document.createElement('a'); a.href = u; a.download = f.name; document.body.appendChild(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(u), 10000); },
               async envoyer() {
                   if (this.occupe) return;
                   this.occupe = true; this.info = '';
                   try {
                       const f = await this.charger();
                       if (navigator.canShare && navigator.canShare({ files: [f] })) {
                           try { await navigator.share({ files: [f], title: f.name }); } catch (e) { if (e.name === 'NotAllowedError') this.info = 'Votre PDF est prêt. Touchez encore « Envoyer le PDF ».'; else if (e.name !== 'AbortError') { this.telecharger(f); this.info = 'PDF enregistré : joignez-le dans WhatsApp ou un e-mail.'; } }
                       } else { this.telecharger(f); this.info = 'PDF enregistré : joignez-le dans WhatsApp ou un e-mail.'; }
                   } catch (e) { this.info = 'Le PDF n’a pas pu être chargé. Vérifiez votre connexion et réessayez.'; }
                   this.occupe = false;
               } }">
    <a class="btn btn-wa btn-sm" href="{{ $billet->lienWhatsapp() }}" target="_blank" rel="noopener"><x-social name="whatsapp" size="16" /> WhatsApp</a>
    <button type="button" class="btn btn-ghost btn-sm" x-on:pointerdown="charger().catch(() => {})" x-on:click="envoyer()" :disabled="occupe"><x-ico name="share" size="16" /> <span x-text="occupe ? 'Préparation…' : 'Envoyer le PDF'">Envoyer le PDF</span></button>
    <p class="hint" x-show="info" x-cloak x-text="info" role="status"></p>
</div>

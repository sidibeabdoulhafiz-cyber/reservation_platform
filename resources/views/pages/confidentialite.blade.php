<x-layouts.site title="Confidentialité et cookies" description="Comment CotaTrans protège vos données personnelles et utilise les cookies : réservation, paiement, billets, mesure d’audience.">
    <article class="medium legal">
        <h1>Confidentialité et cookies</h1>
        <p class="lead-txt">CotaTrans collecte uniquement les informations nécessaires pour organiser votre transport et vous envoyer vos billets.</p>

        <h2>Données que nous utilisons</h2>
        <ul>
            <li><b>Compte :</b> nom, e-mail, téléphone, pour créer votre compte, vous envoyer vos billets et les rappels de départ.</li>
            <li><b>Réservation :</b> événement, arrêt, noms des passagers et, si vous le donnez, leur numéro WhatsApp, pour éditer un billet QR par passager et préparer la liste de bord.</li>
            <li><b>Paiement :</b> capture du reçu, montant et ID de transaction, pour vérifier votre paiement. Nous ne stockons aucun code secret Mobile Money.</li>
            <li><b>Remerciements et offres :</b> après un voyage, nous pouvons vous écrire pour vous remercier et vous présenter nos services. Un lien dans chaque e-mail permet de ne plus les recevoir.</li>
            <li><b>Avis :</b> votre note, votre commentaire et votre photo si vous en ajoutez une. Ils ne sont affichés sur le site qu’avec votre accord, avec votre prénom et l’initiale de votre nom.</li>
            <li><b>Discussion avec l’agent de bord :</b> les messages échangés pour votre voyage. L’agent de votre départ et l’équipe CotaTrans peuvent les lire, jamais les autres passagers. Chacun voit si l’autre est en ligne et l’heure de son dernier passage.</li>
            <li><b>Messages :</b> le contenu des formulaires « Organisateurs » et « Nous contacter », pour vous répondre.</li>
        </ul>
        <p>Ces données ne sont jamais vendues. Elles sont partagées uniquement avec les prestataires qui nous permettent de faire fonctionner le service (hébergement, envoi des e-mails), tenus à la confidentialité, et avec l’agent de bord pour le contrôle des billets.</p>

        <h2 id="cookies">Cookies</h2>
        <p><b>Cookies indispensables (toujours actifs) :</b> ils maintiennent votre connexion, sécurisent les formulaires et conservent votre réservation en cours. Sans eux, le site ne peut pas fonctionner.</p>
        <p><b>Cookies de mesure d’audience (facultatifs) :</b> s’ils sont activés, ils nous aident à comprendre la fréquentation du site et à mesurer l’efficacité de nos publicités. Ils ne sont déposés qu’avec votre accord, et vous pouvez changer d’avis à tout moment.</p>
        <p><button type="button" class="btn btn-ghost" onclick="window.dispatchEvent(new CustomEvent('ct-cookies'))">Gérer mes cookies</button></p>
        <p class="hint">Vous pouvez aussi supprimer les cookies à tout moment depuis les réglages de votre navigateur.</p>

        <h2>Vos droits</h2>
        <p>Vous pouvez consulter, corriger ou supprimer vos données depuis votre <a href="{{ route('profile.edit') }}">profil</a>, ou en nous écrivant via la page <a href="{{ route('contact') }}">Nous contacter</a>.</p>
    </article>
    <style>
        .legal h1 { color: var(--brand); }
        .legal h2 { margin-top: 30px; color: var(--fg); font-size: 1.3rem; }
        .legal ul { padding-left: 20px; display: grid; gap: 8px; }
        .legal p, .legal li { color: #334155; }
        .lead-txt { color: var(--muted); font-size: 1.08rem; }
    </style>
</x-layouts.site>

@if (($exception ?? null)?->getPrevious() instanceof \Illuminate\Routing\Exceptions\InvalidSignatureException || ($exception ?? null) instanceof \Illuminate\Routing\Exceptions\InvalidSignatureException)
@include('errors.cotatrans', ['code' => '403', 'titre' => 'Ce lien n’est plus valide', 'texte' => 'Ouvrez le dernier lien reçu de CotaTrans. S’il ne marche pas, écrivez-nous : nous vous en envoyons un nouveau.', 'recharger' => ''])
@else
@include('errors.cotatrans', ['code' => '403', 'titre' => 'Accès refusé', 'texte' => 'Cette page est réservée. Connectez-vous avec le bon compte ou revenez à l’accueil.', 'recharger' => ''])
@endif

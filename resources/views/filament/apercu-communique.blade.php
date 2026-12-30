{{-- Aucun script ne peut tourner dans ce cadre (pas de « allow-scripts ») ; « allow-same-origin » sert à charger le logo. --}}
<iframe title="Aperçu de l’e-mail" sandbox="allow-same-origin" srcdoc="{{ $html }}" style="width:100%;height:min(65vh,640px);border:0;border-radius:12px;background:#fff"></iframe>

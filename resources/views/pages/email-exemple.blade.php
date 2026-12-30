<x-layouts.site title="E-mail d’exemple" :noindex="true">
    <section class="panel" style="max-width:560px;margin:24px auto;text-align:center">
        <h1 style="font-size:1.6rem">Ce bouton marche</h1>
        <p>Vous avez ouvert un <b>e-mail d’exemple</b>. Chez le client, ce bouton ouvre sa page personnelle.</p>
        <p class="hint" style="margin-bottom:18px">Rien n’a été enregistré.</p>
        <a class="btn btn-ghost" href="{{ route('home') }}">Aller à l’accueil</a>
    </section>
</x-layouts.site>

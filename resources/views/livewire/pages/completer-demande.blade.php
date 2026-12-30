<div class="page-form">
    <section class="form-intro">
        <h1>Complétez votre demande</h1>
        <p class="lead-txt">Bonjour {{ \Illuminate\Support\Str::of($m->nom)->trim()->before(' ') }}. Vos réponses déjà données sont remplies. Ajoutez ce qui manque, puis envoyez : nous pourrons préparer votre prix.</p>
        <p class="hint">Deux minutes, sans compte. Aucun engagement.</p>
    </section>

    <section class="panel form-card">
        @if ($exemple)<p class="alert" role="note"><span><b>Exemple :</b> voici la page du client. Rien n’est enregistré.</span></p>@endif
        @if ($envoye)
            <div class="done" role="status">
                <span class="done-ico"><x-ico name="check-circle" size="34" /></span>
                <h2>Merci, votre demande est complétée</h2>
                <p>Notre équipe vérifie le véhicule disponible, puis vous envoie le prix par e-mail ou par téléphone.</p>
                <a href="{{ route('home') }}" class="btn btn-ghost">Retour à l’accueil</a>
            </div>
        @elseif (! $ouverte)
            <h2>Cette demande est fermée</h2>
            <p>Sa date est passée ou notre équipe l’a déjà traitée. <a href="{{ route('contact') }}">Écrivez-nous</a> si vous avez une question, ou <a href="{{ route('organisateurs') }}">faites une nouvelle demande</a>.</p>
        @else
            <form wire:submit="enregistrer" novalidate>
                @include('livewire.pages.partials.champs-trajet')
                <button type="submit" class="cta center" wire:loading.attr="disabled" wire:target="enregistrer">
                    <span wire:loading.remove wire:target="enregistrer">Envoyer mes réponses</span>
                    <span wire:loading wire:target="enregistrer">Envoi…</span>
                </button>
            </form>
        @endif
    </section>
    @include('livewire.pages.partials.form-styles')
</div>

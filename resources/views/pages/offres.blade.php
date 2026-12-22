<x-layouts.site title="E-mails CotaTrans" :noindex="true">
    <div class="narrow">
        <section class="panel" style="text-align:center;margin-top:20px">
            @if ($refuse)
                <h1 style="font-size:1.5rem">C’est noté</h1>
                <p>Vous ne recevrez plus nos remerciements et nos offres. Vos billets et vos rappels de départ continuent d’arriver.</p>
            @else
                <h1 style="font-size:1.5rem">Ne plus recevoir nos offres ?</h1>
                <p>Vous recevrez toujours vos billets et vos rappels de départ.</p>
            @endif
            <form method="POST" action="{{ request()->fullUrl() }}">
                @csrf
                <input type="hidden" name="recevoir" value="{{ $refuse ? 1 : 0 }}">
                <button type="submit" class="btn {{ $refuse ? 'btn-ghost' : '' }}">{{ $refuse ? 'Recevoir à nouveau ces e-mails' : 'Ne plus recevoir ces e-mails' }}</button>
            </form>
        </section>
    </div>
</x-layouts.site>

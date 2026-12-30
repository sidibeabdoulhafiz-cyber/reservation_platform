<x-filament-panels::page>
    <style>
        .tem { display: grid; gap: 24px; } .tem > * { min-width: 0; }
        @media (min-width: 1280px) { .tem { grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: start; } }
        .tem ul { margin: 0; padding: 0; list-style: none; }
        .tem li { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px 16px; padding: 12px 0; border-top: 1px solid rgba(128,128,128,.22); }
        .tem li:first-child { border-top: 0; padding-top: 0; } .tem li > div:first-child { flex: 1 1 200px; min-width: 0; }
        .tem small { display: block; font-size: .85rem; opacity: .75; } .tem .act { display: flex; gap: 8px; } .tem .act button { min-height: 44px; }
    </style>
    <p style="margin:0">Les exemples partent à <b>{{ auth()->user()->email }}</b>. Leur objet commence par « [Exemple] ». Pour un message que vous écrivez vous-même, utilisez « M’envoyer un exemple » dans sa fenêtre d’envoi.</p>
    <div class="tem">
        @foreach (\App\Support\ExemplesEmails::liste() as $groupe => $emails)
            <x-filament::section :heading="$groupe">
                <ul>
                    @foreach ($emails as $cle => [$nom, $quand])
                        <li wire:key="em-{{ $cle }}">
                            <div><b>{{ $nom }}</b><small>{{ $quand }}</small></div>
                            <div class="act">{{ ($this->voirAction)(['cle' => $cle]) }}{{ ($this->recevoirAction)(['cle' => $cle]) }}</div>
                        </li>
                    @endforeach
                </ul>
            </x-filament::section>
        @endforeach
    </div>
</x-filament-panels::page>

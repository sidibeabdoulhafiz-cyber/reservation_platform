@php
    $roles = ['client' => 'Client', 'controleur' => 'Contrôleur', 'admin' => 'Administrateur'];
    $f = fn ($d) => $d ? $d->format('d/m/Y H:i') : '—';
@endphp
<div class="space-y-6 text-sm">
    <section>
        <h3 class="font-semibold mb-2">Identité</h3>
        <dl class="grid grid-cols-2 gap-x-6 gap-y-2">
            <div><dt class="text-gray-500">Nom</dt><dd>{{ $u->name }}</dd></div>
            <div><dt class="text-gray-500">E-mail</dt><dd>{{ $u->email }}</dd></div>
            <div><dt class="text-gray-500">Téléphone</dt><dd>{{ $u->tel ?: '—' }}</dd></div>
            <div><dt class="text-gray-500">Rôle</dt><dd>{{ $roles[$u->role] ?? $u->role }}</dd></div>
        </dl>
    </section>
    <section>
        <h3 class="font-semibold mb-2">Dates</h3>
        <dl class="grid grid-cols-3 gap-x-6 gap-y-2">
            <div><dt class="text-gray-500">Créé le</dt><dd>{{ $f($u->created_at) }}</dd></div>
            <div><dt class="text-gray-500">Modifié le</dt><dd>{{ $f($u->updated_at) }}</dd></div>
            <div><dt class="text-gray-500">E-mail vérifié le</dt><dd>{{ $u->email_verified_at ? $f($u->email_verified_at) : 'Pas encore' }}</dd></div>
        </dl>
    </section>
    <section>
        <h3 class="font-semibold mb-2">Sécurité</h3>
        <dl class="grid grid-cols-2 gap-x-6 gap-y-2">
            <div><dt class="text-gray-500">Compte</dt><dd>{{ $u->actif ? 'Actif' : 'Désactivé' }}</dd></div>
            <div><dt class="text-gray-500">Double authentification</dt><dd>{{ filled($u->getAppAuthenticationSecret()) ? 'Activée' : 'Non activée' }}</dd></div>
        </dl>
    </section>
    <section>
        <h3 class="font-semibold mb-2">Activité</h3>
        <dl class="grid grid-cols-3 gap-x-6 gap-y-2">
            <div><dt class="text-gray-500">Réservations</dt><dd>{{ $nbReservations }}</dd></div>
            <div><dt class="text-gray-500">Trajets payés</dt><dd>{{ $nbTrajets }}</dd></div>
            <div><dt class="text-gray-500">Total payé</dt><dd>{{ number_format($totalPaye, 0, ',', ' ') }} FCFA</dd></div>
        </dl>
        <h4 class="font-medium mt-3 mb-1">Dernières réservations</h4>
        @forelse ($dernieres as $r)
            <p>{{ $r->ref }} · {{ number_format((int) $r->montant, 0, ',', ' ') }} FCFA · {{ $r->created_at->format('d/m/Y') }}</p>
        @empty
            <p class="text-gray-500">Aucune réservation</p>
        @endforelse
    </section>
</div>

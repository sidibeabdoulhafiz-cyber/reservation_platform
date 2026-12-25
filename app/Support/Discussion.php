<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\Alerte;
use App\Models\Depart;
use App\Models\MessageVoyage;
use App\Models\PushAbonnement;
use App\Models\Reservation;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Discussion privée entre un client et l'agent de bord de son départ. Un client ne voit jamais les autres clients.
 * Sans agent désigné, les messages arrivent aux administrateurs.
 */
final class Discussion
{
    public const LONGUEUR = 1000;

    public static function active(): bool
    {
        return (string) Setting::get('discussion_active', '1') === '1';
    }

    /** Écriture possible jusqu'à 24 h après la fin du voyage. */
    public static function ouverte(Depart $d): bool
    {
        return self::active() && $d->statut !== 'annule' && ($d->retour_at ?? $d->depart_at)->copy()->addHours(24)->isFuture();
    }

    /** @return 'client'|'agent'|null rôle de cette personne dans la discussion de ce client pour ce départ */
    public static function role(User $qui, Depart $d, User $client): ?string
    {
        if (! self::active()) {
            return null;
        }
        if ($qui->is($client)) {
            return self::participe($d, $client) ? 'client' : null;
        }

        return self::estAgent($qui, $d) && (self::participe($d, $client) || self::fil($d->id, $client->id)->exists()) ? 'agent' : null;
    }

    public static function estAgent(User $qui, Depart $d): bool
    {
        return $qui->peutScanner() && ($qui->estAdmin() || in_array((int) $qui->id, $d->idsControleurs(), true));
    }

    public static function participe(Depart $d, User $client): bool
    {
        return Reservation::where('depart_id', $d->id)->where('user_id', $client->id)->attendues()->dansLeVehicule()->exists();
    }

    /** Retire les caractères invisibles qui servent à piéger un texte (commandes, sens d'écriture inversé). Les émojis restent. */
    public static function propre(string $texte): string
    {
        return trim((string) preg_replace('/[\x{0000}-\x{0008}\x{000B}-\x{001F}\x{007F}-\x{009F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', str_replace(["\r\n", "\r"], "\n", $texte)));
    }

    public static function fil(int $depart, int $client): Builder
    {
        return MessageVoyage::where('depart_id', $depart)->where('client_id', $client);
    }

    public static function envoyer(Depart $d, User $client, User $auteur, bool $deClient, string $texte, string $uuid): MessageVoyage
    {
        $m = MessageVoyage::createOrFirst(['auteur_id' => $auteur->id, 'uuid' => $uuid],
            ['depart_id' => $d->id, 'client_id' => $client->id, 'de_client' => $deClient, 'texte' => $texte]);
        abort_unless((int) $m->depart_id === (int) $d->id && (int) $m->client_id === (int) $client->id, 409);
        if ($m->wasRecentlyCreated) {
            // Après la réponse : l'envoi reste instantané, même si le service de notifications est lent.
            defer(fn () => self::prevenir($d, collect([$m])));
        }

        return $m;
    }

    /** Le même message à chaque client du départ, dans sa discussion privée. @return int nombre de clients */
    public static function envoyerATous(Depart $d, User $agent, string $texte): int
    {
        $lot = (string) Str::uuid();
        $messages = Reservation::where('depart_id', $d->id)->attendues()->dansLeVehicule()->whereNotNull('user_id')->distinct()->pluck('user_id')
            ->map(fn ($id) => MessageVoyage::create(['depart_id' => $d->id, 'client_id' => $id, 'auteur_id' => $agent->id, 'de_client' => false, 'a_tous' => true, 'texte' => $texte, 'uuid' => $lot.'-'.$id]));
        if ($messages->isNotEmpty()) {
            Audit::noter('discussion.a_tous', 'Message envoyé à tous les clients du départ '.$d->nom, $d, ['clients' => $messages->count()], null, $agent);
            defer(fn () => self::prevenir($d, $messages));
        }

        return $messages->count();
    }

    /** Les messages de l'autre deviennent lus. Un administrateur qui regarde ne les marque pas à la place de l'agent. */
    public static function lire(Depart $d, User $client, User $qui, string $role): void
    {
        if ($role === 'agent' && $d->idsControleurs() !== [] && ! in_array((int) $qui->id, $d->idsControleurs(), true)) {
            return;
        }
        self::fil($d->id, $client->id)->where('de_client', $role === 'agent')->whereNull('lu_at')->update(['lu_at' => now()]);
    }

    public static function lien(Depart|int $d, User|int $client, bool $pourClient): string
    {
        return $pourClient ? route('discussion', $d) : route('controle.discussion', [$d, $client]);
    }

    /** Messages non lus par ce client, pour ses voyages en cours. */
    public static function nonLusClient(User $client): int
    {
        return self::compter(fn () => MessageVoyage::where('client_id', $client->id)->where('de_client', false)->whereNull('lu_at')->whereHas('depart', self::enCours(...))->count());
    }

    /** Messages des clients qui attendent une réponse : ceux de ses départs, ou des départs sans agent pour un administrateur. */
    public static function nonLusAgent(User $agent): int
    {
        return self::compter(fn () => MessageVoyage::where('de_client', true)->whereNull('lu_at')->whereHas('depart', fn ($q) => self::enCours($q)
            ->where(fn ($w) => $w->confieA($agent->id)->when($agent->estAdmin(), fn ($x) => $x->orWhere(fn ($y) => $y->whereNull('controleur_id')->whereNull('controleur2_id')))))->count());
    }

    private static function enCours(Builder $q): Builder
    {
        return $q->where('statut', '!=', 'annule')->whereRaw('coalesce(retour_at, depart_at) >= ?', [now()->subHours(24)]);
    }

    /** Affiché sur chaque page : une panne ici ne doit jamais empêcher la page de s'ouvrir. */
    private static function compter(\Closure $n): int
    {
        return self::active() ? (int) rescue($n, 0, false) : 0;
    }

    /** Les personnes en face : l'agent (ou les administrateurs sans agent désigné) pour un client, le client pour un agent. @return list<int> */
    public static function enFace(Depart $d, User $client, string $role): array
    {
        return $role === 'agent' ? [$client->id] : self::agents($d)->modelKeys();
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, User> */
    private static function agents(Depart $d): \Illuminate\Database\Eloquent\Collection
    {
        return User::where(fn ($q) => $d->idsControleurs() !== [] ? $q->whereKey($d->idsControleurs()) : $q->where('role', UserRole::Admin->value))->where('actif', true)->get();
    }

    /** @return array{la: bool, vu: ?string, alerte: bool} alerte : une notification part vraiment vers son appareil */
    public static function presence(Depart $d, User $client, string $role): array
    {
        $ids = self::enFace($d, $client, $role);
        $etat = Presence::etat($ids);

        return $etat + ['alerte' => ! $etat['la'] && Alertes::actives() && Alertes::pushDisponible()
            && PushAbonnement::whereIn('user_id', User::whereKey($ids)->where('alertes_actives', true)->select('id'))->exists()];
    }

    public static function present(Depart|int $d, int $client, int $qui): string
    {
        return 'chat-la:'.($d instanceof Depart ? $d->id : $d).':'.$client.':'.$qui;
    }

    /** @param Collection<int, MessageVoyage> $messages */
    private static function prevenir(Depart $d, Collection $messages): void
    {
        $agents = null;
        $envois = [];
        foreach (\Illuminate\Database\Eloquent\Collection::make($messages)->loadMissing(['client', 'auteur']) as $m) {
            $agents ??= $m->de_client ? self::agents($d) : collect();
            $titre = $m->de_client ? ($m->client?->name ?? 'Client') : ($m->auteur?->estAdmin() ? 'Équipe CotaTrans' : 'Agent de bord').' · '.$d->nom;
            $texte = Str::limit((string) preg_replace('/\s+/u', ' ', $m->texte), 140);
            $url = self::lien($d, $m->client_id, ! $m->de_client);
            $premier = $m->a_tous || self::fil($d->id, $m->client_id)->where('de_client', $m->de_client)->whereNull('lu_at')->where('id', '<', $m->id)->doesntExist();
            foreach ($m->de_client ? $agents : collect([$m->client])->filter() as $u) {
                if (! ($u->alertes_actives ?? true) || ! Alertes::actives() || Cache::has(self::present($d, $m->client_id, $u->id))) {
                    continue;   // il a la discussion sous les yeux
                }
                if ($premier) {
                    rescue(fn () => Alerte::create(['user_id' => $u->id, 'titre' => $titre, 'texte' => $texte, 'url' => $url]));
                }
                $envois[] = ['user' => $u, 'titre' => $titre, 'texte' => $texte, 'url' => $url, 'tag' => 'chat-'.$d->id.'-'.$m->client_id, 'ttl' => 43200];
            }
        }
        Alertes::pousser($envois);
    }
}

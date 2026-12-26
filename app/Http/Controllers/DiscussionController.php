<?php

namespace App\Http\Controllers;

use App\Models\Alerte;
use App\Models\Depart;
use App\Models\MessageVoyage;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Discussion;
use App\Support\Presence;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class DiscussionController extends Controller
{
    private const PAGE = 40;

    public function client(Request $request, Depart $depart): View
    {
        return $this->ecran($request, $depart, $request->user());
    }

    public function agent(Request $request, Depart $depart, User $client): View
    {
        abort_if($request->user()->is($client), 404);

        return $this->ecran($request, $depart, $client);
    }

    private function ecran(Request $request, Depart $depart, User $client): View
    {
        $role = $this->role($request, $depart, $client);
        $moi = $request->user();
        Discussion::lire($depart, $client, $moi, $role);
        Alerte::where('user_id', $moi->id)->where('url', 'like', '%'.parse_url(Discussion::lien($depart, $client, $role === 'client'), PHP_URL_PATH))->whereNull('lu_at')->update(['lu_at' => now()]);
        $depart->load(['controleur', 'controleur2', 'tarifs.zone']);
        $messages = $this->page($depart, $client, null);

        return view('pages.discussion', [
            'depart' => $depart, 'client' => $client, 'role' => $role,
            // Pour l'agent : où ce client monte, sans quitter la discussion.
            'ramassages' => $role === 'agent' ? Reservation::where('depart_id', $depart->id)->where('user_id', $client->id)->attendues()->dansLeVehicule()->with('zone:id,nom')->get()
                ->map(fn (Reservation $r) => $depart->ramassage((int) $r->zone_id, $r->zone?->nom))->filter()->unique()->values() : collect(),
            // Pour reconnaître le client qui écrit aussi sur WhatsApp. Jamais montré à un autre client.
            'tel' => $role === 'agent' ? trim((string) $client->tel) : '',
            'nom' => $role === 'client' ? ($depart->controleurs()->pluck('name')->implode(' et ') ?: 'Équipe CotaTrans') : $client->name,
            'donnees' => [
                'url' => route('discussion.messages', [$depart, $client]),
                'moi' => $moi->id,
                'messages' => $this->lignes($messages, $role, $moi, $this->aDeux($depart)),
                'plus' => $messages->count() === self::PAGE,
                'lu' => $this->dernierLu($depart, $client, $role),
                'ouverte' => Discussion::ouverte($depart),
                'autre' => Discussion::presence($depart, $client, $role),
                'aujourdhui' => now()->toDateString(),
                'habituel' => $depart->idsControleurs() !== [] ? 'Agent de bord' : 'Équipe CotaTrans',   // auteur déjà indiqué en haut de l'écran
            ],
        ]);
    }

    /** Nouveaux messages (apres) ou plus anciens (avant). Appelé toutes les 2 secondes pendant une discussion. */
    public function messages(Request $request, Depart $depart, User $client): JsonResponse
    {
        $role = $this->role($request, $depart, $client);
        $moi = $request->user();
        if ($avant = $request->integer('avant')) {
            $messages = $this->page($depart, $client, $avant);

            return response()->json(['messages' => $this->lignes($messages, $role, $moi, $this->aDeux($depart)), 'plus' => $messages->count() === self::PAGE]);
        }

        if ($request->boolean('quitte')) {   // écran fermé ou verrouillé : les notifications reprennent tout de suite
            Cache::forget(Discussion::present($depart, $client->id, $moi->id));
            Presence::partir($moi, (string) $request->query('e'));

            return response()->json([]);
        }
        $cle = 'chat-ecrit:'.$depart->id.':'.$client->id.':';
        if ($request->boolean('p')) {
            Cache::put(Discussion::present($depart, $client->id, $moi->id), 1, 20);
            Presence::ici($moi, (string) $request->query('e'));
        }
        if ($request->boolean('ecrit')) {
            Cache::put($cle.$role, 1, 6);
        }
        // Un message peut être enregistré juste après un plus récent : on reprend aussi les 15 dernières secondes, l'écran retire les doubles.
        $messages = Discussion::fil($depart->id, $client->id)->with('auteur')
            ->where(fn ($q) => $q->where('id', '>', $request->integer('apres'))->orWhere('created_at', '>=', now()->subSeconds(15)))
            ->orderBy('id')->limit(200)->get();
        if ($messages->contains(fn (MessageVoyage $m) => $m->de_client === ($role === 'agent') && ! $m->lu_at)) {
            Discussion::lire($depart, $client, $moi, $role);
        }

        return response()->json([
            'messages' => $this->lignes($messages, $role, $moi, $this->aDeux($depart)),
            'lu' => $this->dernierLu($depart, $client, $role),
            'ecrit' => Cache::has($cle.($role === 'client' ? 'agent' : 'client')),
            'ouverte' => Discussion::ouverte($depart),
            'autre' => Discussion::presence($depart, $client, $role),
            'aujourdhui' => now()->toDateString(),
        ]);
    }

    public function envoyer(Request $request, Depart $depart, User $client): JsonResponse
    {
        $role = $this->role($request, $depart, $client);
        if (is_string($request->input('texte'))) {
            $request->merge(['texte' => Discussion::propre($request->input('texte'))]);
        }
        $data = $request->validate([
            'texte' => ['required', 'string', 'max:'.Discussion::LONGUEUR],
            'uuid' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{16,40}$/'],
        ]);
        abort_unless(Discussion::ouverte($depart), 403, 'Cette discussion est terminée.');
        $m = Discussion::envoyer($depart, $client, $request->user(), $role === 'client', $data['texte'], $data['uuid']);
        Cache::forget('chat-ecrit:'.$depart->id.':'.$client->id.':'.$role);

        return response()->json(['message' => $this->lignes(collect([$m]), $role, $request->user(), $this->aDeux($depart))[0]]);
    }

    private function aDeux(Depart $d): bool
    {
        return count($d->idsControleurs()) > 1;
    }

    private function role(Request $request, Depart $depart, User $client): string
    {
        $role = Discussion::role($request->user(), $depart, $client);
        abort_unless($role !== null, 404);

        return $role;
    }

    private function page(Depart $d, User $client, ?int $avant): Collection
    {
        return Discussion::fil($d->id, $client->id)->with('auteur')->when($avant, fn ($q) => $q->where('id', '<', $avant))
            ->orderByDesc('id')->limit(self::PAGE)->get()->reverse()->values();
    }

    /** Mon dernier message lu par l'autre : double coche. */
    private function dernierLu(Depart $d, User $client, string $role): int
    {
        return (int) Discussion::fil($d->id, $client->id)->where('de_client', $role === 'client')->whereNotNull('lu_at')->max('id');
    }

    private function lignes(Collection $messages, string $role, User $moi, bool $aDeux): array
    {
        return $messages->map(function (MessageVoyage $m) use ($role, $moi, $aDeux) {
            // À deux contrôleurs, on indique lequel a écrit.
            $equipe = $m->auteur === null || $m->auteur->estAdmin() ? 'Équipe CotaTrans' : ($aDeux ? $m->auteur->name : 'Agent de bord');

            return [
                'id' => $m->id, 'uuid' => $m->uuid, 'cote' => $m->de_client === ($role === 'client') ? 'moi' : 'autre',
                'auteur' => ! $m->de_client && (int) $m->auteur_id !== (int) $moi->id ? $equipe : null,
                'texte' => $m->texte, 'heure' => $m->created_at->format('H:i'), 'jour' => $m->created_at->toDateString(), 'tous' => $m->a_tous && $role === 'agent',
            ];
        })->values()->all();
    }
}

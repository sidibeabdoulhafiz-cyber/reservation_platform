<?php

namespace App\Actions\Messages;

use App\Models\Evenement;
use App\Models\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Crée un événement en brouillon à partir d'une demande (organisateur ou contact).
 * Le trajet du client (départ, arrêts, heures, retour) est repris. L'admin ajoute l'affiche et les prix avant de publier.
 */
class CreerEvenementBrouillon
{
    public function handle(Message $message): Evenement
    {
        return DB::transaction(fn () => $this->creer(Message::whereKey($message->id)->lockForUpdate()->firstOrFail()));
    }

    private function creer(Message $message): Evenement
    {
        if ($message->evenementCree) {
            return $message->evenementCree;
        }

        $titre = Str::limit(trim($message->objet()), 150, '');
        $base = Str::slug($titre) ?: 'evenement';
        $slug = $base;
        $i = 2;
        while (Evenement::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        $description = collect([
            $message->message,
            $message->deroulement,
            $message->organisation ? 'Organisateur : '.$message->organisation : null,
            $message->participants ? 'Participants attendus : '.$message->participants : null,
        ])->filter()->implode("\n\n");

        $evenement = Evenement::create([
            'titre' => $titre,
            'slug' => $slug,
            'categorie' => ['concert' => 'concert', 'festival' => 'festival', 'match' => 'match', 'sortie' => 'sortie', 'soiree' => 'sortie'][$message->type_evenement] ?? self::devinerCategorie($titre.' '.$message->message),
            'description' => $description ?: null,
            'lieu' => $message->lieu ?: 'À préciser',
            'ville' => 'Abidjan',
            'debut_at' => RemplirTrajet::debutAt($message),
            'visibilite' => $message->ouverture === 'prive' ? 'prive' : 'public',
            'statut' => 'brouillon',
        ]);

        $message->update([
            'evenement_id' => $evenement->id,
            'statut' => $message->statut === 'nouveau' ? 'en_cours' : $message->statut,
        ]);

        app(RemplirTrajet::class)->handle($message, $evenement);

        return $evenement;
    }

    public static function devinerCategorie(string $texte): ?string
    {
        $t = Str::lower(Str::ascii($texte));

        return match (true) {
            Str::contains($t, ['match', 'foot', 'can ', 'stade', 'derby', 'basket']) => 'match',
            Str::contains($t, ['festival', 'fest ', 'femua']) => 'festival',
            Str::contains($t, ['concert', 'live', 'showcase', 'tour', 'spectacle']) => 'concert',
            Str::contains($t, ['soiree', 'journee', 'retro', 'plage', 'sortie', 'excursion', 'gala']) => 'sortie',
            default => null,
        };
    }
}

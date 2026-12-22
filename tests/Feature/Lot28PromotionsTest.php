<?php

namespace Tests\Feature;

use App\Actions\Reservations\CreateReservation;
use App\Filament\Resources\Promotions\Pages\CreatePromotion;
use App\Filament\Resources\Promotions\Pages\ListPromotions;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Itineraire;
use App\Models\Promotion;
use App\Models\User;
use App\Models\Zone;
use App\Support\Tarification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** Lot 28 — Promotions : prix calculés à la volée, jamais écrits, figés dans la réservation. */
class Lot28PromotionsTest extends TestCase
{
    use RefreshDatabase;

    private Evenement $e;

    private Depart $abobo;

    private Depart $cocody;

    private Itineraire $itiAbobo;

    protected function setUp(): void
    {
        parent::setUp();
        Tarification::oublier();
        $this->e = Evenement::create(['titre' => 'Himra', 'slug' => 'himra', 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => now()->addDays(10), 'statut' => 'publie']);
        $this->itiAbobo = Itineraire::create(['nom' => 'Abobo', 'commune_depart' => 'Abobo', 'empreinte' => 'x1']);
        $this->abobo = $this->depart('Abobo', ['Arrêt A' => 3500, 'Arrêt B' => 4000, 'Arrêt C' => 4500], $this->itiAbobo->id);
        $this->cocody = $this->depart('Cocody', ['Riviera 2' => 3000, 'Arrêt B' => 4000]);
    }

    private function depart(string $commune, array $arrets, ?int $itineraireId = null): Depart
    {
        $d = Depart::create(['evenement_id' => $this->e->id, 'itineraire_id' => $itineraireId, 'commune_depart' => $commune, 'depart_at' => now()->addDays(10)->setTime(14, 0), 'places_total' => 30, 'places_reservees' => 0, 'max_par_commande' => 8, 'statut' => 'ouvert']);
        $i = 0;
        foreach ($arrets as $nom => $prix) {
            $z = Zone::firstOrCreate(['nom' => $nom], ['prix_defaut' => $prix, 'actif' => true]);
            $d->tarifs()->create(['zone_id' => $z->id, 'ordre' => $i++, 'principal' => $i === 1, 'prix' => $prix, 'actif' => true]);
        }

        return $d;
    }

    private function promo(array $champs): Promotion
    {
        $p = Promotion::create($champs + ['nom' => 'Promo', 'type_reduction' => 'montant', 'valeur' => 500, 'portee' => 'itineraire',
            'debut_at' => now()->subHour(), 'fin_at' => now()->addDays(3), 'etat' => 'publiee']);
        Tarification::oublier();

        return $p;
    }

    private function prix(Depart $d): array
    {
        return $d->fresh()->tarifs()->with('zone')->get()->mapWithKeys(fn ($t) => [$t->zone->nom => $t->prixApplique()])->all();
    }

    public function test_itineraire_complet_moins_500_sans_toucher_aux_prix_de_base(): void
    {
        $this->promo(['portee' => 'itineraire', 'itineraire_ids' => [$this->itiAbobo->id]]);

        $this->assertSame(['Arrêt A' => 3000, 'Arrêt B' => 3500, 'Arrêt C' => 4000], $this->prix($this->abobo));
        $this->assertSame(['Riviera 2' => 3000, 'Arrêt B' => 4000], $this->prix($this->cocody));   // autre itinéraire : inchangé
        $this->assertSame([3500, 4000, 4500], $this->abobo->tarifs()->pluck('prix')->all());       // base intacte
    }

    public function test_commune_en_pourcentage_arrondi_a_la_dizaine_inferieure(): void
    {
        $this->promo(['portee' => 'commune', 'communes' => ['abobo'], 'type_reduction' => 'pourcentage', 'valeur' => 15]);

        // 3500 × 0,85 = 2975 → 2970 ; 4000 → 3400 ; 4500 × 0,85 = 3825 → 3820
        $this->assertSame(['Arrêt A' => 2970, 'Arrêt B' => 3400, 'Arrêt C' => 3820], $this->prix($this->abobo));
        $this->assertSame(['Riviera 2' => 3000, 'Arrêt B' => 4000], $this->prix($this->cocody));
    }

    public function test_arrets_precis_sur_tous_les_departs(): void
    {
        $b = Zone::where('nom', 'Arrêt B')->first();
        $this->promo(['portee' => 'arrets', 'zone_ids' => [$b->id], 'valeur' => 1000]);

        $this->assertSame(3000, $this->prix($this->abobo)['Arrêt B']);
        $this->assertSame(3000, $this->prix($this->cocody)['Arrêt B']);
        $this->assertSame(3500, $this->prix($this->abobo)['Arrêt A']);
    }

    public function test_jamais_nul_ni_negatif_et_pourcentage_borne(): void
    {
        $p = new Promotion(['type_reduction' => 'montant', 'valeur' => 10000]);
        $this->assertSame(Promotion::PRIX_PLANCHER, $p->appliquer(3500));
        $p = new Promotion(['type_reduction' => 'pourcentage', 'valeur' => 100]);
        $this->assertSame(350, $p->appliquer(3500));   // borné à 90 %
    }

    public function test_pas_de_cumul_la_priorite_puis_le_meilleur_prix_l_emporte(): void
    {
        $this->promo(['nom' => 'A', 'portee' => 'commune', 'communes' => ['Abobo'], 'valeur' => 500, 'priorite' => 0]);
        $this->promo(['nom' => 'B', 'portee' => 'commune', 'communes' => ['Abobo'], 'valeur' => 1000, 'priorite' => 0]);
        $this->assertSame(2500, $this->prix($this->abobo)['Arrêt A']);   // même priorité : la plus avantageuse, sans cumul (pas 2000)

        $this->promo(['nom' => 'C', 'portee' => 'commune', 'communes' => ['Abobo'], 'valeur' => 200, 'priorite' => 5]);
        $this->assertSame(3300, $this->prix($this->abobo)['Arrêt A']);   // priorité la plus haute
    }

    public function test_brouillon_desactivee_programmee_et_expiree_ne_changent_rien(): void
    {
        $base = ['portee' => 'itineraire', 'itineraire_ids' => [$this->itiAbobo->id]];
        $this->promo($base + ['etat' => 'brouillon']);
        $this->promo($base + ['etat' => 'desactivee']);
        $prog = $this->promo($base + ['debut_at' => now()->addDay(), 'fin_at' => now()->addDays(2)]);
        $exp = $this->promo($base + ['debut_at' => now()->subDays(3), 'fin_at' => now()->subMinute()]);

        $this->assertSame(3500, $this->prix($this->abobo)['Arrêt A']);
        $this->assertSame('programmee', $prog->statut());
        $this->assertSame('expiree', $exp->statut());

        // Fin automatique : à la date de fin, le prix normal revient sans aucune action.
        Carbon::setTestNow(now()->addDays(1)->addHour());
        Tarification::oublier();
        $this->assertSame(3000, $this->prix($this->abobo)['Arrêt A']);
        Carbon::setTestNow(now()->addDays(2));
        Tarification::oublier();
        $this->assertSame(3500, $this->prix($this->abobo)['Arrêt A']);
        Carbon::setTestNow();
    }

    public function test_limite_a_un_evenement(): void
    {
        $autre = Evenement::create(['titre' => 'Autre', 'slug' => 'autre', 'lieu' => 'S', 'ville' => 'A', 'debut_at' => now()->addDays(5), 'statut' => 'publie']);
        $this->promo(['portee' => 'commune', 'communes' => ['Abobo'], 'evenement_id' => $autre->id]);

        $this->assertSame(3500, $this->prix($this->abobo)['Arrêt A']);
    }

    public function test_la_reservation_garde_le_prix_promo_meme_si_la_promotion_change(): void
    {
        $promo = $this->promo(['portee' => 'itineraire', 'itineraire_ids' => [$this->itiAbobo->id]]);
        $user = User::factory()->create(['role' => 'client', 'actif' => true]);
        $zoneB = Zone::where('nom', 'Arrêt B')->first();

        $r = app(CreateReservation::class)->handle($user, ['type' => 'transport', 'evenement_id' => $this->e->id, 'depart_id' => $this->abobo->id, 'zone_id' => $zoneB->id, 'quantite' => 2]);

        $this->assertSame(3500, $r->prix_unitaire);
        $this->assertSame(4000, $r->prix_initial);
        $this->assertSame(7000, $r->montant);
        $this->assertSame($promo->id, $r->promotion_id);
        $this->assertSame(500, $r->remiseUnitaire());

        $promo->update(['etat' => 'desactivee']);
        $this->assertSame(7000, $r->fresh()->montant);

        // Sans promotion : prix normal, pas de prix barré.
        $r2 = app(CreateReservation::class)->handle($user, ['type' => 'transport', 'evenement_id' => $this->e->id, 'depart_id' => $this->cocody->id, 'zone_id' => $zoneB->id, 'quantite' => 1]);
        $this->assertSame(4000, $r2->montant);
        $this->assertNull($r2->prix_initial);
    }

    public function test_page_evenement_et_accueil_montrent_le_prix_barre(): void
    {
        $this->promo(['nom' => 'Fêtes de fin d’année', 'portee' => 'itineraire', 'itineraire_ids' => [$this->itiAbobo->id]]);

        $this->get('/evenements/himra')->assertOk()
            ->assertSee('Fêtes de fin d’année')
            ->assertSee('<s aria-label="Prix normal">3 500 F</s> 3 000 F', false);
        $this->get('/')->assertOk()->assertSee('Promo −500 F')->assertSee('3 000 FCFA');

        // Récapitulatif : prix normal, remise, puis total réduit (3 500 − 500 = 3 000), jamais la remise comptée deux fois.
        $premier = $this->abobo->tarifs()->orderBy('ordre')->first();
        \Livewire\Livewire::test(\App\Livewire\Reservations\Create::class, ['evenement' => $this->e])
            ->set('depart_id', $this->abobo->id)->set('zone_id', $premier->zone_id)->set('pourMoi', false)->set('quantite', 2)
            ->assertSee('>2 × 3 500 F</span>', false)->assertSee('>7 000 F</span>', false)
            ->assertSee('>−1 000 F<', false)
            ->assertSee('>6 000 FCFA<', false);
    }

    public function test_administration_creer_avec_apercu_et_desactiver(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));

        Livewire::test(CreatePromotion::class)
            ->fillForm([
                'nom' => 'Décembre', 'type_reduction' => 'montant', 'valeur' => 500, 'portee' => 'itineraire',
                'itineraire_ids' => [$this->itiAbobo->id], 'etat' => 'publiee',
                'debut_at' => now()->subMinute()->format('Y-m-d H:i'), 'fin_at' => now()->addDays(5)->format('Y-m-d H:i'),
            ])
            ->assertSee('3 tarifs')->assertSee('3 000 F')
            ->call('create')->assertHasNoFormErrors();

        $p = Promotion::firstWhere('nom', 'Décembre');
        $this->assertSame('active', $p->statut());
        $this->assertNull($p->communes);   // seules les cibles de la portée choisie sont gardées

        Livewire::test(ListPromotions::class)->assertSee('Décembre')->assertSee('Active')
            ->callTableAction('desactiver', $p);
        $this->assertSame('desactivee', $p->fresh()->etat);
        Tarification::oublier();
        $this->assertSame(3500, $this->prix($this->abobo)['Arrêt A']);
    }

    public function test_fin_avant_debut_refusee(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
        Livewire::test(CreatePromotion::class)
            ->fillForm(['nom' => 'X', 'valeur' => 500, 'portee' => 'commune', 'communes' => ['Abobo'], 'etat' => 'publiee',
                'debut_at' => now()->addDays(2)->format('Y-m-d H:i'), 'fin_at' => now()->addDay()->format('Y-m-d H:i')])
            ->call('create')->assertHasFormErrors(['fin_at']);
    }

    public function test_accueil_annonce_la_promotion_en_cours_ou_a_venir(): void
    {
        // Rien à annoncer : brouillon, trop lointaine (> 7 jours), expirée.
        $this->promo(['nom' => 'Brouillon', 'etat' => 'brouillon', 'itineraire_ids' => [$this->itiAbobo->id]]);
        $this->promo(['nom' => 'Lointaine', 'itineraire_ids' => [$this->itiAbobo->id], 'debut_at' => now()->addDays(9), 'fin_at' => now()->addDays(12)]);
        $this->promo(['nom' => 'Finie', 'itineraire_ids' => [$this->itiAbobo->id], 'debut_at' => now()->subDays(3), 'fin_at' => now()->subDay()]);
        $this->get('/')->assertOk()->assertDontSee('data-promo-ruban', false)->assertDontSee('Brouillon')->assertDontSee('Lointaine');

        // À venir dans 2 jours : annoncée, avec le prix qu'on paiera, sans être encore appliquée.
        $bientot = $this->promo(['nom' => 'CotaDay', 'itineraire_ids' => [$this->itiAbobo->id], 'debut_at' => now()->addDays(2), 'fin_at' => now()->addDays(4)]);
        $this->get('/')->assertOk()
            ->assertSee('promo-ruban bientot', false)->assertSee('Promotion à venir')->assertSee('Commence dans')
            ->assertSee('CotaDay : −500 F sur votre trajet')
            ->assertSee('<s aria-label="Prix normal">3 500 F</s> <b>3 000 F</b>', false)
            ->assertSee('La réduction s’applique aux réservations faites pendant cette période.');
        $this->get('/evenements/himra')->assertDontSee('<s aria-label="Prix normal">', false);   // pas encore appliquée

        // Elle commence : l'annonce passe « en cours ».
        $bientot->update(['debut_at' => now()->subMinute()]);
        Tarification::oublier();
        $this->get('/')->assertOk()->assertSee('promo-ruban actif', false)->assertSee('Promotion en cours')->assertSee('Se termine dans')
            ->assertSee('J’en profite');

        // Un événement privé n'est jamais annoncé.
        $this->e->update(['visibilite' => 'prive']);
        $this->get('/')->assertOk()->assertDontSee('data-promo-ruban', false);
    }
}

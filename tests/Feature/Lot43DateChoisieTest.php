<?php

use App\Enums\BilletStatus;
use App\Filament\Resources\Paiements\Pages\ManagePaiements;
use App\Filament\Resources\Reservations\Pages\ManageReservations;
use App\Mail\BilletsConfirmes;
use App\Mail\ReservationCreee;
use App\Models\Billet;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\TypeBillet;
use App\Models\User;
use App\Models\Zone;
use App\Support\PdfBillet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->travelTo('2026-12-20 10:00'));

/** Festival du 25 et du 26 : un car par jour, un billet d'entrée par jour et un pass. */
function festival43(array $jours = ['2026-12-25', '2026-12-26']): array
{
    $e = Evenement::create(['titre' => 'Festival', 'slug' => 'f'.uniqid(), 'lieu' => 'Palais', 'ville' => 'Abidjan', 'debut_at' => '2026-12-25 18:00', 'statut' => 'publie', 'jours' => $jours]);
    $z = Zone::firstOrCreate(['nom' => 'Angré'], ['actif' => true]);
    $car = fn (string $quand) => tap(Depart::create(['evenement_id' => $e->id, 'commune_depart' => 'Cocody', 'depart_at' => $quand, 'retour_apres_min' => 30, 'places_total' => 20, 'places_reservees' => 0, 'max_par_commande' => 6, 'statut' => 'ouvert']),
        fn ($d) => $d->tarifs()->create(['zone_id' => $z->id, 'ordre' => 1, 'principal' => true, 'prix' => 3000, 'actif' => true]));
    $entree = fn (string $nom, ?string $jour) => TypeBillet::create(['evenement_id' => $e->id, 'jour' => $jour, 'nom' => $nom, 'prix' => 5000, 'quota' => 50, 'max_par_commande' => 2, 'actif' => true]);

    return [$e, $z, $car, $entree];
}

function resa43(string $nom, array $champs): Reservation
{
    $u = User::factory()->create(['name' => $nom, 'role' => 'client', 'actif' => true]);
    $r = $u->reservations()->create(['ref' => 'RES-'.strtoupper(substr(uniqid(), -6)), 'type' => isset($champs['depart_id']) ? 'transport' : 'billet', 'quantite' => 1, 'passagers' => [$nom], 'prix_unitaire' => 3000, 'montant' => 3000, 'statut' => 'payee', ...$champs]);
    Billet::create(['reservation_id' => $r->id, 'numero' => 'TR-'.strtoupper(substr(uniqid(), -8)), 'depart_id' => $r->depart_id, 'type_billet_id' => $r->type_billet_id, 'nom_passager' => $nom, 'statut' => BilletStatus::Valide]);

    return $r->fresh();
}

/** Texte lisible du PDF (contenu compressé). */
function textePdf43(Billet $b): string
{
    preg_match('/FlateDecode >>\nstream\n(.*?)\nendstream/s', PdfBillet::pour($b), $m);

    return mb_convert_encoding(gzuncompress($m[1]), 'UTF-8', 'Windows-1252');
}

it('écrit la date choisie sur le billet, le PDF, l’e-mail et la page du client', function () {
    [, $z, $car, $entree] = festival43();
    $r = resa43('Awa Koné', ['depart_id' => $car('2026-12-26 15:00')->id, 'zone_id' => $z->id]);
    $b = $r->billets->sole();

    expect($r->dateVoyage())->toBe('samedi 26 décembre');
    expect(textePdf43($b))->toContain('Samedi 26 décembre 2026')->not->toContain('25 décembre');
    expect((new BilletsConfirmes($r))->render())->toContain('samedi 26 décembre')->not->toContain('25 décembre');
    expect((new ReservationCreee($r))->render())->toContain('samedi 26 décembre');
    expect($b->messagePartage())->toContain('Festival, samedi 26 décembre');
    $this->actingAs($r->user)->get(route('reservations.show', $r))->assertOk()->assertSee('Date choisie')->assertSee('Samedi 26 décembre')->assertDontSee('25 décembre');

    // Un car qui part la veille au soir dessert le jour suivant.
    expect(resa43('Yao', ['depart_id' => $car('2026-12-24 22:00')->id, 'zone_id' => $z->id])->dateVoyage())->toBe('vendredi 25 décembre');
    // Billets d'entrée : un jour précis, ou un pass.
    $s26 = resa43('Fatou', ['type_billet_id' => $entree('Soirée', '2026-12-26')->id]);
    expect($s26->dateVoyage())->toBe('samedi 26 décembre')->and(textePdf43($s26->billets->sole()))->toContain('Samedi 26 décembre');
    expect(resa43('Koffi', ['type_billet_id' => $entree('Pass', null)->id])->dateVoyage())->toStartWith('Pass 2 jours : 25 déc');
});

it('ne change rien pour un événement d’un seul jour', function () {
    [, $z, $car] = festival43([]);
    $r = resa43('Awa Koné', ['depart_id' => $car('2026-12-25 15:00')->id, 'zone_id' => $z->id]);
    expect($r->dateVoyage())->toBe('vendredi 25 décembre à 18h00')->and($r->titreAvecDate())->toBe('Festival')
        ->and(textePdf43($r->billets->sole()))->toContain('Vendredi 25 décembre 2026 à 18h00');
    $this->actingAs($r->user)->get(route('reservations.show', $r))->assertOk()->assertDontSee('Date choisie');
});

it('montre et filtre la date choisie dans l’administration', function () {
    [, $z, $car, $entree] = festival43();
    $a = resa43('Awa Koné', ['depart_id' => $car('2026-12-25 15:00')->id, 'zone_id' => $z->id]);
    $b = resa43('Yao Kouassi', ['depart_id' => $car('2026-12-26 15:00')->id, 'zone_id' => $z->id]);
    $c = resa43('Fatou Diallo', ['type_billet_id' => $entree('Soirée', '2026-12-26')->id]);
    $p = resa43('Koffi Pass', ['type_billet_id' => $entree('Pass', null)->id]);

    $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
    Livewire::test(ManageReservations::class)->assertSee('Date choisie')->assertSee('Ven. 25 déc.')->assertSee('Sam. 26 déc.')
        ->filterTable('date_choisie', ['jour' => '2026-12-26'])->assertCanSeeTableRecords([$b, $c, $p])->assertCanNotSeeTableRecords([$a])
        ->filterTable('date_choisie', ['jour' => '2026-12-25'])->assertCanSeeTableRecords([$a, $p])->assertCanNotSeeTableRecords([$b, $c])
        ->filterTable('date_choisie', ['jour' => '2026-12-28'])->assertCanNotSeeTableRecords([$a, $b, $c, $p]);
});

it('compte les avis reçus dans l’administration', function () {
    [$e] = festival43();
    foreach ([5, 5, 2] as $i => $note) {
        \App\Models\Avis::create(['user_id' => User::factory()->create(['actif' => true])->id, 'evenement_id' => $e->id, 'note' => $note, 'accord_public' => true, ...($i ? [] : ['vu_at' => now(), 'publie_at' => now()])]);
    }
    \App\Models\Campagne::create(['evenement_id' => $e->id, 'sujet' => 'Merci', 'message' => 'Merci']);
    $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));

    Livewire::test(\App\Filament\Resources\AvisClients\Widgets\BilanAvis::class)
        ->assertSeeInOrder(['Avis reçus', '3', '3 ce mois-ci', 'Note moyenne', '4,0 sur 5', "5★\u{00A0}:\u{00A0}2", 'Nouveaux à lire', '2', 'Publics sur le site', '1']);
    Livewire::test(\App\Filament\Widgets\AFaire::class)->assertSee('Nouveaux avis')->assertSee('3 reçus au total');
    Livewire::test(\App\Filament\Resources\Remerciements\Pages\ListRemerciements::class)->assertSee('3 · 4,0 ★');
    $this->get(\App\Filament\Resources\AvisClients\AvisResource::getUrl())->assertOk()->assertSee('Note moyenne');
});

it('montre la date choisie dans la liste des paiements', function () {
    [, $z, $car] = festival43();
    $r = resa43('Awa Koné', ['depart_id' => $car('2026-12-26 15:00')->id, 'zone_id' => $z->id]);
    \App\Models\Paiement::create(['reservation_id' => $r->id, 'transaction_id' => 'T_43', 'montant_declare' => 3000, 'montant_attendu' => 3000, 'quantite_deduite' => 1, 'controle' => 'conforme', 'capture_path' => 'x.jpg', 'capture_hash' => 'x43', 'statut' => 'en_verification']);
    $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
    Livewire::test(ManagePaiements::class)->assertSee('Festival')->assertSee('Sam. 26 déc.');
});

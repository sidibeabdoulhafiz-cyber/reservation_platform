<?php

namespace Tests\Feature;

use App\Models\JournalEmail;
use App\Models\User;
use App\Support\ImagePropre;
use App\Support\JournalEmails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Lot3CapturesEtEmailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_capture_est_reencodee_sans_donnees_gps(): void
    {
        Storage::fake('local');

        $im = imagecreatetruecolor(40, 40);
        ob_start();
        imagejpeg($im);
        $jpeg = ob_get_clean();
        // Insère un bloc EXIF (APP1) contenant une fausse position GPS juste après l'en-tête JPEG.
        $exif = "Exif\0\0GPSLatitude=5.3599,GPSLongitude=-4.0083";
        $app1 = "\xFF\xE1".pack('n', strlen($exif) + 2).$exif;
        $sale = substr($jpeg, 0, 2).$app1.substr($jpeg, 2);

        $chemin = sys_get_temp_dir().'/photo-gps.jpg';
        file_put_contents($chemin, $sale);
        $this->assertStringContainsString('GPSLatitude', $sale);

        $stocke = ImagePropre::stocker(new UploadedFile($chemin, 'photo-gps.jpg', 'image/jpeg', null, true), 'captures');

        $contenu = Storage::disk('local')->get($stocke);
        $this->assertStringNotContainsString('GPSLatitude', $contenu);
        $this->assertStringNotContainsString('Exif', $contenu);
        $this->assertNotFalse(@imagecreatefromstring($contenu));
        $this->assertStringEndsWith('.jpg', $stocke);
    }

    public function test_un_fichier_qui_n_est_pas_une_image_est_refuse(): void
    {
        Storage::fake('local');
        $chemin = sys_get_temp_dir().'/faux.jpg';
        file_put_contents($chemin, '<?php echo 1;');

        $this->expectException(ValidationException::class);
        ImagePropre::stocker(new UploadedFile($chemin, 'faux.jpg', 'image/jpeg', null, true), 'captures');
    }

    public function test_un_email_remis_est_journalise(): void
    {
        config(['mail.default' => 'array']);
        $user = User::factory()->create(['email' => 'client@exemple.com']);

        Mail::raw('Bonjour', fn ($m) => $m->to($user->email)->subject('Essai journal'));

        $this->assertDatabaseHas('journal_emails', ['destinataire' => 'client@exemple.com', 'sujet' => 'Essai journal', 'statut' => 'remis']);
    }

    public function test_un_echec_est_journalise_sans_cle_secrete(): void
    {
        JournalEmails::echec('client@exemple.com', 'ReservationCreee', new \RuntimeException('Brevo a refusé (HTTP 401) api-key: xkeysib-ABC123secret'));

        $ligne = JournalEmail::firstOrFail();
        $this->assertSame('echec', $ligne->statut);
        $this->assertStringNotContainsString('ABC123secret', (string) $ligne->erreur);
    }

    public function test_seul_un_admin_voit_le_journal_des_emails(): void
    {
        $client = User::factory()->create(['role' => 'client', 'actif' => true]);
        $this->actingAs($client)->get('/admin/journal-emails')->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $this->actingAs($admin)->get('/admin/journal-emails')->assertOk();
    }

    public function test_brevo_qui_refuse_n_est_jamais_note_comme_envoye(): void
    {
        config([
            'mail.default' => 'brevo',
            'mail.mailers.brevo' => ['transport' => 'brevo', 'key' => ''],
        ]);
        $client = User::factory()->create(['role' => 'client', 'actif' => true, 'email' => 'client@exemple.com']);
        $reservation = new \App\Models\Reservation(['ref' => 'R-TEST', 'montant' => 5000, 'quantite' => 1]);
        $reservation->id = 999999;
        $reservation->setRelation('user', $client);

        \App\Support\Notifier::paiementRefuse($reservation, 'Motif');

        $this->assertDatabaseMissing('journal_emails', ['statut' => 'remis']);
        $this->assertDatabaseHas('journal_emails', ['destinataire' => 'client@exemple.com', 'statut' => 'echec']);
    }
}

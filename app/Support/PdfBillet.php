<?php

namespace App\Support;

use App\Models\Billet;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

/**
 * Billet PDF d'une page (A5), au nom d'UN passager, avec UN QR code.
 * Écrit sans bibliothèque externe ni extension GD : le QR est vectoriel (net à l'écran et imprimé) et le fichier pèse quelques Ko.
 */
final class PdfBillet
{
    private const L = 420;

    private const H = 595;

    private const BLEU = '0.047 0.255 0.451';

    private const ORANGE = '0.984 0.447 0.071';

    private const GRIS = '0.36 0.42 0.50';

    private const NOIR = '0.06 0.14 0.23';

    private const BLANC = '1 1 1';

    /** Largeurs des caractères 32 à 126 (Helvetica, puis Helvetica-Bold), en millièmes. */
    private const LARGEURS = [
        'N' => [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584],
        'B' => [278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611, 975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556, 333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584],
    ];

    private string $flux = '';

    public static function pour(Billet $billet): string
    {
        return (new self)->dessiner($billet);
    }

    private function dessiner(Billet $b): string
    {
        $r = $b->reservation;
        $d = $b->depart;
        $evt = $d?->evenement ?? $b->typeBillet?->evenement;
        $arret = $d?->tarifs->firstWhere('zone_id', $r?->zone_id);
        $rang = $r ? $r->billetsActifs()->search(fn ($x) => $x->is($b)) : false;

        // En-tête bleu : logo, événement, date et lieu.
        $this->rect(0, 0, self::L, 138, self::BLEU);
        $this->flux .= sprintf("q 126 0 0 36 22 %.2F cm /Logo Do Q\n", self::H - 54);
        $this->texte(self::L - 24, 41, $d ? 'BILLET ALLER-RETOUR' : 'BILLET D’ENTRÉE', 9, 'B', '1 0.69 0.48', 'd');
        $titre = $this->lignes((string) ($evt?->titre ?? 'Billet CotaTrans'), 19, 'B', self::L - 48, 2);
        $y = count($titre) > 1 ? 78 : 90;
        foreach ($titre as $l) {
            $this->texte(24, $y, $l, 19, 'B', self::BLANC);
            $y += 21;
        }
        // Plusieurs jours : la date choisie par le client, bien visible, jamais seulement le premier jour.
        $plusieurs = (bool) $evt?->surPlusieursJours();
        $quand = $b->dateVoyage('l j F Y');
        $this->texte(24, 125, $this->couper(implode('  ·  ', array_filter([$quand ? ucfirst($quand) : null, $evt?->lieu])), $plusieurs ? 12 : 10.5, $plusieurs ? 'B' : 'N', self::L - 48), $plusieurs ? 12 : 10.5, $plusieurs ? 'B' : 'N', $plusieurs ? self::BLANC : '0.85 0.90 0.95');
        $this->rect(0, 138, self::L, 4, self::ORANGE);

        // Nom du passager : l'information à vérifier avec le QR code.
        $this->texte(self::L / 2, 164, 'PASSAGER', 9, 'B', self::GRIS, 'c');
        $nom = (string) ($b->nom_passager ?: 'Passager');
        $taille = 21;
        while ($taille > 13 && $this->largeur($nom, $taille, 'B') > self::L - 48) {
            $taille--;
        }
        $this->texte(self::L / 2, 187, $this->couper($nom, $taille, 'B', self::L - 48), $taille, 'B', self::NOIR, 'c');

        $this->qr($b->numero, (self::L - 186) / 2, 198, 186);
        $this->texte(self::L / 2, 400, $b->numero, 14, 'B', self::NOIR, 'c');
        if ($rang !== false && $r->quantite > 1) {
            $this->texte(self::L / 2, 414, 'Billet '.($rang + 1).' sur '.$r->billetsActifs()->count(), 9, 'N', self::GRIS, 'c');
        }

        // Détails du trajet, sur deux colonnes.
        $infos = $d ? [
            ['Montée', ($r?->zone?->nom ?? '').' · '.($arret?->heure() ?? $d->depart_at->format('H\hi'))],
            ['Point de rendez-vous', $arret?->point_rdv ?: ($r?->zone?->nom ?? '')],
            ['Départ', $d->nom.' · '.$d->depart_at->locale('fr')->translatedFormat('D j M')],
            ['Retour', $d->retourTexte('D j M · H\hi') ?? 'Après l’événement'],
            ['Siège', (string) ($b->siege ?: 'Attribué avec le véhicule')],
            ['Réservation', (string) $r?->ref],
        ] : [
            ['Catégorie', (string) $b->typeBillet?->nom],
            ['Valable', ucfirst((string) ($plusieurs ? $b->dateVoyage() : $evt?->debut_at?->locale('fr')->translatedFormat('l j F')))],
            ['Lieu', (string) $evt?->lieu],
            ['Réservation', (string) $r?->ref],
        ];
        $this->rect(24, 424, self::L - 48, 0.8, '0.86 0.89 0.93');
        foreach ($infos as $i => [$libelle, $valeur]) {
            $x = $i % 2 ? 218 : 24;
            $yy = 441 + intdiv($i, 2) * 31;
            $this->texte($x, $yy, $libelle, 8.5, 'N', self::GRIS);
            $this->texte($x, $yy + 13, $this->couper($valeur, 10.5, 'B', 178), 10.5, 'B', self::NOIR);
        }

        $bas = 'QR code personnel, valable une seule fois à l’aller et une seule fois au retour.';
        $couleur = self::BLEU;
        if (! $d) {
            $bas = 'QR code personnel : il ne peut pas servir à deux personnes.';
        }
        if ($r?->aEncaisser()) {
            $bas = 'À payer à la montée : '.number_format((int) $r->montant, 0, ',', ' ').' FCFA'.($r->quantite > 1 ? ' pour les '.$r->quantite.' places de la réservation.' : '.');
            $couleur = self::ORANGE;
        }
        $this->rect(0, 541, self::L, 54, $couleur);
        $this->texte(self::L / 2, 563, $bas, 9.5, 'B', self::BLANC, 'c');
        $this->texte(self::L / 2, 579, $d ? 'Soyez au point de rendez-vous 10 minutes avant : le car n’attend pas.' : 'Présentez ce billet à l’entrée, à l’écran ou imprimé.', 9, 'N', self::BLANC, 'c');

        return $this->fichier('Billet '.$nom.' '.$b->numero);
    }

    /** QR code en rectangles vectoriels, marge blanche comprise. */
    private function qr(string $contenu, float $x, float $y, float $cote): void
    {
        $m = Encoder::encode($contenu, ErrorCorrectionLevel::M())->getMatrix();
        $n = $m->getWidth();
        $pas = $cote / ($n + 4);
        $this->flux .= "0 0 0 rg\n";
        for ($l = 0; $l < $n; $l++) {
            for ($c = 0; $c < $n; $c++) {
                if ($m->get($c, $l) !== 1) {
                    continue;
                }
                $debut = $c;
                while ($c + 1 < $n && $m->get($c + 1, $l) === 1) {
                    $c++;
                }
                $this->flux .= sprintf("%.3F %.3F %.3F %.3F re\n", $x + ($debut + 2) * $pas, self::H - $y - ($l + 3) * $pas, ($c - $debut + 1) * $pas, $pas + 0.05);
            }
        }
        $this->flux .= "f\n";
    }

    private function rect(float $x, float $y, float $l, float $h, string $couleur): void
    {
        $this->flux .= sprintf("%s rg %.2F %.2F %.2F %.2F re f\n", $couleur, $x, self::H - $y - $h, $l, $h);
    }

    /** $y : ligne de base, depuis le haut de la page. $cale : g (gauche), c (centre), d (droite). */
    private function texte(float $x, float $y, string $t, float $taille, string $style, string $couleur, string $cale = 'g'): void
    {
        $l = $this->largeur($t, $taille, $style);
        $x -= $cale === 'c' ? $l / 2 : ($cale === 'd' ? $l : 0);
        $this->flux .= sprintf("BT %s rg /%s %.1F Tf %.2F %.2F Td (%s) Tj ET\n", $couleur, $style, $taille, $x, self::H - $y, self::echapper(self::win($t)));
    }

    private function largeur(string $t, float $taille, string $style): float
    {
        $total = 0;
        foreach (mb_str_split($t) as $c) {
            // Un caractère accentué a la largeur de sa lettre de base.
            $code = ord((string) (\Illuminate\Support\Str::ascii($c)[0] ?? ' '));
            $total += self::LARGEURS[$style][$code - 32] ?? 556;
        }

        return $total * $taille / 1000;
    }

    private function couper(string $t, float $taille, string $style, float $max): string
    {
        if ($this->largeur($t, $taille, $style) <= $max) {
            return $t;
        }
        while ($t !== '' && $this->largeur($t.'…', $taille, $style) + $taille * 0.45 > $max) {
            $t = mb_substr($t, 0, -1);
        }

        return rtrim($t).'…';
    }

    /** @return list<string> */
    private function lignes(string $t, float $taille, string $style, float $max, int $nb): array
    {
        $lignes = [''];
        foreach (explode(' ', $t) as $mot) {
            $i = count($lignes) - 1;
            $essai = trim($lignes[$i].' '.$mot);
            if ($lignes[$i] === '' || $i + 1 >= $nb || $this->largeur($essai, $taille, $style) <= $max) {
                $lignes[$i] = $essai;
            } else {
                $lignes[] = $mot;
            }
        }

        return array_map(fn ($l) => $this->couper($l, $taille, $style, $max), $lignes);
    }

    /** Texte en Windows-1252 (police standard des PDF) ; un caractère absent est remplacé par sa version sans accent. */
    private static function win(string $t): string
    {
        $sortie = '';
        foreach (mb_str_split(str_replace(["\u{202F}", "\u{2009}", "\u{00A0}"], ' ', $t)) as $c) {
            $w = mb_convert_encoding($c, 'Windows-1252', 'UTF-8');
            $sortie .= mb_convert_encoding($w, 'UTF-8', 'Windows-1252') === $c ? $w : \Illuminate\Support\Str::ascii($c);
        }

        return $sortie;
    }

    private static function echapper(string $t): string
    {
        return strtr($t, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => ' ', "\n" => ' ']);
    }

    private function fichier(string $titre): string
    {
        $logo = (string) file_get_contents(public_path('images/logo-billet.jpg'));
        [$lw, $lh] = getimagesizefromstring($logo);
        $flux = gzcompress($this->flux, 6);
        $police = fn (string $nom) => '<< /Type /Font /Subtype /Type1 /BaseFont /'.$nom.' /Encoding /WinAnsiEncoding >>';
        $objets = [
            '<< /Type /Catalog /Pages 2 0 R /Lang (fr) >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.self::L.' '.self::H.'] /Contents 4 0 R /Resources << /Font << /N 5 0 R /B 6 0 R >> /XObject << /Logo 7 0 R >> >> >>',
            '<< /Length '.strlen($flux)." /Filter /FlateDecode >>\nstream\n".$flux."\nendstream",
            $police('Helvetica'),
            $police('Helvetica-Bold'),
            "<< /Type /XObject /Subtype /Image /Width $lw /Height $lh /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ".strlen($logo)." >>\nstream\n".$logo."\nendstream",
            '<< /Title ('.self::echapper(self::win($titre)).') /Author (CotaTrans) >>',
        ];
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $positions = [];
        foreach ($objets as $i => $o) {
            $positions[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n".$o."\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objets) + 1)."\n0000000000 65535 f \n";
        foreach ($positions as $p) {
            $pdf .= sprintf("%010d 00000 n \n", $p);
        }

        return $pdf.'trailer << /Size '.(count($objets) + 1).' /Root 1 0 R /Info 8 0 R >>'."\nstartxref\n".$xref."\n%%EOF";
    }
}

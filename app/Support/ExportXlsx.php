<?php

namespace App\Support;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export tableur (.xlsx). Pas de capture, de mot de passe ni de donnée inutile : l'appelant choisit les colonnes.
 * Les cellules commençant par = + - @ sont neutralisées (injection de formule dans Excel).
 */
final class ExportXlsx
{
    /**
     * @param  list<string>  $entetes
     * @param  iterable<list<scalar|null>>  $lignes
     */
    public static function telecharger(string $nomFichier, array $entetes, iterable $lignes, string $audit, int $nb = 0): StreamedResponse
    {
        Audit::noter('export.'.$audit, "Export tableur : {$audit}", null, ['lignes' => $nb]);

        return response()->streamDownload(function () use ($entetes, $lignes) {
            $w = new Writer;
            $w->openToFile('php://output');
            $w->addRow(Row::fromValues($entetes));
            foreach ($lignes as $l) {
                $w->addRow(Row::fromValues(array_map([self::class, 'sur'], $l)));
            }
            $w->close();
        }, $nomFichier, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public static function sur(mixed $v): mixed
    {
        if (is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$v;
        }

        return $v;
    }
}

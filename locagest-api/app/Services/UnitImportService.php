<?php

namespace App\Services;

use App\Enums\UnitType;
use App\Models\Property;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * F15 : import de logements depuis un fichier CSV ou Excel.
 * Colonnes attendues (en-tête obligatoire) : libelle ; type ; loyer.
 * Tout ou rien : si une ligne est invalide, aucun logement n'est créé et les erreurs sont listées.
 */
class UnitImportService
{
    private const HEADERS = [
        'label' => ['libelle', 'label', 'logement', 'nom'],
        'type' => ['type'],
        'default_rent' => ['loyer', 'loyer par defaut', 'rent', 'default_rent', 'montant'],
    ];

    private const TYPES = [
        'chambre' => 'room', 'room' => 'room', 'studio' => 'room',
        'appartement' => 'apartment', 'apartment' => 'apartment', 'appart' => 'apartment',
        'maison' => 'house', 'house' => 'house', 'villa' => 'house',
        'boutique' => 'shop', 'shop' => 'shop', 'magasin' => 'shop', 'local' => 'shop',
    ];

    /** @return array{created: int, rows: list<array>} */
    public function import(Property $property, UploadedFile $file, User $by): array
    {
        $rows = $this->readRows($file);
        if (count($rows) < 2) {
            throw ValidationException::withMessages(['file' => 'Le fichier est vide ou ne contient que l\'en-tête.']);
        }

        $map = $this->mapHeader(array_shift($rows));
        $existing = $property->units()->pluck('label')->map(fn ($l) => mb_strtolower(trim($l)))->all();
        $seen = [];
        $valid = [];
        $errors = [];

        foreach ($rows as $i => $row) {
            $line = $i + 2;
            $label = trim((string) ($row[$map['label']] ?? ''));
            $typeRaw = $this->normalizeText((string) ($row[$map['type']] ?? ''));
            $rentRaw = preg_replace('/[^\d]/', '', (string) ($row[$map['default_rent']] ?? ''));

            if ($label === '' && $typeRaw === '' && $rentRaw === '') {
                continue; // ligne vide
            }
            $lineErrors = [];
            if ($label === '' || mb_strlen($label) > 100) {
                $lineErrors[] = 'libellé manquant ou trop long';
            } elseif (in_array(mb_strtolower($label), $existing, true) || in_array(mb_strtolower($label), $seen, true)) {
                $lineErrors[] = 'le logement « '.$label.' » existe déjà';
            }
            $type = self::TYPES[$typeRaw] ?? null;
            if (! $type) {
                $lineErrors[] = 'type inconnu « '.($row[$map['type']] ?? '').' » (chambre, appartement, maison ou boutique)';
            }
            if ($rentRaw === '' || (int) $rentRaw < 1) {
                $lineErrors[] = 'loyer invalide';
            }

            if ($lineErrors) {
                $errors[] = ['line' => $line, 'message' => 'Ligne '.$line.' : '.implode(', ', $lineErrors).'.'];
            } else {
                $seen[] = mb_strtolower($label);
                $valid[] = ['label' => $label, 'type' => $type, 'default_rent' => (int) $rentRaw];
            }
        }

        if ($errors) {
            throw ValidationException::withMessages(['file' => array_column($errors, 'message')]);
        }
        if (! $valid) {
            throw ValidationException::withMessages(['file' => 'Aucune ligne à importer.']);
        }
        if (count($valid) > 1000) {
            throw ValidationException::withMessages(['file' => 'Au plus 1 000 logements par import.']);
        }

        DB::transaction(fn () => collect($valid)->each(fn ($u) => $property->units()->create($u)));
        ActivityLogger::log($by, $property, 'units.imported', count($valid).' logement(s) importé(s) depuis '.$file->getClientOriginalName());

        return ['created' => count($valid), 'rows' => array_map(fn ($u) => [...$u, 'type_label' => UnitType::from($u['type'])->label()], $valid)];
    }

    /** @return list<list<string>> */
    private function readRows(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        if (in_array($ext, ['xlsx', 'xls', 'ods'], true)) {
            $sheet = IOFactory::load($file->getRealPath())->getActiveSheet();

            return array_map(fn ($r) => array_map(fn ($c) => (string) $c, $r), $sheet->toArray(null, true, false, false));
        }

        $content = file_get_contents($file->getRealPath());
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content); // BOM UTF-8 (Excel)
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $lines = preg_split('/\r\n|\r|\n/', trim($content));
        $first = $lines[0] ?? '';
        $delimiter = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';
        if (substr_count($first, "\t") > substr_count($first, $delimiter)) {
            $delimiter = "\t";
        }

        return array_map(fn ($l) => str_getcsv($l, $delimiter, '"', ''), $lines);
    }

    private function mapHeader(array $header): array
    {
        $normalized = array_map(fn ($h) => $this->normalizeText((string) $h), $header);
        $map = [];
        foreach (self::HEADERS as $field => $aliases) {
            $idx = collect($normalized)->search(fn ($h) => in_array($h, $aliases, true));
            if ($idx === false) {
                throw ValidationException::withMessages(['file' => 'Colonne « '.$aliases[0].' » introuvable. En-tête attendu : libelle ; type ; loyer.']);
            }
            $map[$field] = $idx;
        }

        return $map;
    }

    private function normalizeText(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'ç' => 'c', 'ô' => 'o', 'î' => 'i', '_' => ' ']);

        return preg_replace('/\s+/', ' ', $s);
    }
}

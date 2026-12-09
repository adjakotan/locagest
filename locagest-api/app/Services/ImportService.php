<?php

namespace App\Services;

use App\Enums\UnitType;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * F15 / US 3.5 : import de logements et de locataires depuis un fichier CSV ou Excel.
 * Les lignes valides sont créées ; les lignes en erreur et les doublons sont listés sans bloquer les autres.
 * Un fichier au mauvais format (en-tête absent ou illisible) est refusé en entier avec un message clair.
 */
class ImportService
{
    private const MAX_ROWS = 1000;

    private const UNIT_HEADERS = [
        'label' => ['libelle', 'label', 'logement', 'nom'],
        'type' => ['type'],
        'default_rent' => ['loyer', 'loyer par defaut', 'rent', 'default rent', 'montant'],
    ];

    private const TENANT_HEADERS = [
        'full_name' => ['nom', 'nom complet', 'full name', 'locataire', 'nom et prenom', 'nom et prenoms'],
        'phone' => ['telephone', 'tel', 'phone', 'contact'],
        'email' => ['email', 'e-mail', 'mail', 'courriel'],
        'id_number' => ['piece', 'piece d\'identite', 'piece identite', 'id number', 'numero de piece', 'cni', 'npi'],
        'emergency_contact' => ['contact d\'urgence', 'urgence', 'emergency contact'],
    ];

    private const TYPES = [
        'chambre' => 'room', 'room' => 'room', 'studio' => 'room', 'entree-couchee' => 'room', 'entree couchee' => 'room',
        'appartement' => 'apartment', 'apartment' => 'apartment', 'appart' => 'apartment',
        'maison' => 'house', 'house' => 'house', 'villa' => 'house',
        'boutique' => 'shop', 'shop' => 'shop', 'magasin' => 'shop', 'local' => 'shop',
    ];

    /** @return array{created: int, skipped: int, rows: list<array>, errors: list<array{line: int, message: string}>} */
    public function units(Property $property, UploadedFile $file, User $by): array
    {
        [$map, $rows] = $this->read($file, self::UNIT_HEADERS, ['label', 'type', 'default_rent']);
        $seen = $property->units()->pluck('label')->map(fn ($l) => mb_strtolower(trim($l)))->flip()->all();
        $created = [];
        $errors = [];

        DB::transaction(function () use ($rows, $map, $property, &$seen, &$created, &$errors) {
            foreach ($rows as $line => $row) {
                $label = trim((string) $this->cell($row, $map, 'label'));
                $typeRaw = $this->normalize((string) $this->cell($row, $map, 'type'));
                $rentRaw = preg_replace('/[^\d]/', '', (string) $this->cell($row, $map, 'default_rent'));

                $problems = [];
                if ($label === '' || mb_strlen($label) > 100) {
                    $problems[] = 'libellé manquant ou trop long';
                } elseif (isset($seen[mb_strtolower($label)])) {
                    $errors[] = ['line' => $line, 'message' => 'Ligne '.$line.' : le logement « '.$label.' » existe déjà (ignoré).'];

                    continue;
                }
                $type = self::TYPES[$typeRaw] ?? null;
                if (! $type) {
                    $problems[] = 'type inconnu « '.$this->cell($row, $map, 'type').' » (chambre, appartement, maison ou boutique)';
                }
                if ($rentRaw === '' || (int) $rentRaw < 1) {
                    $problems[] = 'loyer invalide';
                }
                if ($problems) {
                    $errors[] = ['line' => $line, 'message' => 'Ligne '.$line.' : '.implode(', ', $problems).'.'];

                    continue;
                }

                $seen[mb_strtolower($label)] = true;
                $unit = $property->units()->create(['label' => $label, 'type' => $type, 'default_rent' => (int) $rentRaw]);
                $created[] = ['label' => $unit->label, 'type_label' => UnitType::from($type)->label(), 'default_rent' => $unit->default_rent];
            }
        });

        if ($created) {
            ActivityLogger::log($by, $property, 'units.imported', count($created).' logement(s) importé(s) depuis '.$file->getClientOriginalName());
        }

        return ['created' => count($created), 'skipped' => count($errors), 'rows' => $created, 'errors' => $errors];
    }

    /** @return array{created: int, skipped: int, rows: list<array>, errors: list<array{line: int, message: string}>} */
    public function tenants(int $ownerId, UploadedFile $file, User $by): array
    {
        [$map, $rows] = $this->read($file, self::TENANT_HEADERS, ['full_name', 'phone']);
        $normPhone = fn (string $p) => preg_replace('/[^\d+]/', '', $p);
        $seen = Tenant::where('owner_id', $ownerId)->pluck('phone')->map($normPhone)->flip()->all();
        $created = [];
        $errors = [];

        DB::transaction(function () use ($rows, $map, $ownerId, $normPhone, &$seen, &$created, &$errors) {
            foreach ($rows as $line => $row) {
                $name = trim((string) $this->cell($row, $map, 'full_name'));
                $phone = trim((string) $this->cell($row, $map, 'phone'));
                $email = trim((string) $this->cell($row, $map, 'email'));

                $problems = [];
                if ($name === '' || mb_strlen($name) > 255) {
                    $problems[] = 'nom manquant';
                }
                if (strlen($normPhone($phone)) < 8) {
                    $problems[] = 'téléphone manquant ou invalide';
                } elseif (isset($seen[$normPhone($phone)])) {
                    $errors[] = ['line' => $line, 'message' => 'Ligne '.$line.' : un locataire avec le téléphone '.$phone.' existe déjà (ignoré).'];

                    continue;
                }
                if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $problems[] = 'e-mail invalide';
                }
                if ($problems) {
                    $errors[] = ['line' => $line, 'message' => 'Ligne '.$line.' : '.implode(', ', $problems).'.'];

                    continue;
                }

                $seen[$normPhone($phone)] = true;
                $tenant = Tenant::create([
                    'owner_id' => $ownerId,
                    'full_name' => $name,
                    'phone' => mb_substr($phone, 0, 30),
                    'email' => $email ?: null,
                    'id_number' => mb_substr(trim((string) $this->cell($row, $map, 'id_number')), 0, 50) ?: null,
                    'emergency_contact' => mb_substr(trim((string) $this->cell($row, $map, 'emergency_contact')), 0, 255) ?: null,
                ]);
                $created[] = ['full_name' => $tenant->full_name, 'phone' => $tenant->phone, 'email' => $tenant->email];
            }
        });

        return ['created' => count($created), 'skipped' => count($errors), 'rows' => $created, 'errors' => $errors];
    }

    private function cell(array $row, array $map, string $field): mixed
    {
        return isset($map[$field]) ? ($row[$map[$field]] ?? '') : '';
    }

    /**
     * Lit le fichier et repère les colonnes. Renvoie [colonnes, lignes non vides indexées par numéro de ligne].
     *
     * @return array{0: array<string, int>, 1: array<int, array>}
     */
    private function read(UploadedFile $file, array $headers, array $required): array
    {
        try {
            $rows = $this->readRows($file);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['file' => 'Fichier illisible : envoyez un fichier CSV ou Excel (.xlsx).']);
        }
        if (count($rows) < 2) {
            throw ValidationException::withMessages(['file' => 'Le fichier est vide ou ne contient que l\'en-tête.']);
        }

        $header = array_map(fn ($h) => $this->normalize((string) $h), array_shift($rows));
        $map = [];
        foreach ($headers as $field => $aliases) {
            $idx = array_search(true, array_map(fn ($h) => in_array($h, $aliases, true), $header), true);
            if ($idx !== false) {
                $map[$field] = $idx;
            } elseif (in_array($field, $required, true)) {
                $expected = implode(' ; ', array_map(fn ($f) => $headers[$f][0], $required));
                throw ValidationException::withMessages(['file' => 'Mauvais format : colonne « '.$aliases[0].' » introuvable. En-tête attendu : '.$expected.'.']);
            }
        }

        $indexed = [];
        foreach ($rows as $i => $row) {
            if (count(array_filter($row, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue; // ligne vide
            }
            $indexed[$i + 2] = $row;
        }
        if (! $indexed) {
            throw ValidationException::withMessages(['file' => 'Aucune ligne à importer.']);
        }
        if (count($indexed) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => 'Au plus '.self::MAX_ROWS.' lignes par import.']);
        }

        return [$map, $indexed];
    }

    /** @return list<list<string>> */
    private function readRows(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        if (in_array($ext, ['xlsx', 'xls', 'ods'], true)) {
            $sheet = IOFactory::load($file->getRealPath())->getActiveSheet();

            return array_map(fn ($r) => array_map(fn ($c) => (string) $c, $r), $sheet->toArray(null, true, false, false));
        }

        $content = (string) file_get_contents($file->getRealPath());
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

    private function normalize(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'ç' => 'c', 'ô' => 'o', 'î' => 'i', 'ï' => 'i', '_' => ' ', '’' => '\'']);

        return preg_replace('/\s+/', ' ', $s);
    }
}

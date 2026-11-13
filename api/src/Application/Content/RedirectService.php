<?php

declare(strict_types=1);

namespace MyCms\Application\Content;

use MyCms\Application\Exception\ApiException;
use MyCms\Application\Exception\ValidationException;
use MyCms\Domain\Clock;
use MyCms\Domain\Content\Redirect;
use MyCms\Domain\Content\RequestPath;
use MyCms\Infrastructure\Persistence\NotFoundLogRepository;
use MyCms\Infrastructure\Persistence\RedirectRepository;

/**
 * Redirect 301/302 e pagine rimosse (410) (A13, P14).
 *
 * La sorgente è un path del sito (senza il prefisso di installazione), eventualmente con query string;
 * la destinazione è un path interno ("/nuovo/percorso") o un URL assoluto http(s), vuota per il 410.
 */
final readonly class RedirectService
{
    public const STATUSES = [301, 302, 410];
    public const MAX_IMPORT_LINES = 5000;

    public function __construct(
        private RedirectRepository $redirects,
        private NotFoundLogRepository $notFound,
        private ContentChanges $changes,
        private Clock $clock,
    ) {}

    public function create(string $source, string $target, int $status, ?int $actorId): Redirect
    {
        [$source, $target] = $this->validate($source, $target, $status, null);
        $id = $this->changes->apply($actorId, 'create', 'redirect', function () use ($source, $target, $status): int {
            $id = $this->redirects->insert($source, $target, $status, $this->clock->now());
            $this->notFound->deleteByPath($source); // il 404 è stato gestito

            return $id;
        });

        return $this->get($id);
    }

    public function update(int $id, string $source, string $target, int $status, ?int $actorId): Redirect
    {
        $redirect = $this->get($id);
        [$source, $target] = $this->validate($source, $target, $status, $redirect->id);
        $this->changes->apply($actorId, 'update', 'redirect', function () use ($redirect, $source, $target, $status): int {
            $this->redirects->update($redirect->id, $source, $target, $status, $this->clock->now());

            return $redirect->id;
        });

        return $this->get($id);
    }

    public function delete(int $id, ?int $actorId): void
    {
        $redirect = $this->get($id);
        $this->changes->apply($actorId, 'delete', 'redirect', function () use ($redirect): int {
            $this->redirects->delete($redirect->id);

            return $redirect->id;
        });
    }

    /**
     * Importazione CSV "source,target,status" (A13): una regola per riga, intestazione facoltativa,
     * status facoltativo (default 301). Le sorgenti già presenti vengono aggiornate. Le righe non valide
     * sono riportate e saltate; le altre vengono salvate in un'unica transazione.
     *
     * @return array{created: int, updated: int, errors: list<array{line: int, message: string}>}
     */
    public function import(string $csv, ?int $actorId): array
    {
        $lines = preg_split('/\r\n|\r|\n/', ltrim($csv, "\u{FEFF}")) ?: [];
        if (\count($lines) > self::MAX_IMPORT_LINES) {
            throw ValidationException::field('csv', 'Al massimo ' . self::MAX_IMPORT_LINES . ' righe per importazione.');
        }
        $rules = [];
        $errors = [];
        foreach ($lines as $index => $line) {
            $number = $index + 1;
            if (trim($line) === '' || ($number === 1 && preg_match('/^\s*"?source"?\s*[,;]/i', $line) === 1)) {
                continue;
            }
            $fields = array_map(static fn(?string $f): string => trim((string) $f), str_getcsv($line, str_contains($line, ';') && !str_contains($line, ',') ? ';' : ',', '"', ''));
            $status = ($fields[2] ?? '') === '' ? 301 : (int) $fields[2];
            try {
                [$source, $target] = $this->validate($fields[0], $fields[1] ?? '', $status, null, checkExisting: false);
                $rules[$source] = [$target, $status];
            } catch (ValidationException $e) {
                $errors[] = ['line' => $number, 'message' => implode(' ', $e->errors)];
            }
        }

        $created = 0;
        $updated = 0;
        if ($rules !== []) {
            $this->changes->apply($actorId, 'import', 'redirect', function () use ($rules, &$created, &$updated): int {
                $now = $this->clock->now();
                foreach ($rules as $source => [$target, $status]) {
                    $source = (string) $source;
                    $existing = $this->redirects->findBySource($source);
                    if ($existing === null) {
                        $this->redirects->insert($source, $target, $status, $now);
                        $this->notFound->deleteByPath($source);
                        ++$created;
                    } else {
                        $this->redirects->update($existing->id, $source, $target, $status, $now);
                        ++$updated;
                    }
                }

                return 0;
            });
        }

        return ['created' => $created, 'updated' => $updated, 'errors' => $errors];
    }

    /**
     * Regola che si applica alla richiesta (P14): quelle con query string richiedono che tutti i loro
     * parametri siano presenti con lo stesso valore (in qualsiasi ordine, ignorando quelli in più) e
     * vincono su quella senza query. A parità vince la regola con più parametri.
     *
     * @param array<string, string> $query parametri della richiesta (nomi in minuscolo)
     */
    public function match(string $normalizedPath, array $query): ?Redirect
    {
        $best = null;
        $bestScore = -1;
        foreach ($this->redirects->candidates($normalizedPath) as $redirect) {
            $parts = explode('?', $redirect->sourcePath, 2);
            $required = RequestPath::parseQuery($parts[1] ?? '');
            foreach ($required as $name => $value) {
                if (($query[$name] ?? null) !== $value) {
                    continue 2;
                }
            }
            if (\count($required) > $bestScore) {
                $best = $redirect;
                $bestScore = \count($required);
            }
        }
        if ($best !== null) {
            $this->redirects->hit($best->id, $this->clock->now());
        }

        return $best;
    }

    public function get(int $id): Redirect
    {
        return $this->redirects->find($id) ?? throw ApiException::notFound('Redirect non trovato.');
    }

    /**
     * @return array{0: string, 1: string} sorgente normalizzata e destinazione
     */
    private function validate(string $source, string $target, int $status, ?int $exceptId, bool $checkExisting = true): array
    {
        $errors = [];
        if (!\in_array($status, self::STATUSES, true)) {
            $errors['status_code'] = 'Stato non ammesso (301, 302 o 410).';
        }
        $source = trim($source);
        if (!str_starts_with($source, '/') || preg_match('/[\x00-\x20\x7F]/', $source) === 1 || mb_strlen($source) > 500) {
            $errors['source_path'] = 'La sorgente deve essere un path che inizia con "/" (senza spazi).';
        } else {
            $source = RequestPath::normalizeSource($source);
            if ($source === '/' || str_starts_with($source . '/', '/api/')) {
                $errors['source_path'] = 'Sorgente non ammessa.';
            } elseif ($checkExisting) {
                $existing = $this->redirects->findBySource($source);
                if ($existing !== null && $existing->id !== $exceptId) {
                    $errors['source_path'] = 'Esiste già un redirect con questa sorgente.';
                }
            }
        }
        $target = trim($target);
        if ($status === 410) {
            $target = '';
        } elseif ($target === '') {
            $errors['target_path'] = 'Campo obbligatorio.';
        } elseif (preg_match('/[\x00-\x20\x7F]/', $target) === 1 || mb_strlen($target) > 2048) {
            $errors['target_path'] = 'Destinazione non valida.';
        } elseif (str_starts_with($target, '/')) {
            if (str_starts_with($target, '//')) {
                $errors['target_path'] = 'Destinazione non valida: per un sito esterno usa un URL completo con https://.';
            } elseif (!isset($errors['source_path']) && RequestPath::normalizeSource($target) === $source) {
                $errors['target_path'] = 'La destinazione coincide con la sorgente.';
            }
        } elseif (preg_match('#^https?://[^/\s]+#i', $target) !== 1) {
            $errors['target_path'] = 'La destinazione deve essere un path che inizia con "/" o un URL http(s).';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [$source, $target];
    }
}

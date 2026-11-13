<?php

declare(strict_types=1);

namespace MyCms\Http;

use MyCms\Application\Exception\ValidationException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Lettura e validazione del corpo JSON di una richiesta. Gli errori si accumulano per campo;
 * validate() lancia una ValidationException (422) se ce ne sono.
 */
final class Input
{
    /** @var array<string, string> */
    private array $errors = [];

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(private readonly array $data) {}

    public static function fromRequest(ServerRequestInterface $request): self
    {
        $body = $request->getParsedBody();
        if (!\is_array($body)) {
            return new self([]);
        }
        $data = [];
        foreach ($body as $key => $value) {
            $data[(string) $key] = $value;
        }

        return new self($data);
    }

    public function has(string $field): bool
    {
        return \array_key_exists($field, $this->data);
    }

    /**
     * Stringa ripulita dagli spazi esterni. I caratteri di controllo (CR/LF compresi) non sono
     * ammessi salvo $multiline: così i valori sono sicuri anche negli header delle email.
     */
    public function string(string $field, bool $required = true, int $max = 255, int $min = 0, bool $multiline = false): string
    {
        $value = $this->data[$field] ?? null;
        if ($value === null || $value === '') {
            if ($required) {
                $this->error($field, 'Campo obbligatorio.');
            }

            return '';
        }
        if (!\is_string($value)) {
            $this->error($field, 'Deve essere un testo.');

            return '';
        }
        $value = trim($value);
        $pattern = $multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u';
        if (preg_match('//u', $value) !== 1 || preg_match($pattern, $value) === 1) {
            $this->error($field, 'Contiene caratteri non ammessi.');

            return '';
        }
        $length = mb_strlen($value);
        if ($required && $length === 0) {
            $this->error($field, 'Campo obbligatorio.');
        } elseif ($length > $max) {
            $this->error($field, \sprintf('Al massimo %d caratteri.', $max));
        } elseif ($length < $min && ($required || $length > 0)) {
            $this->error($field, \sprintf('Almeno %d caratteri.', $min));
        }

        return $value;
    }

    /** Password: nessun trim, nessun controllo oltre al tipo (la politica è in PasswordPolicy). */
    public function password(string $field, bool $required = true): string
    {
        $value = $this->data[$field] ?? null;
        if ($value === null || $value === '') {
            if ($required) {
                $this->error($field, 'Campo obbligatorio.');
            }

            return '';
        }
        if (!\is_string($value)) {
            $this->error($field, 'Deve essere un testo.');

            return '';
        }

        return $value;
    }

    public function email(string $field, bool $required = true): string
    {
        $value = mb_strtolower($this->string($field, $required, 190));
        if ($value !== '' && !isset($this->errors[$field]) && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            $this->error($field, 'Indirizzo email non valido.');
        }

        return $value;
    }

    public function bool(string $field, bool $default = false): bool
    {
        $value = $this->data[$field] ?? null;
        if ($value === null) {
            return $default;
        }
        if (!\is_bool($value)) {
            $this->error($field, 'Deve essere vero o falso.');

            return $default;
        }

        return $value;
    }

    /**
     * @template T of \BackedEnum
     * @param class-string<T> $enum
     * @return T|null
     */
    public function enum(string $field, string $enum, bool $required = true): ?\BackedEnum
    {
        $value = $this->data[$field] ?? null;
        if ($value === null || $value === '') {
            if ($required) {
                $this->error($field, 'Campo obbligatorio.');
            }

            return null;
        }
        $case = \is_string($value) || \is_int($value) ? $enum::tryFrom($value) : null;
        if ($case === null) {
            $allowed = implode(', ', array_map(static fn(\BackedEnum $c): string => (string) $c->value, $enum::cases()));
            $this->error($field, "Valore non ammesso (ammessi: {$allowed}).");
        }

        return $case;
    }

    /** Intero (anche da stringa numerica, es. query string). */
    public function int(string $field, ?int $default = null, int $min = PHP_INT_MIN, int $max = PHP_INT_MAX): ?int
    {
        $value = $this->data[$field] ?? null;
        if ($value === null || $value === '') {
            return $default;
        }
        $int = \is_int($value) ? $value : (\is_string($value) ? filter_var($value, FILTER_VALIDATE_INT) : false);
        if ($int === false) {
            $this->error($field, 'Deve essere un numero intero.');

            return $default;
        }
        if ($int < $min || $int > $max) {
            $this->error($field, \sprintf('Deve essere compreso tra %d e %d.', $min, $max));

            return $default;
        }

        return $int;
    }

    /** Id di un'altra entità (intero positivo) oppure null. */
    public function id(string $field, bool $required = false): ?int
    {
        $id = $this->int($field, null, 1);
        if ($id === null && $required && !$this->hasError($field)) {
            $this->error($field, 'Campo obbligatorio.');
        }

        return $id;
    }

    /** HTML da sanitizzare: testo multiriga, al massimo 1 MB. */
    public function html(string $field): string
    {
        return $this->string($field, required: false, max: 1_000_000, multiline: true);
    }

    /**
     * Lista di interi positivi (id).
     *
     * @return list<int>
     */
    public function idList(string $field): array
    {
        $value = $this->data[$field] ?? [];
        if (!\is_array($value) || !array_is_list($value)) {
            $this->error($field, 'Deve essere una lista.');

            return [];
        }
        $ids = [];
        foreach ($value as $item) {
            if (!\is_int($item) || $item < 1) {
                $this->error($field, 'Deve contenere solo id numerici.');

                return [];
            }
            $ids[] = $item;
        }

        return array_values(array_unique($ids));
    }

    /** Data e ora ISO 8601 (es. "2026-11-12T19:03:30Z" o con offset), convertita in UTC. */
    public function dateTime(string $field): ?\DateTimeImmutable
    {
        $value = $this->data[$field] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        if (\is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})$/', $value) === 1) {
            try {
                return (new \DateTimeImmutable($value))->setTimezone(new \DateTimeZone('UTC'));
            } catch (\Exception) {
            }
        }
        $this->error($field, 'Data non valida (formato ISO 8601 con fuso, es. 2026-11-12T19:03:00Z).');

        return null;
    }

    /** Valore grezzo (per strutture validate dal chiamante). */
    public function raw(string $field): mixed
    {
        return $this->data[$field] ?? null;
    }

    public function error(string $field, string $message): void
    {
        $this->errors[$field] ??= $message;
    }

    public function hasError(string $field): bool
    {
        return isset($this->errors[$field]);
    }

    public function validate(): void
    {
        if ($this->errors !== []) {
            throw new ValidationException($this->errors);
        }
    }
}

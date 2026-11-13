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

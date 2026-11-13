<?php

declare(strict_types=1);

namespace MyCms\Application\Exception;

/**
 * Dati non validi (422). `errors` associa a ogni campo il primo messaggio di errore.
 */
final class ValidationException extends ApiException
{
    /**
     * @param array<string, string> $errors campo => messaggio
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(422, 'validation', 'Dati non validi', 'Alcuni campi non sono validi.', ['errors' => $errors]);
    }

    public static function field(string $field, string $message): self
    {
        return new self([$field => $message]);
    }
}

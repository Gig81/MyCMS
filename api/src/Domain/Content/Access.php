<?php

declare(strict_types=1);

namespace MyCms\Domain\Content;

/**
 * Livello di accesso di un contenuto: `registered` è visibile solo agli utenti autenticati.
 */
enum Access: string
{
    case Public = 'public';
    case Registered = 'registered';

    /** Il più restrittivo tra due livelli (es. articolo e categorie che lo contengono). */
    public function and(self $other): self
    {
        return $this === self::Registered || $other === self::Registered ? self::Registered : self::Public;
    }
}

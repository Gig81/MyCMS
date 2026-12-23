<?php

declare(strict_types=1);

namespace MyCms\Infrastructure;

use Closure;

/**
 * Lavori da eseguire dopo aver inviato la risposta (es. un'email), dove la SAPI lo permette
 * (`fastcgi_finish_request`). Altrove vengono eseguiti subito.
 */
final class AfterResponse
{
    /** @var list<Closure(): void> */
    private array $tasks = [];

    /**
     * @param Closure(): void $task non deve lanciare eccezioni
     */
    public function defer(Closure $task): void
    {
        if (!\function_exists('fastcgi_finish_request')) {
            $task();

            return;
        }
        if ($this->tasks === []) {
            // Lo shutdown arriva dopo che Slim ha emesso la risposta.
            register_shutdown_function($this->run(...));
        }
        $this->tasks[] = $task;
    }

    private function run(): void
    {
        if (\function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        foreach ($this->tasks as $task) {
            $task();
        }
        $this->tasks = [];
    }
}

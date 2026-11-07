<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\Stacktrace;

/**
 * Filet de sécurité : un code de clé ne part jamais dans un rapport d'erreur,
 * ni par les données de la requête, ni par les arguments de la pile d'appels,
 * ni par les valeurs reprises dans un message SQL.
 */
final class SentryEventScrubber
{
    private const SENSITIVE_KEYS = ['code', 'code_hash', 'x-xsrf-token', 'x-csrf-token'];

    private const MASK = '[masqué]';

    public static function scrub(Event $event, ?EventHint $hint = null): Event
    {
        $event->setRequest(self::withoutSensitiveKeys($event->getRequest()));
        $event->setExtra(self::withoutSensitiveKeys($event->getExtra()));

        self::dropFrameVars($event->getStacktrace());

        $sql = $hint?->exception instanceof QueryException ? $hint->exception->getSql() : self::MASK;

        foreach ($event->getExceptions() as $exception) {
            $exception->setValue(self::withoutSqlValues($exception->getValue(), $sql));
            self::dropFrameVars($exception->getStacktrace());
        }

        if ($event->getMessage() !== null) {
            $event->setMessage(self::withoutSqlValues($event->getMessage(), self::MASK));
        }

        return $event;
    }

    /**
     * Les variables d'une frame contiennent les arguments des fonctions, donc
     * les attributs du modèle en clair.
     */
    private static function dropFrameVars(?Stacktrace $stacktrace): void
    {
        foreach ($stacktrace?->getFrames() ?? [] as $frame) {
            $frame->setVars([]);
        }
    }

    /**
     * Garde la requête avec ses `?`, utile au diagnostic, sans ses valeurs.
     */
    private static function withoutSqlValues(string $message, string $sql): string
    {
        $message = (string) preg_replace("/Duplicate entry '.*?' for key/s", "Duplicate entry '".self::MASK."' for key", $message);

        return (string) preg_replace_callback('/\bSQL: .*$/s', fn (): string => "SQL: {$sql})", $message);
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private static function withoutSensitiveKeys(array $data): array
    {
        foreach ($data as $key => $value) {
            if (in_array($key, self::SENSITIVE_KEYS, true)) {
                unset($data[$key]);
            } elseif (is_array($value)) {
                $data[$key] = self::withoutSensitiveKeys($value);
            }
        }

        return $data;
    }
}

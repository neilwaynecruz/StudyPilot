<?php

namespace App\Services;

use Illuminate\Log\Logger;
use Monolog\LogRecord;
use Sentry\Event;
use Throwable;

class TelemetryPrivacy
{
    public static function scrub(Event $event): Event
    {
        $event->setRequest([])->setUser(null)->setExtra([])->setBreadcrumb([])
            ->setTags([])->setTransaction(null)->setFingerprint([]);
        $event->setAttachments([]);
        foreach (array_keys($event->getContexts()) as $key) {
            $event->setContext($key, ['redacted' => true]);
        }
        if ($event->getMessage() !== null) {
            $event->setMessage('[redacted]');
        }
        $traces = [$event->getStacktrace()];
        foreach ($event->getExceptions() as $exception) {
            $exception->setValue('[redacted]')->setMechanism(null);
            $traces[] = $exception->getStacktrace();
        }
        foreach ($traces as $trace) {
            foreach ($trace?->getFrames() ?? [] as $frame) {
                $frame->setVars([]);
            }
        }

        return $event;
    }

    public function __invoke(Logger $logger): void
    {
        if (! app()->isProduction()) {
            return;
        }

        $logger->pushProcessor(static function (LogRecord $record): LogRecord {
            $exception = $record->context['exception'] ?? null;
            $message = $exception instanceof Throwable
                ? $exception::class.' at '.basename($exception->getFile()).':'.$exception->getLine()
                : '[redacted]';

            return $record->with(message: $message, context: [], extra: []);
        });
    }
}

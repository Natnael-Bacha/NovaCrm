<?php

namespace App\Logging;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ExceptionLogger
{
    private const MAX_TRACE_FRAMES = 50;

    private const MAX_PREVIOUS_EXCEPTIONS = 5;

    public function report(Throwable $exception, int $status): void
    {
        Log::error('Unhandled exception', [
            'status' => $status,
            'exception' => $this->exceptionContext($exception),
            'request' => $this->requestContext(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function exceptionContext(Throwable $exception, int $depth = 0): array
    {
        $context = [
            'class' => $exception::class,
            'message' => $exception->getMessage(),
            'code' => $exception->getCode(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'trace' => $this->trace($exception),
        ];

        $previous = $exception->getPrevious();

        if ($previous !== null && $depth < self::MAX_PREVIOUS_EXCEPTIONS) {
            $context['previous'] = $this->exceptionContext($previous, $depth + 1);
        }

        return $context;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function trace(Throwable $exception): array
    {
        $frames = [];

        foreach (array_slice($exception->getTrace(), 0, self::MAX_TRACE_FRAMES) as $frame) {
            $frames[] = array_filter([
                'file' => $frame['file'] ?? null,
                'line' => $frame['line'] ?? null,
                'class' => $frame['class'] ?? null,
                'type' => $frame['type'] ?? null,
                'function' => $frame['function'],
            ], static fn (mixed $value): bool => $value !== null);
        }

        return $frames;
    }

    /**
     * @return array<string, mixed>
     */
    private function requestContext(): array
    {
        try {
            $request = request();
            $queryKeys = array_keys($request->query());

            return array_filter([
                'method' => $request->method(),
                'route' => $request->route()?->getName(),
                'uri' => $request->route()?->uri(),
                'ip' => $request->ip(),
                'user_id' => $this->userId($request),
                'query_keys' => $queryKeys === [] ? null : $queryKeys,
            ], static fn (mixed $value): bool => $value !== null);
        } catch (Throwable) {
            return [];
        }
    }

    private function userId(Request $request): int|string|null
    {
        try {
            $id = $request->user()?->getAuthIdentifier();

            return is_int($id) || is_string($id) ? $id : null;
        } catch (Throwable) {
            return null;
        }
    }
}

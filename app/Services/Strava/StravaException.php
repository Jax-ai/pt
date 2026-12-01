<?php

namespace App\Services\Strava;

use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * A failed Strava API call. Strava answers errors as {"message": "...", "errors": [{"resource", "field", "code"}]}.
 */
class StravaException extends RuntimeException
{
    /**
     * @param  array<int, array{resource?: string, field?: string, code?: string}>  $errors
     */
    public function __construct(string $message, public readonly int $status = 0, public readonly array $errors = [])
    {
        parent::__construct($message, $status);
    }

    public static function fromResponse(Response $response, string $action): self
    {
        $body = $response->json();
        $detail = is_array($body) ? ($body['message'] ?? null) : null;
        $errors = is_array($body) && is_array($body['errors'] ?? null) ? $body['errors'] : [];
        $fields = collect($errors)->map(fn ($e) => trim(($e['field'] ?? '').' '.($e['code'] ?? '')))->filter()->implode(', ');
        $message = match (true) {
            $response->status() === 429 => 'Strava rate limit reached – try again in 15 minutes.',
            $response->status() === 401 => 'Strava rejected the connection – reconnect Strava in Settings.',
            default => 'Strava '.$action.' failed ('.$response->status().')'.($detail ? ': '.$detail : '').($fields ? ' – '.$fields : ''),
        };

        return new self($message, $response->status(), $errors);
    }

    public function isUnauthorized(): bool
    {
        return $this->status === 401;
    }

    public function isRateLimited(): bool
    {
        return $this->status === 429;
    }

    public function isNotFound(): bool
    {
        return $this->status === 404;
    }
}

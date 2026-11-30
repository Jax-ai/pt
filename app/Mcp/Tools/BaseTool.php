<?php

namespace App\Mcp\Tools;

use App\Services\ProgramService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Throwable;

abstract class BaseTool extends Tool
{
    abstract protected function run(Request $request): Response|ResponseFactory;

    public function handle(Request $request): Response|ResponseFactory
    {
        try {
            return $this->run($request);
        } catch (ValidationException $e) {
            return Response::error('Invalid input: '.collect($e->errors())->flatten()->implode(' '));
        } catch (Throwable $e) {
            report($e);

            return Response::error($e->getMessage());
        }
    }

    protected function json(mixed $data): Response
    {
        return Response::text(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }

    protected function program(): ProgramService
    {
        return app(ProgramService::class);
    }

    protected function date(?string $value, ?CarbonImmutable $default = null): CarbonImmutable
    {
        if ($value === null || $value === '' || $value === 'today') {
            return $default ?? $this->program()->today();
        }
        if ($value === 'tomorrow') {
            return $this->program()->today()->addDay();
        }
        if (preg_match('/^day\s*(\d+)$/i', $value, $m)) {
            return $this->program()->dateForDay((int) $m[1]);
        }

        return CarbonImmutable::parse($value);
    }
}

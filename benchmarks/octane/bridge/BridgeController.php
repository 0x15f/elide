<?php

namespace Bench;

use Illuminate\Database\Query\Expression;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use ReflectionClass;
use ReflectionFunction;
use RuntimeException;

use function Rawdog\rawdog as sql;

final class BridgeController
{
    public function __invoke(string $phase): JsonResponse
    {
        $callback = sql(...);
        $helper = (new ReflectionFunction($callback))->getFileName();
        $file = (new ReflectionClass(self::class))->getFileName();
        $body = [
            'health' => (new HealthController)(),
            'phase' => $phase,
            'controller' => substr($file, strlen(base_path()) + 1),
            'controller_sha256' => hash_file('sha256', $file),
            'helper' => substr($helper, strlen(base_path('vendor/0x15f/'))),
            'helper_sha256' => hash_file('sha256', $helper),
        ];

        if ($phase === 'invalid') {
            try {
                sql('? AS rejected', [1]);
            } catch (InvalidArgumentException $failure) {
                return new JsonResponse($body + ['exception' => $failure::class, 'message' => $failure->getMessage()], 422);
            }
            throw new RuntimeException('Unexpected binding acceptance.');
        }

        $value = match ($phase) {
            'before' => '2 AS dynamic_value',
            'after' => '3 AS dynamic_value',
        };
        $expressions = [sql('1 AS literal_value'), sql($value), sql(value: '4 AS named_value'), $callback('5 AS callable_value')];
        foreach ($expressions as $expression) {
            if ($expression::class !== Expression::class) {
                throw new RuntimeException('Unexpected expression type.');
            }
        }

        return new JsonResponse($body + ['row' => DB::query()->select($expressions)->first()]);
    }
}

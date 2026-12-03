<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Callback;

use MohamadZatar\Nafath\Core\Contracts\Driver;
use MohamadZatar\Nafath\Core\Dto\CallbackRequest;
use MohamadZatar\Nafath\Core\Dto\VerifiedCallback;
use MohamadZatar\Nafath\Core\Exception\CallbackVerificationException;

/**
 * Runs every authentication factor a callback needs and produces a VerifiedCallback.
 *
 * The factors are the union of what the driver requires (fixed in code) and any extra
 * factors listed in configuration under callback.factors. Configuration can only add
 * checks; it can never remove one the driver requires.
 */
final class CallbackAuthenticator
{
    public function __construct(private readonly VerifierFactory $verifiers = new VerifierFactory) {}

    /**
     * @param  array<string, mixed>  $config  the driver's callback block: factor configs keyed
     *                                        by factor name, plus an optional "factors" list
     *
     * @throws CallbackVerificationException when any factor fails.
     */
    public function authenticate(Driver $driver, CallbackRequest $request, array $config): VerifiedCallback
    {
        $claims = [];
        $passed = [];

        foreach (self::factors($driver, $config) as $factor) {
            /** @var array<string, mixed> $factorConfig */
            $factorConfig = is_array($config[$factor] ?? null) ? $config[$factor] : [];

            $result = $this->verifiers->make($factor)->verify($request, $factorConfig);

            if ($result !== null) {
                $claims = $result;
            }

            $passed[] = $factor;
        }

        return new VerifiedCallback($request, $claims, $passed);
    }

    /**
     * @param  array<string, mixed>  $config
     * @return list<string>
     */
    public static function factors(Driver $driver, array $config): array
    {
        $extra = array_values(array_filter(
            (array) ($config['factors'] ?? []),
            static fn (mixed $f): bool => is_string($f) && $f !== ''
        ));

        /** @var list<string> $all */
        $all = array_values(array_unique([...$driver->callbackPolicy()->requiredFactors, ...$extra]));

        return $all;
    }
}

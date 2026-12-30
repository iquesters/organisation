<?php

namespace Iquesters\Organisation\Support;

use Closure;
use Illuminate\Validation\ValidationException;
use Iquesters\Organisation\Models\Organisation;

/**
 * May an organisation be made inactive now? Other modules say why not, without this module
 * knowing them (e.g. event: it has events that are not over yet). In a module's service
 * provider (only when this class exists):
 *
 *     OrganisationClosing::blocker('event', fn (Organisation $o): array => ['It has 2 events that are not over yet…']);
 */
class OrganisationClosing
{
    /** @var array<string, Closure(Organisation): array<int, string>> */
    private static array $blockers = [];

    public static function blocker(string $module, Closure $check): void
    {
        self::$blockers[$module] = $check;
    }

    /** @return array<int, string> why it must stay active (every module asked); none: it may be made inactive */
    public static function reasons(Organisation $organisation): array
    {
        $reasons = [];
        foreach (self::$blockers as $check) {
            array_push($reasons, ...array_filter(array_map('trim', $check($organisation))));
        }

        return array_values(array_unique($reasons));
    }

    /** @throws ValidationException on "status", when it must stay active */
    public static function check(Organisation $organisation): void
    {
        if ($reasons = self::reasons($organisation)) {
            throw ValidationException::withMessages(['status' => "{$organisation->name} can't be made inactive. ".implode(' ', $reasons)]);
        }
    }
}

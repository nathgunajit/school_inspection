<?php

namespace App\Support;

/**
 * 10-12-2026: the words a settings switch shows for its state, by kind of setting:
 * modules Enabled / Disabled, things on screen Shown / Hidden, rules and options On / Off.
 * Used by <x-setting-switch> and <x-state-pill>.
 */
final class SettingState
{
    public const WORDS = [
        'onoff' => ['On', 'Off'],
        'enable' => ['Enabled', 'Disabled'],
        'show' => ['Shown', 'Hidden'],
    ];

    /** @return array{0: string, 1: string} */
    public static function words(string $kind): array
    {
        return self::WORDS[$kind] ?? self::WORDS['onoff'];
    }

    /** A value for the Settings Overview cards, shown as a pill. */
    public static function pill(bool $on, string $kind = 'onoff', ?string $extra = null): array
    {
        return ['pill' => true, 'on' => $on, 'kind' => $kind, 'extra' => $extra];
    }
}

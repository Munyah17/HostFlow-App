<?php

declare(strict_types=1);

namespace App\Services\Domains;

use App\Services\Settings;

/** Registry of domain registrar implementations, selected by the `domain_registrar` setting. */
final class RegistrarRegistry
{
    /** @return array<string, string> id => label */
    public static function types(): array
    {
        return [
            'manual' => 'Manual (staff registers at the registrar panel)',
            'nivacity' => 'Nivacity API',
        ];
    }

    /** The registrar selected in Settings → Domain registrar. */
    public static function current(): DomainRegistrarInterface
    {
        $type = (string) Settings::get('domain_registrar', 'manual');
        return self::make($type);
    }

    public static function make(string $type): DomainRegistrarInterface
    {
        return match ($type) {
            'nivacity' => new NivacityRegistrar(),
            default => new ManualRegistrar(),
        };
    }

    /** True when an API registrar (not manual) is configured and enabled. */
    public static function apiEnabled(): bool
    {
        $type = (string) Settings::get('domain_registrar', 'manual');
        return $type !== 'manual' && $type !== '';
    }
}

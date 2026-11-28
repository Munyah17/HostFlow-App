<?php

declare(strict_types=1);

namespace App\Services\Domains;

use App\Services\Hosting\ProviderResult;

/**
 * Manual registrar: domains are registered by staff at the registrar panel.
 * This is the fallback mode — every operation reports "manual" so HostFlow
 * keeps its existing pending_registration → mark-registered workflow.
 */
final class ManualRegistrar implements DomainRegistrarInterface
{
    public function id(): string
    {
        return 'manual';
    }

    public function label(): string
    {
        return 'Manual (staff registers at registrar panel)';
    }

    public function testConnection(): ProviderResult
    {
        return ProviderResult::ok('Manual mode — no API connection needed.');
    }

    public function checkAvailability(string $domain): ProviderResult
    {
        return ProviderResult::ok('OK', ['available' => null, 'price' => null, 'premium' => false, 'reason' => 'Availability is checked manually at the registrar.']);
    }

    public function register(string $domain, int $years, array $contact): ProviderResult
    {
        return ProviderResult::fail('Manual mode: register the domain at the registrar panel, then mark it registered in HostFlow.');
    }

    public function renew(string $domain, int $years): ProviderResult
    {
        return ProviderResult::fail('Manual mode: renew the domain at the registrar panel.');
    }

    public function getDomain(string $domain): ProviderResult
    {
        return ProviderResult::fail('Manual mode: no registrar API to query.');
    }

    public function setNameservers(string $domain, array $nameservers): ProviderResult
    {
        return ProviderResult::fail('Manual mode: set nameservers at the registrar panel.');
    }
}

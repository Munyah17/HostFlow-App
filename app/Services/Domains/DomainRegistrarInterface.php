<?php

declare(strict_types=1);

namespace App\Services\Domains;

use App\Services\Hosting\ProviderResult;

/**
 * A domain registrar API (Nivacity, manual, ...).
 * All methods return ProviderResult; data shapes are documented per method.
 */
interface DomainRegistrarInterface
{
    /** Unique id: 'manual', 'nivacity', ... */
    public function id(): string;

    public function label(): string;

    /** Verify credentials/connectivity. */
    public function testConnection(): ProviderResult;

    /**
     * Check whether a domain can be registered.
     * Returns data: ['available' => bool, 'price' => ?float, 'premium' => bool, 'reason' => ?string]
     */
    public function checkAvailability(string $domain): ProviderResult;

    /**
     * Register a domain. $contact is the registrant contact array
     * (first_name, last_name, email, phone, address, city, country, postal_code).
     * Returns data: ['reference' => string, 'expiry_date' => ?string (Y-m-d), 'nameservers' => ?string]
     */
    public function register(string $domain, int $years, array $contact): ProviderResult;

    /**
     * Renew a domain for $years years.
     * Returns data: ['expiry_date' => ?string (Y-m-d), 'reference' => ?string]
     */
    public function renew(string $domain, int $years): ProviderResult;

    /**
     * Fetch current registrar state of a domain.
     * Returns data: ['status' => string, 'expiry_date' => ?string, 'nameservers' => ?string, 'reference' => ?string]
     */
    public function getDomain(string $domain): ProviderResult;

    /**
     * Set nameservers for a domain (optional; used when linking to hosting).
     * Returns data: ['nameservers' => string]
     */
    public function setNameservers(string $domain, array $nameservers): ProviderResult;
}

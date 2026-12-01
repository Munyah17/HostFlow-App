<?php

declare(strict_types=1);

namespace App\Services\Site;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Env;
use App\Core\Request;
use App\Services\Settings;

/**
 * Maps the request hostname onto one of four roles:
 *   site    — marketing website (CMS)
 *   admin   — staff portal (login first)
 *   client  — client zone (login first)
 *   unified — everything on one host (local / unmatched)
 *
 * Production: globalspaceweb.co.zw, admin.globalspaceweb.co.zw,
 * clientzone.globalspaceweb.co.zw. Local 127.0.0.1 stays unified so the
 * CMS, admin and client zone can all be previewed on one port.
 */
final class SiteHosts
{
    public const SITE = 'site';
    public const ADMIN = 'admin';
    public const CLIENT = 'client';
    public const UNIFIED = 'unified';

    private const LOOPBACK = ['127.0.0.1', 'localhost', '::1'];

    /** Staff/admin path prefixes used to pick a host for absolute URLs. */
    private const ADMIN_PREFIXES = [
        '/dashboard', '/customers', '/hosting', '/nodejs', '/vps', '/email-hosting',
        '/domains', '/billing', '/payments', '/automation', '/backups', '/queue',
        '/ai-usage', '/support', '/whatsapp', '/reports', '/expenses', '/integrations',
        '/staff', '/activity-log', '/settings', '/website',
    ];

    public static function role(): string
    {
        $host = self::normalize(Request::host());
        if (in_array($host, self::LOOPBACK, true)) {
            return self::UNIFIED;
        }
        $site = self::hostFor(self::SITE);
        $admin = self::hostFor(self::ADMIN);
        $client = self::hostFor(self::CLIENT);
        if ($site === '' && $admin === '' && $client === '') {
            return self::UNIFIED;
        }
        if ($admin !== '' && $host === $admin) {
            return self::ADMIN;
        }
        if ($client !== '' && $host === $client) {
            return self::CLIENT;
        }
        if ($site !== '' && $host === $site) {
            return self::SITE;
        }
        return self::UNIFIED;
    }

    public static function isUnified(): bool
    {
        return self::role() === self::UNIFIED;
    }

    public static function hostFor(string $portal): string
    {
        return match ($portal) {
            self::SITE => self::configured('site_host', 'SITE_HOST'),
            self::ADMIN => self::configured('admin_host', 'ADMIN_HOST'),
            self::CLIENT => self::configured('client_host', 'CLIENT_HOST'),
            default => '',
        };
    }

    /**
     * Rewrite `/` on the portal hosts so guests land on login and signed-in
     * users land in their portal. Marketing `/` is left alone.
     */
    public static function rewritePath(string $path): string
    {
        if ($path !== '/') {
            return $path;
        }
        $role = self::role();
        if ($role === self::ADMIN) {
            return Auth::isStaff() ? '/dashboard' : '/login';
        }
        if ($role === self::CLIENT) {
            return Auth::isClient() ? '/client' : '/login';
        }
        return $path;
    }

    /**
     * URL on a given portal. Relative when the request is already on that
     * portal (or unified); absolute otherwise.
     */
    public static function url(string $portal, string $path = '/'): string
    {
        $path = self::normalizePath($path);
        $role = self::role();
        if ($role === self::UNIFIED || $role === $portal) {
            return url($path);
        }
        $host = self::hostFor($portal);
        if ($host === '') {
            return url($path);
        }
        return self::scheme() . '://' . $host . self::basePath() . ($path === '/' ? '/' : $path);
    }

    /** Absolute URL that picks site / admin / client from the path. */
    public static function absolute(string $path = '/', array $query = []): string
    {
        $path = self::normalizePath($path);
        $portal = self::portalForPath($path);
        $host = self::hostFor($portal);
        $role = self::role();
        if ($host === '' || $role === self::UNIFIED) {
            $base = rtrim((string) Env::get('APP_URL', ''), '/');
            if ($base === '') {
                $base = self::scheme() . '://' . (Request::host() ?: 'localhost') . self::basePath();
            }
            $url = $base . ($path === '/' ? '/' : $path);
        } else {
            $url = self::scheme() . '://' . $host . self::basePath() . ($path === '/' ? '/' : $path);
        }
        return $query ? $url . '?' . http_build_query($query) : $url;
    }

    public static function portalForPath(string $path): string
    {
        $path = self::normalizePath($path);
        if ($path === '/client' || str_starts_with($path, '/client/')) {
            return self::CLIENT;
        }
        if ($path === '/register' || str_starts_with($path, '/register')) {
            return self::CLIENT;
        }
        foreach (self::ADMIN_PREFIXES as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return self::ADMIN;
            }
        }
        return self::SITE;
    }

    /**
     * Shared session cookie parent domain when admin + client are subdomains
     * of the marketing host, so a guest checkout on the website stays signed
     * in after the redirect to the client zone.
     */
    public static function cookieDomain(): ?string
    {
        if (self::role() === self::UNIFIED) {
            return null;
        }
        $site = self::hostFor(self::SITE);
        $admin = self::hostFor(self::ADMIN);
        $client = self::hostFor(self::CLIENT);
        if ($site === '' || $admin === '' || $client === '') {
            return null;
        }
        $suffix = '.' . $site;
        if (str_ends_with($admin, $suffix) && str_ends_with($client, $suffix)) {
            return $suffix;
        }
        return null;
    }

    public static function scheme(): string
    {
        $host = self::normalize(Request::host());
        if (in_array($host, self::LOOPBACK, true)) {
            return Request::isHttps() ? 'https' : 'http';
        }
        return 'https';
    }

    public static function loginLabel(): string
    {
        return match (self::role()) {
            self::ADMIN => 'Staff portal',
            self::CLIENT => 'Client Portal',
            default => 'Sign in',
        };
    }

    private static function configured(string $settingKey, string $envKey): string
    {
        $fromEnv = trim((string) Env::get($envKey, ''));
        if ($fromEnv !== '') {
            return self::normalize($fromEnv);
        }
        if (!Database::isConnected()) {
            return '';
        }
        try {
            return self::normalize((string) Settings::get($settingKey, ''));
        } catch (\Throwable) {
            return '';
        }
    }

    public static function normalize(string $host): string
    {
        $host = strtolower(trim($host));
        $host = preg_replace('#^https?://#', '', $host) ?? $host;
        $host = explode('/', $host, 2)[0];
        $host = preg_replace('/:\d+$/', '', $host) ?? $host;
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }
        return $host;
    }

    public static function normalizePath(string $path): string
    {
        if (preg_match('#^https?://#', $path)) {
            return $path;
        }
        $path = '/' . ltrim($path, '/');
        if ($path !== '/' && str_ends_with($path, '/')) {
            $path = rtrim($path, '/');
        }
        return $path === '' ? '/' : $path;
    }

    private static function basePath(): string
    {
        return Request::basePath();
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Hosting;

/**
 * Scans a cPanel/WHM server for the runtimes and tools available to hosting
 * accounts (PHP versions, Python/Node.js/Ruby selectors, Composer, nginx).
 * Results drive which product types HostFlow can sell on that server.
 *
 * Every probe is best-effort: a failed probe is reported as "unknown", never
 * as "not available" — WHM ACLs and CloudLinux variants differ per host.
 */
final class ServerCapabilities
{
    /**
     * Scan the provider and return a map of capability => ['label','status','detail'].
     * status: 'yes' | 'no' | 'unknown'
     */
    public static function scan(HostingProviderInterface $provider): array
    {
        $caps = [];
        if (!$provider instanceof CpanelWhmProvider) {
            return ['unsupported' => ['label' => 'Capability scan', 'status' => 'unknown', 'detail' => 'Only cPanel/WHM providers support capability scanning.']];
        }

        // ---- PHP versions (WHM MultiPHP) ----
        $php = $provider->phpVersions();
        $phpVersions = $php->success ? self::extractVersions($php->data) : [];
        if ($php->success && $phpVersions) {
            $caps['php'] = [
                'label' => 'PHP (MultiPHP)',
                'status' => 'yes',
                'detail' => implode(', ', $phpVersions),
            ];
        } elseif ($php->success) {
            $caps['php'] = ['label' => 'PHP (MultiPHP)', 'status' => 'unknown', 'detail' => 'WHM responded but no version list was returned.'];
        } else {
            $caps['php'] = ['label' => 'PHP (MultiPHP)', 'status' => 'unknown', 'detail' => $php->message];
        }

        // ---- Selectors: UAPI first, then deprecated cPanel API 2 (CloudLinux) ----
        $caps['python'] = self::selectorProbe($provider, 'Python (CloudLinux Selector)', [
            ['LangPython', 'python_get_installed_versions'],
            ['LangPython', 'python_get_vhost_versions'],
            ['PythonSelector', 'installed'],
        ]);
        $caps['nodejs'] = self::selectorProbe($provider, 'Node.js (cPanel/CloudLinux Selector)', [
            ['Nodejs', 'nodejs_get_installed_versions'],
            ['LangNodejs', 'nodejs_get_installed_versions'],
            ['NodejsSelector', 'installed'],
        ]);
        $caps['ruby'] = self::selectorProbe($provider, 'Ruby (CloudLinux Selector)', [
            ['LangRuby', 'ruby_get_installed_versions'],
            ['RubySelector', 'installed'],
        ]);
        $caps['composer'] = self::selectorProbe($provider, 'Composer', [
            ['LangComposer', 'composer_get_installed_versions'],
        ]);

        // ---- Web server / nginx (WHM servicestatus returns [{name, running, ...}]) ----
        $svc = $provider->serviceStatus();
        if ($svc->success) {
            $hasNginx = self::hasService($svc->data, 'nginx');
            $caps['nginx'] = [
                'label' => 'nginx',
                'status' => $hasNginx ? 'yes' : 'no',
                'detail' => $hasNginx
                    ? 'nginx service detected on the server.'
                    : 'No nginx service detected — the server runs Apache/LiteSpeed. nginx is server-level and cannot be enabled per account.',
            ];
        } else {
            $caps['nginx'] = ['label' => 'nginx', 'status' => 'unknown', 'detail' => $svc->message];
        }

        return $caps;
    }

    /**
     * Try each [module, func] probe; first success wins.
     * Prefers UAPI (official), then cPanel API 2 via WHM `cpanel` (apiversion=2)
     * for CloudLinux selectors that never gained a UAPI equivalent.
     */
    private static function selectorProbe(CpanelWhmProvider $provider, string $label, array $probes): array
    {
        $lastError = null;
        $missingHint = false;
        foreach ($probes as [$module, $func]) {
            $r = $provider->cpanelUapi($module, $func);
            if ($r->success) {
                return self::selectorYes($label, $r->data);
            }
            $lastError = $r->message;
            $missingHint = $missingHint || self::selectorMissing($r->message);
            if (preg_match('/failed to load module|can\'t locate cpanel\/api/i', $r->message) === 1) {
                continue;
            }

            $r2 = $provider->cpanelApi2($module, $func);
            if ($r2->success) {
                return self::selectorYes($label, $r2->data);
            }
            $lastError = $r2->message;
            $missingHint = $missingHint || self::selectorMissing($r2->message);
        }
        // Missing module/function means the selector is not installed; other errors are inconclusive.
        $missing = $missingHint || self::selectorMissing($lastError);
        return [
            'label' => $label,
            'status' => $missing ? 'no' : 'unknown',
            'detail' => $missing ? 'Not installed on this server.' : ($lastError ?: 'Probe failed.'),
        ];
    }

    private static function selectorMissing(?string $message): bool
    {
        return $message !== null && $message !== '' && preg_match(
            '/unknown (function|module)|does not exist|not found|could not find (function|module)|failed to load module|can\'t locate cpanel\/api/i',
            $message
        ) === 1;
    }

    /** @return array{label:string,status:string,detail:string} */
    private static function selectorYes(string $label, mixed $data): array
    {
        $versions = self::extractVersions($data);
        return [
            'label' => $label,
            'status' => 'yes',
            'detail' => $versions ? implode(', ', $versions) : 'Selector available (no version list returned).',
        ];
    }

    /**
     * Collect version strings from WHM/UAPI payloads.
     * Understands EasyApache names (`ea-php81` → `8.1`) and dotted versions (`8.3.1`, `3.11`).
     */
    private static function extractVersions(mixed $data, int $depth = 0): array
    {
        if ($depth > 6) {
            return [];
        }
        $out = [];
        $collect = static function (string $value) use (&$out): void {
            $value = trim($value);
            if ($value === '') {
                return;
            }
            if (preg_match('/php(\d)(\d{1,2})$/i', $value, $m)) {
                $out[] = $m[1] . '.' . (int) $m[2];
                return;
            }
            if (preg_match('/^\d+\.\d+(\.\d+)?$/', $value)) {
                $out[] = $value;
            }
        };
        if (is_string($data)) {
            $collect($data);
            return array_values(array_unique($out));
        }
        if (!is_array($data)) {
            return [];
        }
        foreach ($data as $value) {
            if (is_string($value) || is_int($value) || is_float($value)) {
                $collect((string) $value);
            } elseif (is_array($value)) {
                $out = array_merge($out, self::extractVersions($value, $depth + 1));
            }
        }
        return array_values(array_unique($out));
    }

    /** True when WHM servicestatus lists a daemon whose name contains $needle. */
    private static function hasService(mixed $data, string $needle): bool
    {
        if (!is_array($data)) {
            return false;
        }
        $list = $data['service'] ?? $data;
        if (!is_array($list)) {
            return false;
        }
        foreach ($list as $item) {
            if (is_array($item)) {
                $name = (string) ($item['name'] ?? $item['display_name'] ?? '');
                if ($name !== '' && stripos($name, $needle) !== false) {
                    return true;
                }
            } elseif (is_string($item) && stripos($item, $needle) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Map scan results to product recommendations: which HostFlow plan types
     * this server can actually deliver.
     */
    public static function productFit(array $caps): array
    {
        $phpVersions = [];
        if (($caps['php']['status'] ?? '') === 'yes') {
            preg_match_all('/(\d+)\.(\d+)/', (string) $caps['php']['detail'], $m);
            foreach ($m[0] as $v) {
                $phpVersions[] = (float) $v;
            }
        }
        $hasPhp81 = (bool) array_filter($phpVersions, fn ($v) => $v >= 8.1);
        $fit = [
            'web' => ['label' => 'Web hosting (PHP)', 'ok' => $hasPhp81 || ($caps['php']['status'] ?? '') === 'yes', 'note' => $hasPhp81 ? 'PHP 8.1+ available — Laravel-ready.' : 'PHP available.'],
            'nodejs' => ['label' => 'Node.js hosting', 'ok' => ($caps['nodejs']['status'] ?? '') === 'yes', 'note' => ($caps['nodejs']['detail'] ?? '')],
            'vps' => ['label' => 'VPS', 'ok' => true, 'note' => 'Independent of this server — provisioned manually at your VPS provider.'],
            'email' => ['label' => 'Email hosting', 'ok' => true, 'note' => 'cPanel email accounts.'],
        ];
        // Derived products
        $fit['laravel'] = ['label' => 'Laravel hosting', 'ok' => $hasPhp81, 'note' => $hasPhp81 ? 'PHP 8.1+ and Composer ' . (($caps['composer']['status'] ?? '') === 'yes' ? 'available.' : 'unknown.') : 'Needs PHP 8.1+.'];
        $fit['python'] = ['label' => 'Python apps (Flask/Django)', 'ok' => ($caps['python']['status'] ?? '') === 'yes', 'note' => ($caps['python']['detail'] ?? '')];
        return $fit;
    }
}

<?php

if (!function_exists('saasPolicy')) {

    function saasPolicy(): array
    {
        static $policy = null;
        if ($policy !== null) {
            return $policy;
        }
        $policy = ['active' => false];
        $file = defined('DATA_PATH') ? DATA_PATH . 'saas_policy.json' : null;
        if ($file && is_file($file)) {
            $raw = @file_get_contents($file);
            $data = ($raw === false) ? null : json_decode($raw, true);
            if (is_array($data) && isset($data['version'])) {
                $policy = $data;
                $policy['active'] = true;
            }
        }
        return $policy;
    }

    function saasMode(): bool
    {
        return !empty(saasPolicy()['active']);
    }

    function saasFeature(string $key, bool $default = true): bool
    {
        $p = saasPolicy();
        if (empty($p['active'])) {
            return $default;
        }
        return (bool)($p['features'][$key] ?? $default);
    }

    function saasPlan(): string
    {
        $p = saasPolicy();
        return empty($p['active']) ? '' : (string)($p['plan'] ?? '');
    }

    function saasIsTrial(): bool
    {
        $p = saasPolicy();
        return !empty($p['active']) && !empty($p['trial']);
    }

    function saasTrialExpired(): bool
    {
        $p = saasPolicy();
        if (empty($p['active']) || empty($p['trial'])) {
            return false;
        }
        $ends = $p['trial_ends_at'] ?? null;
        if (!$ends) {
            return false;
        }
        $ts = strtotime((string)$ends);
        return $ts !== false && $ts < time();
    }

    function saasReadOnly(): bool
    {
        return saasTrialExpired();
    }

    function saasBillingReminder(): ?array
    {
        $p = saasPolicy();
        if (empty($p['active'])) {
            return null;
        }
        $end = $p['billing_period_end'] ?? null;
        if (!$end) {
            return null;
        }
        $ts = strtotime((string)$end);
        if ($ts === false) {
            return null;
        }
        $now = time();
        $days = (int)floor((strtotime(date('Y-m-d', $ts)) - strtotime(date('Y-m-d', $now))) / 86400);
        $cancelling = !empty($p['cancelling']);
        if (!$cancelling && $days > 7) {
            return null;
        }
        if (!$cancelling && $days > 0) {
            $start = $p['billing_period_start'] ?? null;
            if ($start) {
                $startTs = strtotime((string)$start);
                if ($startTs !== false && ($now - $startTs) < 3 * 86400) {
                    return null;
                }
            }
        }
        return [
            'date'       => (string)$end,
            'days'       => $days,
            'past_due'   => $ts < $now,
            'cancelling' => $cancelling,
        ];
    }

    function saasQuota(): ?array
    {
        $p = saasPolicy();
        return (empty($p['active']) || !isset($p['quota'])) ? null : $p['quota'];
    }

    function saasBackups(): ?array
    {
        $p = saasPolicy();
        return (empty($p['active']) || !isset($p['backups'])) ? null : $p['backups'];
    }

    function saasAiConfig(): ?array
    {
        $p = saasPolicy();
        return (empty($p['active']) || !isset($p['ai'])) ? null : $p['ai'];
    }

    function saasWebhooks(): ?array
    {
        $p = saasPolicy();
        return (empty($p['active']) || !isset($p['webhooks'])) ? null : $p['webhooks'];
    }

    function saasCapture(): ?array
    {
        $p = saasPolicy();
        return (empty($p['active']) || !isset($p['capture'])) ? null : $p['capture'];
    }

    function saasMandatoryModules(): array
    {
        $p = saasPolicy();
        if (empty($p['active']) || !isset($p['modules']['mandatory'])) {
            return [];
        }
        $list = $p['modules']['mandatory'];
        return is_array($list) ? array_values(array_map('strval', $list)) : [];
    }

    function saasModuleMandatory(string $path): bool
    {
        return in_array($path, saasMandatoryModules(), true);
    }

    function saasDataDirBytes(): int
    {
        if (!defined('DATA_PATH') || !is_dir(DATA_PATH)) {
            return 0;
        }
        $bytes = 0;
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(DATA_PATH, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $file) {
            if ($file->isFile()) {
                $bytes += $file->getSize();
            }
        }
        return $bytes;
    }
}
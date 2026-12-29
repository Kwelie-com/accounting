<?php

class WebhookDispatcher {
    protected int $timeout = 10;
    protected int $connectTimeout = 5;

    public function __construct(protected PDO $pdo) {}

    public function emit(string $eventType, $data, int $userId = 0): array {
        $summary = ['matched' => 0, 'delivered' => 0, 'failed' => 0];
        try {
            $webhooks = $this->matchingWebhooks($eventType);
        } catch (Throwable $e) {
            return $summary;
        }
        foreach ($webhooks as $wh) {
            $summary['matched']++;
            try {
                $ok = $this->deliver($wh, $eventType, $data, $userId);
            } catch (Throwable $e) {
                $ok = false;
            }
            if ($ok) { $summary['delivered']++; } else { $summary['failed']++; }
        }
        return $summary;
    }

    protected function matchingWebhooks(string $eventType): array {
        $out = [];
        if (function_exists('saasMode') && saasMode()) {
            $out = array_merge($out, $this->saasMatchingWebhooks($eventType));
        }
        $stmt = $this->pdo->prepare(
            "SELECT * FROM webhooks WHERE is_active = 1 AND is_deleted = 0"
        );
        $stmt->execute();
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $wh) {
            $types = array_map('trim', explode(',', (string)($wh['event_types'] ?? '')));
            if (in_array($eventType, $types, true)) {
                $out[] = $wh;
            }
        }
        return $out;
    }

    protected function saasMatchingWebhooks(string $eventType): array {
        $cfg = function_exists('saasWebhooks') ? saasWebhooks() : null;
        if (!$cfg || empty($cfg['enabled'])) return [];
        $types = (string)($cfg['event_types'] ?? 'all');
        if ($types !== 'all') {
            $list = array_map('trim', explode(',', $types));
            if (!in_array($eventType, $list, true)) return [];
        }
        $secret = (string)($cfg['secret'] ?? '');
        $dest = (string)($cfg['ingest_url'] ?? '');
        if ($dest === '') return [];
        return [[
            'id'          => 0,
            'url'         => $dest,
            'secret'      => $secret,
            'event_types' => $types,
            'saas'        => true,
        ]];
    }

    protected function deliver(array $wh, string $eventType, $data, int $userId): bool {
        $id = 'wh_' . bin2hex(random_bytes(8));
        $ts = time();
        $payloadArr = [
            'id'         => $id,
            'type'       => $eventType,
            'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'data'       => $data,
        ];
        if (!empty($wh['saas']) && function_exists('saasPolicy')) {
            $payloadArr['tenant'] = (string)(saasPolicy()['slug'] ?? '');
        }
        $payload = json_encode($payloadArr);
        $secret    = (string)($wh['secret'] ?? '');
        $signature = self::sign($secret, $payload, $ts);
        $headers = [
            'Content-Type: application/json',
            'X-Webhook-Id: ' . $id,
            'X-Webhook-Type: ' . $eventType,
            'X-Webhook-Timestamp: ' . $ts,
            'X-Webhook-Signature: ' . $signature,
        ];
        try {
            $resp = $this->httpPost((string)$wh['url'], $payload, $headers);
        } catch (Throwable $e) {
            $resp = ['code' => 0, 'body' => $e->getMessage()];
        }
        $code = (int)($resp['code'] ?? 0);
        $body = (string)($resp['body'] ?? '');
        $ok   = $code >= 200 && $code < 300;
        if (empty($wh['saas'])) {
            $this->logDelivery((int)$wh['id'], $eventType, $payload, $code, $body, $ok ? 'success' : 'failed');
        }
        return $ok;
    }

    protected function httpPost(string $url, string $body, array $headers): array {
        if (!function_exists('curl_init')) {
            return ['code' => 0, 'body' => 'curl unavailable'];
        }
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $this->connectTimeout);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        $respBody = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        if ($respBody === false) {
            return ['code' => 0, 'body' => $err !== '' ? $err : 'request failed'];
        }
        return ['code' => $code, 'body' => (string)$respBody];
    }

    protected function logDelivery(int $webhookId, string $eventType, string $payload, int $code, string $body, string $status): void {
        try {
            $stmt = $this->pdo->prepare(
                "INSERT INTO webhook_deliveries
                    (webhook_id, event_type, payload, response_code, response_body, attempt, status, created_at)
                 VALUES (?, ?, ?, ?, ?, 1, ?, ?)"
            );
            $stmt->execute([
                $webhookId,
                $eventType,
                $payload,
                $code,
                mb_substr($body, 0, 2000),
                $status,
                gmdate('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
        }
    }

    public static function sign(string $secret, string $payload, int $timestamp): string {
        $hmac = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
        return 't=' . $timestamp . ',v1=' . $hmac;
    }

    public static function verify(string $secret, string $payload, string $signatureHeader): bool {
        $ts = null;
        $v1 = null;
        foreach (explode(',', $signatureHeader) as $part) {
            $eq = strpos($part, '=');
            if ($eq === false) { continue; }
            $k = trim(substr($part, 0, $eq));
            $v = trim(substr($part, $eq + 1));
            if ($k === 't')  { $ts = (int)$v; }
            if ($k === 'v1') { $v1 = $v; }
        }
        if ($ts === null || $v1 === null) { return false; }
        $expected = self::sign($secret, $payload, $ts);
        return hash_equals($expected, $signatureHeader);
    }
}

function api_emit_webhook(PDO $pdo, string $eventType, $data, int $userId = 0, ?WebhookDispatcher $dispatcher = null): array {
    $dispatcher = $dispatcher ?? new WebhookDispatcher($pdo);
    return $dispatcher->emit($eventType, $data, $userId);
}

function api_webhook_event_for_handler(string $handler): ?string {
    static $map = [
        'api_accounts_create'        => 'account.created',
        'api_accounts_update'        => 'account.updated',
        'api_accounts_delete'        => 'account.deleted',
        'api_journal_create'         => 'journal.created',
        'api_journal_update'         => 'journal.updated',
        'api_journal_delete'         => 'journal.deleted',
        'api_transactions_create'    => 'transaction.created',
        'api_transactions_update'    => 'transaction.updated',
        'api_transactions_delete'    => 'transaction.deleted',
        'api_periods_create'         => 'period.created',
        'api_periods_update'         => 'period.updated',
        'api_periods_close'          => 'period.closed',
        'api_periods_reopen'         => 'period.reopened',
        'api_vat_periods_create'     => 'vat_period.created',
        'api_vat_periods_update'     => 'vat_period.updated',
        'api_vat_periods_close'      => 'vat_period.closed',
        'api_vat_periods_reopen'     => 'vat_period.reopened',
        'api_vat_rates_create'       => 'vat_rate.created',
        'api_vat_rates_update'       => 'vat_rate.updated',
        'api_vat_rates_delete'       => 'vat_rate.deleted',
        'api_vat_rates_default'      => 'vat_rate.defaulted',
        'api_modules_call_action'    => 'module.action',
    ];
    return $map[$handler] ?? null;
}
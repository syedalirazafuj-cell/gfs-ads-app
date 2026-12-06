<?php
/**
 * TikTok Marketing API v1.3 client.
 *
 * Token comes ONLY from the private config (private/config.php, outside the
 * web root). The TikTok token is long-term (non-expiring) once the owner
 * completes the one-time advertiser authorisation.
 *
 * Campaigns are ALWAYS created with operation_status = DISABLE (owner rule:
 * nothing launches without his approval).
 *
 * Custom identity note (from the API plan): use the real @globalfreesouq
 * identity, ads-only display; customised identity is deprecated.
 */
declare(strict_types=1);

final class TikTokAdsClient
{
    private string $token;
    private string $advertiserId;
    private string $base;

    public function __construct()
    {
        $this->token        = (string)cfg('tiktok.access_token', '');
        $this->advertiserId = (string)cfg('tiktok.advertiser_id', '');
        $this->base         = rtrim((string)cfg('tiktok.api_base', 'https://business-api.tiktok.com/open_api/v1.3'), '/');
    }

    public function isConfigured(): bool
    {
        return $this->token !== '' && $this->advertiserId !== '';
    }

    private function notConnected(): array
    {
        return ['ok' => false, 'connected' => false, 'error' => 'not_connected', 'data' => null];
    }

    /**
     * Integrated report (campaign level, daily) for a date range.
     * TODO (token phase): confirm metrics list + paging against the live
     * advertiser 7715702382172422150 and wire rows into daily_stats via
     * cron/pull_stats.php.
     */
    public function getCampaignStats(string $startDate, string $endDate): array
    {
        if (!$this->isConfigured()) {
            return $this->notConnected();
        }
        $query = http_build_query([
            'advertiser_id' => $this->advertiserId,
            'report_type'   => 'BASIC',
            'data_level'    => 'AUCTION_CAMPAIGN',
            'dimensions'    => json_encode(['campaign_id', 'stat_time_day']),
            'metrics'       => json_encode(['impressions', 'clicks', 'spend', 'conversion', 'cost_per_conversion']),
            'start_date'    => $startDate,
            'end_date'      => $endDate,
            'page'          => 1,
            'page_size'     => 100,
        ]);
        return $this->request('GET', $this->base . '/report/integrated/get/?' . $query);
    }

    /**
     * Create a campaign in DISABLED state from a dashboard brief.
     * $brief: name, objective_type (default WEB_CONVERSIONS), budget,
     * budget_mode (default BUDGET_MODE_DAY).
     * TODO (token phase): ad group creation (Gulf location IDs to confirm
     * via /tool/targeting/search/ at build time — commonly SA 682, AE 784,
     * OM 512, QA 634, KW 414, BH 48) + ad creation with the library
     * creative and the real @globalfreesouq identity.
     */
    public function createCampaignDisabled(array $brief): array
    {
        if (!$this->isConfigured()) {
            return $this->notConnected();
        }
        $payload = [
            'advertiser_id'    => $this->advertiserId,
            'campaign_name'    => $brief['name'],
            'objective_type'   => $brief['objective_type'] ?? 'WEB_CONVERSIONS',
            'budget_mode'      => $brief['budget_mode'] ?? 'BUDGET_MODE_DAY',
            'budget'           => isset($brief['daily_budget']) ? (float)$brief['daily_budget'] : null,
            'operation_status' => 'DISABLE', // never ENABLE at creation
        ];
        return $this->request('POST', $this->base . '/campaign/create/', $payload);
    }

    private function request(string $method, string $url, ?array $payload = null): array
    {
        $ch = curl_init($url);
        $headers = ['Access-Token: ' . $this->token];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CUSTOMREQUEST  => $method,
        ]);
        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $raw  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['ok' => false, 'connected' => true, 'error' => 'curl: ' . $err, 'data' => null];
        }
        $data = json_decode((string)$raw, true);
        $ok = $code >= 200 && $code < 300 && (($data['code'] ?? -1) === 0);
        return [
            'ok'        => $ok,
            'connected' => true,
            'error'     => $ok ? null : (($data['message'] ?? 'HTTP ' . $code)),
            'data'      => $data['data'] ?? $data,
        ];
    }
}

<?php
/**
 * Meta Marketing API client (Facebook / Instagram ads).
 *
 * Token comes ONLY from the private config (private/config.php, outside the
 * web root). Until the token phase, isConfigured() returns false and every
 * method returns a clean "not_connected" result — never an error page.
 *
 * Campaigns are ALWAYS created in PAUSED state (owner rule: nothing
 * launches without his approval).
 */
declare(strict_types=1);

final class MetaAdsClient
{
    private string $token;
    private string $adAccountId;
    private string $version;

    public function __construct()
    {
        $this->token       = (string)cfg('meta.access_token', '');
        $this->adAccountId = (string)cfg('meta.ad_account_id', '');
        $this->version     = (string)cfg('meta.api_version', 'v21.0');
    }

    public function isConfigured(): bool
    {
        return $this->token !== '' && $this->adAccountId !== '';
    }

    private function notConnected(): array
    {
        return ['ok' => false, 'connected' => false, 'error' => 'not_connected', 'data' => null];
    }

    /**
     * Account-level insights for a date range.
     * TODO (token phase): confirm fields against the live account and wire
     * the rows into daily_stats via cron/pull_stats.php.
     */
    public function getAccountInsights(string $since, string $until): array
    {
        if (!$this->isConfigured()) {
            return $this->notConnected();
        }
        $fields = 'campaign_id,campaign_name,impressions,clicks,spend,actions,cost_per_action_type';
        $url = sprintf(
            'https://graph.facebook.com/%s/act_%s/insights?fields=%s&level=campaign&time_range=%s&time_increment=1&limit=500&access_token=%s',
            $this->version,
            $this->adAccountId,
            urlencode($fields),
            urlencode(json_encode(['since' => $since, 'until' => $until])),
            urlencode($this->token)
        );
        return $this->request('GET', $url);
    }

    /**
     * Create a campaign in PAUSED state from a dashboard brief.
     * $brief: name, objective (default OUTCOME_SALES), daily_budget_minor
     * (in the account currency's smallest unit, e.g. halalas/cents).
     * TODO (token phase): ad set + ad creation (targeting per brief's
     * countries, creative from the library) and storing returned IDs.
     */
    public function createCampaignDisabled(array $brief): array
    {
        if (!$this->isConfigured()) {
            return $this->notConnected();
        }
        $payload = [
            'name'                 => $brief['name'],
            'objective'            => $brief['objective'] ?? 'OUTCOME_SALES',
            'status'               => 'PAUSED', // never ACTIVE at creation
            'special_ad_categories' => [],
        ];
        if (!empty($brief['daily_budget_minor'])) {
            $payload['daily_budget'] = (int)$brief['daily_budget_minor'];
            $payload['bid_strategy'] = 'LOWEST_COST_WITHOUT_CAP';
        }
        $url = sprintf(
            'https://graph.facebook.com/%s/act_%s/campaigns?access_token=%s',
            $this->version,
            $this->adAccountId,
            urlencode($this->token)
        );
        return $this->request('POST', $url, $payload);
    }

    private function request(string $method, string $url, ?array $payload = null): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CUSTOMREQUEST  => $method,
        ]);
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($payload));
        }
        $raw  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['ok' => false, 'connected' => true, 'error' => 'curl: ' . $err, 'data' => null];
        }
        $data = json_decode((string)$raw, true);
        return [
            'ok'        => $code >= 200 && $code < 300 && !isset($data['error']),
            'connected' => true,
            'error'     => $data['error']['message'] ?? ($code >= 300 ? 'HTTP ' . $code : null),
            'data'      => $data,
        ];
    }
}

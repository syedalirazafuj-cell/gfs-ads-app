<?php
/**
 * TikTok Marketing API v1.3 client.
 *
 * Token comes ONLY from the private config (private/config.php, outside the
 * web root). The TikTok token is long-term (non-expiring) once the owner
 * completes the one-time advertiser authorisation.
 *
 * Campaigns are ALWAYS created with operation_status = DISABLE (owner rule:
 * nothing launches without his approval). The full build creates, all
 * DISABLED: campaign → ad group → (video upload) → ad, and reports every
 * step in data.step_log. Steps whose prerequisites are missing (pixel ID,
 * identity, video) are SKIPPED and honestly logged — never faked.
 * Until the token exists, isConfigured() is false and nothing fires.
 *
 * Custom identity note (from the API plan): use the real @globalfreesouq
 * identity, ads-only display; customised identity is deprecated.
 */
declare(strict_types=1);

final class TikTokAdsClient
{
    /** Gulf country → TikTok location IDs (confirm via /tool/targeting/search/ at first live build). */
    private const LOCATION_IDS = [
        'SA' => 682, 'AE' => 784, 'OM' => 512,
        'QA' => 634, 'KW' => 414, 'BH' => 48,
    ];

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
     * Per-campaign daily stats for the last $days days, normalised to the
     * SAME row shape as MetaAdsClient::getCampaignInsights() so
     * cron/pull_stats.php can upsert both platforms identically into
     * campaign_daily_stats:
     * [campaign_id, campaign_name, status, date, spend, impressions,
     *  clicks, results, currency] — "results" is the report's conversion
     * metric. Campaign names + statuses are merged in from the campaign
     * list endpoint (best effort: when it yields nothing for a campaign,
     * the name falls back to the campaign ID and the status stays '').
     *
     * Returns [] when not configured or when the report fails — the
     * failure is written to the private PHP error log (see
     * src/bootstrap.php) and this method never throws.
     */
    public function getCampaignInsights(int $days = 30): array
    {
        if (!$this->isConfigured()) {
            return [];
        }
        $days  = max(1, min(92, $days));
        $end   = date('Y-m-d');
        $start = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));

        // Campaign names + statuses (best effort — the request() helper is
        // the same one every other call in this class uses).
        $nameById   = [];
        $statusById = [];
        for ($page = 1; $page <= 10; $page++) {
            $query = http_build_query([
                'advertiser_id' => $this->advertiserId,
                'page'          => $page,
                'page_size'     => 100,
            ]);
            $res = $this->request('GET', $this->base . '/campaign/get/?' . $query);
            if (!$res['ok'] || empty($res['data']['list']) || !is_array($res['data']['list'])) {
                break;
            }
            foreach ($res['data']['list'] as $c) {
                if (empty($c['campaign_id'])) {
                    continue;
                }
                $cid = (string)$c['campaign_id'];
                $nameById[$cid]   = (string)($c['campaign_name'] ?? '');
                $statusById[$cid] = (string)($c['operation_status'] ?? ($c['status'] ?? ''));
            }
            $total = (int)($res['data']['page_info']['total_number'] ?? 0);
            if ($page * 100 >= $total) {
                break;
            }
        }

        // Integrated report, campaign level, one row per campaign per day.
        $rows = [];
        for ($page = 1; $page <= 10; $page++) {
            $query = http_build_query([
                'advertiser_id' => $this->advertiserId,
                'report_type'   => 'BASIC',
                'data_level'    => 'AUCTION_CAMPAIGN',
                'dimensions'    => json_encode(['campaign_id', 'stat_time_day']),
                'metrics'       => json_encode(['spend', 'impressions', 'clicks', 'conversion']),
                'start_date'    => $start,
                'end_date'      => $end,
                'page'          => $page,
                'page_size'     => 100,
            ]);
            $res = $this->request('GET', $this->base . '/report/integrated/get/?' . $query);
            if (!$res['ok']) {
                error_log('TikTokAdsClient::getCampaignInsights failed: ' . (string)($res['error'] ?? 'unknown error'));
                return [];
            }
            $list = $res['data']['list'] ?? [];
            if (!is_array($list) || !$list) {
                break;
            }
            foreach ($list as $r) {
                $dims = (array)($r['dimensions'] ?? []);
                $mets = (array)($r['metrics'] ?? []);
                $cid  = (string)($dims['campaign_id'] ?? '');
                $date = substr((string)($dims['stat_time_day'] ?? ''), 0, 10);
                if ($cid === '' || $date === '') {
                    continue;
                }
                $rows[] = [
                    'campaign_id'   => $cid,
                    'campaign_name' => $nameById[$cid] ?? $cid,
                    'status'        => $statusById[$cid] ?? '',
                    'date'          => $date,
                    'spend'         => (float)($mets['spend'] ?? 0),
                    'impressions'   => (int)($mets['impressions'] ?? 0),
                    'clicks'        => (int)($mets['clicks'] ?? 0),
                    'results'       => (float)($mets['conversion'] ?? 0),
                    'currency'      => 'QAR', // this advertiser account bills in QAR
                ];
            }
            if (count($list) < 100) {
                break;
            }
        }
        return $rows;
    }

    /**
     * Fetch ONE campaign's current state from TikTok (the /campaign/get/
     * list filtered to this campaign). Used by the dashboard's Delete
     * Campaign page to apply the live-campaign safety rule against a
     * FRESH read rather than a stored value. Standard result shape; data
     * is the campaign object (campaign_name, operation_status,
     * secondary_status), or null when TikTok returns no row for the ID
     * (already deleted there).
     */
    public function fetchCampaign(string $campaignId): array
    {
        if (!$this->isConfigured()) {
            return $this->notConnected();
        }
        if ($campaignId === '') {
            return ['ok' => false, 'connected' => true, 'error' => 'empty campaign id', 'data' => null];
        }
        // TikTok payloads carry the campaign ID as a number (see the
        // create flow, which reuses the raw numeric ID the same way).
        $idForApi = ctype_digit($campaignId) ? (int)$campaignId : $campaignId;
        $query = http_build_query([
            'advertiser_id' => $this->advertiserId,
            'filtering'     => json_encode(['campaign_ids' => [$idForApi]]),
            'page'          => 1,
            'page_size'     => 10,
        ]);
        $res = $this->request('GET', $this->base . '/campaign/get/?' . $query);
        if (!$res['ok']) {
            return $res;
        }
        $list  = $res['data']['list'] ?? [];
        $found = (is_array($list) && isset($list[0]) && is_array($list[0])) ? $list[0] : null;
        return ['ok' => true, 'connected' => true, 'error' => null, 'data' => $found];
    }

    /**
     * Delete ONE campaign on TikTok (POST /campaign/delete/ — its ad
     * groups and ads go with it). Callers MUST check the campaign is not
     * ENABLE/live first (fetchCampaign) — the dashboard's Delete Campaign
     * page enforces that safety rule.
     */
    public function deleteCampaign(string $campaignId): array
    {
        if (!$this->isConfigured()) {
            return $this->notConnected();
        }
        if ($campaignId === '') {
            return ['ok' => false, 'connected' => true, 'error' => 'empty campaign id', 'data' => null];
        }
        $idForApi = ctype_digit($campaignId) ? (int)$campaignId : $campaignId;
        return $this->request('POST', $this->base . '/campaign/delete/', [
            'advertiser_id' => $this->advertiserId,
            'campaign_ids'  => [$idForApi],
        ]);
    }

    /**
     * FULL build from a dashboard brief — every object created DISABLED.
     *
     * $brief keys (see public/campaign_new.php):
     *   name, product, countries[] (SA/AE/OM/QA/KW/BH), landing_url,
     *   daily_budget (float, QAR), age_groups[] (AGE_18_24 … AGE_55_100),
     *   gender_api ('GENDER_UNLIMITED'|'GENDER_MALE'|'GENDER_FEMALE'),
     *   bid_type ('BID_TYPE_NO_BID' = Maximum results | 'BID_TYPE_CUSTOM'),
     *   bid_price (nullable float), start_time, end_time (nullable),
     *   ad_text (≤100 chars), cta ('SHOP_NOW'|'ORDER_NOW'),
     *   catalogue_ads (bool), creative_file (absolute path or null),
     *   creative_title.
     *
     * Returns the standard shape; data carries campaign_id, adgroup_id,
     * ad_id (when created) and step_log[]. ok=false only when the campaign
     * or the ad group itself failed; later steps are skipped + logged.
     */
    public function createCampaignDisabled(array $brief): array
    {
        if (!$this->isConfigured()) {
            return $this->notConnected();
        }
        $finish = static function (bool $ok, ?string $error, array $data, array $log): array {
            $data['step_log'] = $log;
            return ['ok' => $ok, 'connected' => true, 'error' => $error, 'data' => $data];
        };

        $log     = [];
        $product = (string)($brief['product'] ?? 'Campaign');
        $data    = ['campaign_id' => null, 'adgroup_id' => null, 'ad_id' => null, 'adgroups' => []];

        // ---- Creatives ---------------------------------------------------------
        // TikTok's structure in this dashboard: ONE ad group per video, one
        // ad in each. Older briefs (a single creative at the top level) are
        // normalised to a one-item list; an empty list still builds a single
        // ad group without an ad, exactly as the form's "choose later" did.
        $creatives = [];
        if (!empty($brief['creatives']) && is_array($brief['creatives'])) {
            foreach ($brief['creatives'] as $crDef) {
                if (is_array($crDef) && array_key_exists('file', $crDef)) $creatives[] = $crDef;
            }
        }
        if (!$creatives && !empty($brief['creative_file'])) {
            $creatives[] = [
                'file'  => (string)$brief['creative_file'],
                'title' => (string)($brief['creative_title'] ?? $product),
            ];
        }

        // ---- Campaign (DISABLED) ---------------------------------------------
        $payload = [
            'advertiser_id'    => $this->advertiserId,
            'campaign_name'    => $brief['name'],
            'objective_type'   => $brief['objective_type'] ?? 'WEB_CONVERSIONS',
            'budget_mode'      => $brief['budget_mode'] ?? 'BUDGET_MODE_DAY',
            'budget'           => isset($brief['daily_budget']) ? (float)$brief['daily_budget'] : null,
            'operation_status' => 'DISABLE', // never ENABLE at creation
        ];
        $res = $this->request('POST', $this->base . '/campaign/create/', $payload);
        if (!$res['ok'] || !isset($res['data']['campaign_id'])) {
            $err = $res['error'] ?? 'unknown error';
            $log[] = 'Campaign creation failed: ' . $err;
            return $finish(false, 'Campaign creation failed: ' . $err, $data, $log);
        }
        $campaignIdRaw = $res['data']['campaign_id']; // numeric ID, reused raw in payloads
        $data['campaign_id'] = (string)$campaignIdRaw;
        $data['id'] = (string)$campaignIdRaw; // back-compat with the phase-1 form code
        $log[] = 'Campaign created DISABLED: ' . $data['campaign_id'] . ' (WEB_CONVERSIONS).';

        // A website-conversions ad group needs the pixel. Without it the
        // build stops here — honestly logged, campaign stays DISABLED.
        $pixelId = (string)cfg('tiktok.pixel_id', '');
        if ($pixelId === '') {
            $log[] = 'Ad groups skipped: tiktok.pixel_id is not set in the private config yet. Campaign exists DISABLED — set the "GFS" pixel ID and rebuild to add the ad groups and ads.';
            return $finish(true, null, $data, $log);
        }
        $identityId = (string)cfg('tiktok.identity_id', '');
        if ($identityId === '') {
            $log[] = 'Ads will be skipped: tiktok.identity_id is not set in the private config yet (the @globalfreesouq identity). Ad groups are still created DISABLED.';
        }
        if (!empty($brief['catalogue_ads'])) {
            $log[] = 'Catalogue ads were switched ON in the form, but no TikTok catalogue is configured for the dashboard yet — built as plain website ads without catalogue fields.';
        }

        // ---- Ad group template (shared settings; one instance per video) ----
        $locationIds = [];
        foreach ((array)($brief['countries'] ?? []) as $cc) {
            if (isset(self::LOCATION_IDS[$cc])) {
                $locationIds[] = self::LOCATION_IDS[$cc];
            }
        }
        $ageGroups = array_values((array)($brief['age_groups'] ?? []));
        if (!$ageGroups) {
            $ageGroups = ['AGE_18_24', 'AGE_25_34', 'AGE_35_44', 'AGE_45_54', 'AGE_55_100'];
        }
        $adgroupBase = [
            'advertiser_id'       => $this->advertiserId,
            'campaign_id'         => $campaignIdRaw,
            'placement_type'      => 'PLACEMENT_TYPE_NORMAL',
            'placements'          => ['PLACEMENT_TIKTOK'],
            'search_result_enabled' => true, // TikTok placement + search results (the owner's normal setup)
            'location_ids'        => $locationIds,
            'age_groups'          => $ageGroups,
            'gender'              => (string)($brief['gender_api'] ?? 'GENDER_UNLIMITED'),
            'optimization_goal'   => 'CONVERT',
            'optimization_event'  => 'PURCHASE',
            'pixel_id'            => $pixelId,
            'budget_mode'         => 'BUDGET_MODE_DAY',
            'budget'              => isset($brief['daily_budget']) ? (float)$brief['daily_budget'] : null,
            'bid_type'            => (string)($brief['bid_type'] ?? 'BID_TYPE_NO_BID'),
            'operation_status'    => 'DISABLE', // never ENABLE at creation
        ];
        if (($brief['bid_type'] ?? '') === 'BID_TYPE_CUSTOM' && !empty($brief['bid_price'])) {
            $adgroupBase['bid_price'] = (float)$brief['bid_price'];
        }
        if (!empty($brief['start_time']) && !empty($brief['end_time'])) {
            $adgroupBase['schedule_type']      = 'SCHEDULE_START_END';
            $adgroupBase['schedule_start_time'] = (string)$brief['start_time'];
            $adgroupBase['schedule_end_time']   = (string)$brief['end_time'];
        } else {
            $adgroupBase['schedule_type'] = 'SCHEDULE_FROM_NOW';
            if (!empty($brief['start_time'])) {
                $adgroupBase['schedule_start_time'] = (string)$brief['start_time'];
            }
        }
        // Catalogue OFF (the owner's standing default): no catalogue /
        // product-set fields are set — plain website conversions only.

        // One pass per creative; with no creative chosen, a single pass with
        // no video still creates the lone ad group (the "choose later" case).
        $passes = $creatives ?: [null];
        $totalPasses = count($passes);
        $groupsMade = 0;
        foreach ($passes as $passIdx => $crDef) {
            $groupNo = $passIdx + 1;
            $adgroup = $adgroupBase;
            $adgroup['adgroup_name'] = $product . ' — Gulf — Sales' . ($totalPasses > 1 ? ' ' . $groupNo : '');
            $res = $this->request('POST', $this->base . '/adgroup/create/', $adgroup);
            if (!$res['ok'] || !isset($res['data']['adgroup_id'])) {
                $err = $res['error'] ?? 'unknown error';
                $log[] = 'Ad group ' . $groupNo . ' creation failed: ' . $err . ' — continuing with the remaining ad groups.';
                continue;
            }
            $adgroupIdRaw = $res['data']['adgroup_id'];
            $groupsMade++;
            if ($data['adgroup_id'] === null) $data['adgroup_id'] = (string)$adgroupIdRaw;
            $groupRecord = ['adgroup_id' => (string)$adgroupIdRaw, 'ad_id' => null, 'library_creative_id' => null];
            $log[] = 'Ad group ' . $groupNo . ' created DISABLED: ' . (string)$adgroupIdRaw
                . ' (GFS pixel + Purchase; locations ' . implode(', ', $locationIds) . '; TikTok + search placements).';

            if ($crDef === null) {
                $log[] = 'Ad group ' . $groupNo . ': no video chosen — it exists DISABLED without an ad; add its ad in TikTok Ads Manager or rebuild with a video picked.';
                $data['adgroups'][] = $groupRecord;
                continue;
            }
            $groupRecord['library_creative_id'] = isset($crDef['library_id']) ? (int)$crDef['library_id'] : null;
            $creativeTitle = (string)($crDef['title'] ?? $product);
            $creativeFile  = (string)$crDef['file'];
            if (!is_file($creativeFile)) {
                $log[] = 'Ad group ' . $groupNo . ': creative file was not found on the server (' . $creativeTitle . ') — its ad was skipped.';
                $data['adgroups'][] = $groupRecord;
                continue;
            }
            $videoId = $this->uploadVideo($creativeFile, $log);
            if ($videoId === null) {
                $log[] = 'Ad group ' . $groupNo . ': ad skipped for "' . $creativeTitle . '" (the video upload failed).';
                $data['adgroups'][] = $groupRecord;
                continue;
            }
            if ($identityId === '') {
                $log[] = 'Ad group ' . $groupNo . ': ad skipped for "' . $creativeTitle . '" (tiktok.identity_id is not set — see above).';
                $data['adgroups'][] = $groupRecord;
                continue;
            }
            $adPayload = [
                'advertiser_id' => $this->advertiserId,
                'adgroup_id'    => $adgroupIdRaw,
                'creatives'     => [[
                    'ad_name'          => $product . ' — Ad ' . $groupNo,
                    'identity_type'    => 'CUSTOMIZED_USER',
                    'identity_id'      => $identityId,
                    'ad_format'        => 'SINGLE_VIDEO',
                    'video_id'         => $videoId,
                    'ad_text'          => (string)($brief['ad_text'] ?? ''),
                    'call_to_action'   => (string)($brief['cta'] ?? 'SHOP_NOW'),
                    'landing_page_url' => (string)($brief['landing_url'] ?? ''),
                    'operation_status' => 'DISABLE', // never ENABLE at creation
                ]],
            ];
            $res = $this->request('POST', $this->base . '/ad/create/', $adPayload);
            $adId = null;
            if ($res['ok']) {
                if (!empty($res['data']['ad_ids'][0])) {
                    $adId = (string)$res['data']['ad_ids'][0];
                } elseif (!empty($res['data'][0]['ad_id'])) {
                    $adId = (string)$res['data'][0]['ad_id'];
                }
            }
            if ($adId === null) {
                $log[] = 'Ad group ' . $groupNo . ': ad creation failed for "' . $creativeTitle . '": ' . ($res['error'] ?? 'unknown error');
                $data['adgroups'][] = $groupRecord;
                continue;
            }
            if ($data['ad_id'] === null) $data['ad_id'] = $adId;
            $groupRecord['ad_id'] = $adId;
            $log[] = 'Ad group ' . $groupNo . ': ad created DISABLED: ' . $adId . ' ("' . $creativeTitle . '", @globalfreesouq identity, ads only).';
            $data['adgroups'][] = $groupRecord;
        }

        if ($groupsMade === 0) {
            return $finish(false, 'Every ad group creation failed — the DISABLED campaign ' . $data['campaign_id'] . ' exists without ad groups.', $data, $log);
        }
        $log[] = 'Build complete: 1 campaign, ' . $groupsMade . ' ad group(s), one ad per chosen video. Nothing is live — launch only after the owner approves it in TikTok Ads Manager.';
        return $finish(true, null, $data, $log);
    }

    /**
     * Upload a local video file to the advertiser (UPLOAD_BY_FILE).
     * Returns the TikTok video_id, or null on failure. Appends to $log.
     */
    private function uploadVideo(string $path, array &$log): ?string
    {
        $mime = mime_content_type($path) ?: 'video/mp4';
        $res = $this->requestMultipart($this->base . '/file/video/ad/upload/', [
            'advertiser_id' => $this->advertiserId,
            'upload_type'   => 'UPLOAD_BY_FILE',
            'video_file'    => new CURLFile($path, $mime, basename($path)),
        ]);
        if ($res['ok'] && !empty($res['data'][0]['video_id'])) {
            $log[] = 'Video uploaded to TikTok: ' . (string)$res['data'][0]['video_id'] . '.';
            return (string)$res['data'][0]['video_id'];
        }
        $log[] = 'Video upload failed: ' . ($res['error'] ?? 'unknown error');
        return null;
    }

    /** Multipart POST (file uploads), Access-Token header. Same result shape as request(). */
    private function requestMultipart(string $url, array $fields): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 600, // library videos can be large
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $fields, // array incl. CURLFile => multipart/form-data
            CURLOPT_HTTPHEADER     => ['Access-Token: ' . $this->token],
        ]);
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

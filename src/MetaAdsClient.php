<?php
/**
 * Meta Marketing API client (Facebook / Instagram ads).
 *
 * Token comes ONLY from the private config (private/config.php, outside the
 * web root). Until the token phase, isConfigured() returns false and every
 * method returns a clean "not_connected" result — never an error page.
 *
 * Campaigns are ALWAYS created in PAUSED state (owner rule: nothing
 * launches without his approval). The full build creates, all PAUSED:
 * campaign → ad set → (video upload) → creative → ad, and reports every
 * step in data.step_log. Steps whose prerequisites are missing (no Page,
 * no video) are SKIPPED and honestly logged — never faked, never thrown.
 *
 * Owner defaults baked into the build:
 *  - Objective OUTCOME_SALES, conversion = GFS pixel + Purchase event.
 *  - Budget on the AD SET unless the brief says budget_level = "campaign"
 *    (Advantage campaign budget ticked in the form).
 *  - Catalogue ads OFF: no catalogue / product-set fields are ever set
 *    unless a catalogue is one day configured (see step log note).
 */
declare(strict_types=1);

final class MetaAdsClient
{
    /** The store's Meta pixel ("GFS") — fixed for every dashboard campaign. */
    private const PIXEL_ID = '1833176984553381';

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

    /** Graph API URL for a path on this API version, token attached. */
    private function url(string $path): string
    {
        return sprintf(
            'https://graph.facebook.com/%s%s?access_token=%s',
            $this->version,
            $path,
            urlencode($this->token)
        );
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
     * Per-campaign daily insights for the last $days days, normalised to
     * the rows cron/pull_stats.php upserts into campaign_daily_stats:
     * [campaign_id, campaign_name, status, date, spend, impressions,
     *  clicks, results, currency].
     *
     * "Results" = purchases: the actions entry with action_type
     * 'offsite_conversion.fb_pixel_purchase', falling back to 'purchase'
     * when the pixel entry is absent. Statuses come from the campaigns
     * edge (effective_status) and are merged in by campaign_id.
     *
     * Returns [] when not configured or when the API fails — the failure
     * is written to the private PHP error log (see src/bootstrap.php) and
     * this method never throws, so the cron can always carry on.
     */
    public function getCampaignInsights(int $days = 30): array
    {
        if (!$this->isConfigured()) {
            return [];
        }
        $days  = max(1, min(92, $days));
        $until = date('Y-m-d');
        $since = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));

        // Campaign names + statuses, merged into the insight rows below.
        $statusById = [];
        $nameById   = [];
        $res = $this->request('GET', $this->url('/act_' . $this->adAccountId . '/campaigns') . '&fields=id,name,effective_status&limit=200');
        if ($res['ok'] && !empty($res['data']['data']) && is_array($res['data']['data'])) {
            foreach ($res['data']['data'] as $c) {
                if (empty($c['id'])) {
                    continue;
                }
                $statusById[(string)$c['id']] = (string)($c['effective_status'] ?? '');
                $nameById[(string)$c['id']]   = (string)($c['name'] ?? '');
            }
        }

        $fields = 'campaign_id,campaign_name,spend,impressions,clicks,actions,date_start';
        $url = sprintf(
            'https://graph.facebook.com/%s/act_%s/insights?fields=%s&level=campaign&time_range=%s&time_increment=1&limit=500&access_token=%s',
            $this->version,
            $this->adAccountId,
            urlencode($fields),
            urlencode(json_encode(['since' => $since, 'until' => $until])),
            urlencode($this->token)
        );

        $rows = [];
        $page = 0;
        while ($url !== null && $page < 5) {
            $page++;
            $res = $this->request('GET', $url);
            if (!$res['ok']) {
                error_log('MetaAdsClient::getCampaignInsights failed: ' . (string)($res['error'] ?? 'unknown error'));
                return [];
            }
            foreach (($res['data']['data'] ?? []) as $r) {
                $cid  = (string)($r['campaign_id'] ?? '');
                $date = (string)($r['date_start'] ?? '');
                if ($cid === '' || $date === '') {
                    continue;
                }
                $pixelResults = null;
                $genericResults = null;
                foreach ((array)($r['actions'] ?? []) as $a) {
                    if (($a['action_type'] ?? '') === 'offsite_conversion.fb_pixel_purchase') {
                        $pixelResults = (float)($a['value'] ?? 0);
                    } elseif (($a['action_type'] ?? '') === 'purchase') {
                        $genericResults = (float)($a['value'] ?? 0);
                    }
                }
                $name = (string)($r['campaign_name'] ?? '');
                if ($name === '') {
                    $name = $nameById[$cid] ?? '';
                }
                $rows[] = [
                    'campaign_id'   => $cid,
                    'campaign_name' => $name,
                    'status'        => $statusById[$cid] ?? '',
                    'date'          => $date,
                    'spend'         => (float)($r['spend'] ?? 0),
                    'impressions'   => (int)($r['impressions'] ?? 0),
                    'clicks'        => (int)($r['clicks'] ?? 0),
                    'results'       => $pixelResults ?? $genericResults ?? 0.0,
                    'currency'      => 'SAR', // this ad account bills in SAR
                ];
            }
            $url = $res['data']['paging']['next'] ?? null;
        }
        return $rows;
    }

    /**
     * Fetch ONE campaign's current state from Meta (id, name, configured
     * status + effective_status). Used by the dashboard's Delete Campaign
     * page to apply the live-campaign safety rule against a FRESH read
     * rather than a stored value. Standard result shape; data is the raw
     * campaign object on success, null when not configured.
     */
    public function fetchCampaign(string $campaignId): array
    {
        if (!$this->isConfigured()) {
            return $this->notConnected();
        }
        if ($campaignId === '') {
            return ['ok' => false, 'connected' => true, 'error' => 'empty campaign id', 'data' => null];
        }
        return $this->request('GET', $this->url('/' . $campaignId) . '&fields=id,name,status,effective_status');
    }

    /**
     * Delete ONE campaign on Meta (DELETE /{campaign_id} — the campaign's
     * ad sets and ads go with it). Meta answers {"success": true}.
     * Callers MUST check the campaign is not ACTIVE first (fetchCampaign)
     * — the dashboard's Delete Campaign page enforces that safety rule.
     */
    public function deleteCampaign(string $campaignId): array
    {
        if (!$this->isConfigured()) {
            return $this->notConnected();
        }
        if ($campaignId === '') {
            return ['ok' => false, 'connected' => true, 'error' => 'empty campaign id', 'data' => null];
        }
        return $this->request('DELETE', $this->url('/' . $campaignId));
    }

    /**
     * FULL build from a dashboard brief — every object created PAUSED.
     *
     * $brief keys (see public/campaign_new.php):
     *   name, product, countries[], landing_url,
     *   daily_budget_minor (int, account-currency minor units),
     *   budget_level ('adset' default | 'campaign'),
     *   bid_strategy, cost_goal_minor (nullable),
     *   age_min, age_max, gender ('all'|'male'|'female'),
     *   advantage_placements (bool), placements {facebook, instagram},
     *   catalogue_ads (bool), ad_texts[], headlines[], description, cta,
     *   start_time, end_time ('Y-m-d H:i:s' or null), interests[] (names),
     *   creative_file (absolute path or null), creative_title.
     *
     * Returns the standard shape; data carries campaign_id, adset_id,
     * ad_id (when created), creative_id (when created) and step_log[].
     * ok=false only when the campaign or the ad set itself failed;
     * creative/ad problems are reported in step_log with ok=true, because
     * the PAUSED campaign + ad set do exist and are safe.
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
        $acct    = 'act_' . $this->adAccountId;
        $data    = ['campaign_id' => null, 'adset_id' => null, 'creative_id' => null, 'ad_id' => null, 'adsets' => []];

        $budgetAtCampaign = (($brief['budget_level'] ?? 'adset') === 'campaign');
        $bidStrategy      = (string)($brief['bid_strategy'] ?? 'LOWEST_COST_WITHOUT_CAP');
        if ($budgetAtCampaign && $bidStrategy === 'LOWEST_COST_WITH_COST_CAP') {
            // A cost-per-result goal only exists with an ad-set budget.
            $bidStrategy = 'LOWEST_COST_WITHOUT_CAP';
            $log[] = 'Bid strategy note: a cost-per-result goal needs the budget on the ad set, so with Advantage campaign budget ON the campaign uses Lowest cost (no cap).';
        }

        // ---- Ad set definitions ----------------------------------------------
        // The brief carries one or more ad sets, each with its own budget,
        // age range, gender and library creatives. Older briefs (a single
        // creative at the top level) are normalised to one ad set.
        $adSets = [];
        if (!empty($brief['ad_sets']) && is_array($brief['ad_sets'])) {
            foreach ($brief['ad_sets'] as $setDef) {
                if (is_array($setDef)) $adSets[] = $setDef;
            }
        }
        if (!$adSets) {
            $legacyCreatives = [];
            if (!empty($brief['creative_file'])) {
                $legacyCreatives[] = [
                    'file'  => (string)$brief['creative_file'],
                    'title' => (string)($brief['creative_title'] ?? $product),
                ];
            }
            $adSets[] = [
                'daily_budget_minor' => (int)($brief['daily_budget_minor'] ?? 0),
                'age_min' => (int)($brief['age_min'] ?? 18),
                'age_max' => (int)($brief['age_max'] ?? 65),
                'gender'  => (string)($brief['gender'] ?? 'all'),
                'creatives' => $legacyCreatives,
            ];
        }

        // ---- a. Campaign (PAUSED, no budget unless Advantage campaign budget)
        $campaignPayload = [
            'name'                  => (string)($brief['name'] ?? $product),
            'objective'             => 'OUTCOME_SALES',
            'status'                => 'PAUSED', // never ACTIVE at creation
            'special_ad_categories' => '[]',
        ];
        if ($budgetAtCampaign) {
            // Lifetime (campaign) budget: total for the whole run; Meta
            // requires an end_time on the ad set (set below from brief).
            if (($brief['budget_type'] ?? 'daily') === 'lifetime') {
                $campaignPayload['lifetime_budget'] = (int)($brief['daily_budget_minor'] ?? 0);
                $log[] = 'Budget: LIFETIME campaign budget (total, not daily).';
            } else {
                $campaignPayload['daily_budget'] = (int)($brief['daily_budget_minor'] ?? 0);
            }
            $campaignPayload['bid_strategy'] = $bidStrategy;
        }
        $res = $this->request('POST', $this->url('/' . $acct . '/campaigns'), $campaignPayload);
        if (!$res['ok'] || empty($res['data']['id'])) {
            $err = $res['error'] ?? 'unknown error';
            $log[] = 'Campaign creation failed: ' . $err;
            return $finish(false, 'Campaign creation failed: ' . $err, $data, $log);
        }
        $campaignId = (string)$res['data']['id'];
        $data['campaign_id'] = $campaignId;
        $data['id'] = $campaignId; // back-compat with the phase-1 form code
        $log[] = 'Campaign created PAUSED: ' . $campaignId . ' (OUTCOME_SALES).';

        // ---- Shared targeting pieces (countries, placements, interests) -----
        $countries = array_values((array)($brief['countries'] ?? []));
        $targetingBase = ['geo_locations' => ['countries' => $countries]];
        if (!empty($brief['advantage_placements'])) {
            $targetingBase['targeting_automation'] = ['advantage_audience' => 1];
            $log[] = 'Placements: Advantage+ placements (targeting automation on).';
        } else {
            $platforms = [];
            if (!empty($brief['placements']['facebook']))  $platforms[] = 'facebook';
            if (!empty($brief['placements']['instagram'])) $platforms[] = 'instagram';
            if (!$platforms) {
                $platforms = ['facebook', 'instagram'];
                $log[] = 'Placements: none were ticked, so Facebook + Instagram were used.';
            } else {
                $log[] = 'Placements: ' . implode(' + ', $platforms) . ' (manual).';
            }
            $targetingBase['publisher_platforms'] = $platforms;
        }
        // Detailed targeting: resolve interest names to IDs when possible.
        // Unresolved names never fail the build — they are only logged (the
        // raw text stays in the dashboard row's settings JSON).
        $interestNames = array_values(array_filter(array_map('strval', (array)($brief['interests'] ?? []))));
        if ($interestNames) {
            $resolved = [];
            $unresolved = [];
            foreach ($interestNames as $iname) {
                $iid = $this->findInterestId($iname);
                if ($iid !== null) {
                    $resolved[] = ['id' => $iid, 'name' => $iname];
                } else {
                    $unresolved[] = $iname;
                }
            }
            if ($resolved) {
                $targetingBase['flexible_spec'] = [['interests' => $resolved]];
                $log[] = 'Detailed targeting: ' . count($resolved) . ' interest(s) resolved to IDs and applied.';
            }
            if ($unresolved) {
                $log[] = 'Detailed targeting: could not resolve interest name(s): ' . implode(', ', $unresolved) . ' — kept as text in the dashboard settings only.';
            }
        }

        // ---- Facebook Page (resolved once for every creative) ---------------
        $pageId = (string)cfg('meta.page_id', '');
        if ($pageId === '') {
            $pageId = $this->discoverPageId($log);
        } else {
            $log[] = 'Facebook Page: using meta.page_id from the private config (' . $pageId . ').';
        }
        if ($pageId === '') {
            $log[] = 'No Facebook Page available (meta.page_id is empty and the ad account returned no promotable Page) — ad sets will be created PAUSED, but creatives and ads are skipped. Add the ads in Ads Manager, or set meta.page_id in the private config.';
        }

        $texts     = array_values(array_filter(array_map('strval', (array)($brief['ad_texts'] ?? []))));
        $headlines = array_values(array_filter(array_map('strval', (array)($brief['headlines'] ?? []))));
        if (count($texts) > 1 || count($headlines) > 1) {
            $log[] = 'The API ads use primary text 1' . ($headlines ? ' and headline 1' : '') . '; the other text options are saved in the dashboard record.';
        }
        $ctaType = (string)($brief['cta'] ?? 'SHOP_NOW');
        if ($ctaType === 'WHATSAPP_MESSAGE') {
            $log[] = 'WhatsApp CTA currently points at the landing page link — set the store WhatsApp destination on the ads before launching.';
        }
        $igActor = (string)cfg('meta.instagram_actor_id', '');
        if ($igActor !== '') {
            $log[] = 'Instagram identity included on the creatives (meta.instagram_actor_id is set) — the ads can run as @globalfreesouq on Instagram placements.';
        } else {
            $log[] = 'Instagram actor not set — the ads run with the Facebook Page identity only. To run as @globalfreesouq: assign the Instagram account to the system user in Business Settings and set meta.instagram_actor_id in the private config.';
        }
        if (!empty($brief['catalogue_ads'])) {
            $log[] = 'Catalogue ads were switched ON in the form, but no product catalogue is configured for the dashboard yet — built as a plain website campaign without any catalogue fields.';
        }

        // ---- b–d. Per ad set: ad set (PAUSED) → its creatives → its ads -----
        $videoCache = []; // local file path => Meta video_id (upload once per file)
        $adCounter = 0;
        $adSetsMade = 0;
        $totalSets = count($adSets);
        foreach ($adSets as $setIdx => $setDef) {
            $setNo = $setIdx + 1;
            $ageMin = max(13, min(65, (int)($setDef['age_min'] ?? 18)));
            $ageMax = max($ageMin, min(65, (int)($setDef['age_max'] ?? 65)));
            $targeting = $targetingBase;
            $targeting['age_min'] = $ageMin;
            $targeting['age_max'] = $ageMax; // 65 is Meta's "65+" bucket
            $gender = (string)($setDef['gender'] ?? 'all');
            if ($gender === 'male') {
                $targeting['genders'] = [1];
            } elseif ($gender === 'female') {
                $targeting['genders'] = [2];
            }

            $adsetPayload = [
                'name'              => $product . ' — Gulf — Sales' . ($totalSets > 1 ? ' ' . $setNo : ''),
                'campaign_id'       => $campaignId,
                'status'            => 'PAUSED', // never ACTIVE at creation
                'billing_event'     => 'IMPRESSIONS',
                'optimization_goal' => 'OFFSITE_CONVERSIONS',
                'promoted_object'   => json_encode([
                    'pixel_id'          => self::PIXEL_ID,
                    'custom_event_type' => 'PURCHASE',
                ]),
                'targeting'         => json_encode($targeting),
            ];
            if (!$budgetAtCampaign) {
                $adsetPayload['daily_budget'] = (int)($setDef['daily_budget_minor'] ?? 0);
                $adsetPayload['bid_strategy'] = $bidStrategy;
                if ($bidStrategy === 'LOWEST_COST_WITH_COST_CAP' && !empty($brief['cost_goal_minor'])) {
                    $adsetPayload['bid_amount'] = (int)$brief['cost_goal_minor'];
                }
            }
            if (!empty($brief['start_time'])) {
                $adsetPayload['start_time'] = date('c', strtotime((string)$brief['start_time']));
            }
            if (!empty($brief['end_time'])) {
                $adsetPayload['end_time'] = date('c', strtotime((string)$brief['end_time']));
            }
            // Catalogue OFF (the owner's standing default): nothing catalogue-
            // related is set anywhere — this stays a plain website conversion
            // ad set (pixel promoted_object only, no product set / catalogue).
            $res = $this->request('POST', $this->url('/' . $acct . '/adsets'), $adsetPayload);
            if (!$res['ok'] || empty($res['data']['id'])) {
                $err = $res['error'] ?? 'unknown error';
                $log[] = 'Ad set ' . $setNo . ' creation failed: ' . $err . ' — continuing with the remaining ad sets.';
                continue;
            }
            $adsetId = (string)$res['data']['id'];
            $adSetsMade++;
            if ($data['adset_id'] === null) $data['adset_id'] = $adsetId;
            $setRecord = ['adset_id' => $adsetId, 'ads' => []];
            $log[] = 'Ad set ' . $setNo . ' created PAUSED: ' . $adsetId
                . ' (budget at ' . ($budgetAtCampaign ? 'campaign' : 'ad set') . ' level; GFS pixel + Purchase; '
                . implode(', ', $countries) . '; ages ' . $ageMin . '–' . $ageMax . ').';

            $setCreatives = [];
            foreach ((array)($setDef['creatives'] ?? []) as $crDef) {
                if (is_array($crDef) && array_key_exists('file', $crDef)) $setCreatives[] = $crDef;
            }
            if ($pageId === '') {
                $log[] = 'Ad set ' . $setNo . ': creatives and ads skipped (no Facebook Page — see above).';
            } elseif (!$setCreatives) {
                $log[] = 'Ad set ' . $setNo . ': no video chosen — the ad set exists PAUSED without ads; add its ads in Ads Manager or rebuild with videos picked.';
            }
            foreach ($setCreatives as $crDef) {
                $creativeFile  = (string)$crDef['file'];
                $creativeTitle = (string)($crDef['title'] ?? $product);
                if (!is_file($creativeFile)) {
                    $log[] = 'Ad set ' . $setNo . ': creative file was not found on the server (' . $creativeTitle . ') — that ad was skipped.';
                    continue;
                }
                if (!array_key_exists($creativeFile, $videoCache)) {
                    $videoCache[$creativeFile] = $this->uploadVideo($creativeFile, $creativeTitle, $log);
                }
                $videoId = $videoCache[$creativeFile];
                if ($videoId === null) {
                    $log[] = 'Ad set ' . $setNo . ': ad skipped for "' . $creativeTitle . '" (the video upload failed).';
                    continue;
                }
                $adCounter++;
                $videoData = ['video_id' => $videoId];
                // Meta requires a thumbnail (image_url) on video creatives.
                for ($try = 0; $try < 6; $try++) {
                    $pic = $this->request('GET', $this->url('/' . $videoId) . '&fields=picture');
                    if ($pic['ok'] && !empty($pic['data']['picture'])) {
                        $videoData['image_url'] = (string)$pic['data']['picture'];
                        break;
                    }
                    sleep(5);
                }
                if ($texts)     $videoData['message'] = $texts[0];
                if ($headlines) $videoData['title'] = $headlines[0];
                if (!empty($brief['description'])) {
                    $videoData['link_description'] = (string)$brief['description'];
                }
                $videoData['call_to_action'] = [
                    'type'  => $ctaType,
                    'value' => ['link' => (string)($brief['landing_url'] ?? '')],
                ];
                $spec = ['page_id' => $pageId, 'video_data' => $videoData];
                if ($igActor !== '') {
                    $spec['instagram_actor_id'] = $igActor;
                }
                $res = $this->request('POST', $this->url('/' . $acct . '/adcreatives'), [
                    'name'              => $product . ' — Creative ' . $adCounter,
                    'object_story_spec' => json_encode($spec),
                ]);
                if (!$res['ok'] || empty($res['data']['id'])) {
                    $log[] = 'Ad set ' . $setNo . ': creative creation failed for "' . $creativeTitle . '": ' . ($res['error'] ?? 'unknown error');
                    continue;
                }
                $creativeId = (string)$res['data']['id'];
                if ($data['creative_id'] === null) $data['creative_id'] = $creativeId;
                $log[] = 'Ad set ' . $setNo . ': creative created: ' . $creativeId . ' ("' . $creativeTitle . '").';

                $res = $this->request('POST', $this->url('/' . $acct . '/ads'), [
                    'name'     => $product . ' — Ad ' . $adCounter,
                    'adset_id' => $adsetId,
                    'creative' => json_encode(['creative_id' => $creativeId]),
                    'status'   => 'PAUSED', // never ACTIVE at creation
                ]);
                if (!$res['ok'] || empty($res['data']['id'])) {
                    $log[] = 'Ad set ' . $setNo . ': ad creation failed for "' . $creativeTitle . '": ' . ($res['error'] ?? 'unknown error');
                    continue;
                }
                $adId = (string)$res['data']['id'];
                if ($data['ad_id'] === null) $data['ad_id'] = $adId;
                $setRecord['ads'][] = [
                    'ad_id' => $adId,
                    'creative_id' => $creativeId,
                    'library_creative_id' => isset($crDef['library_id']) ? (int)$crDef['library_id'] : null,
                ];
                $log[] = 'Ad set ' . $setNo . ': ad created PAUSED: ' . $adId . ' ("' . $creativeTitle . '").';
            }
            $data['adsets'][] = $setRecord;
        }

        if ($adSetsMade === 0) {
            return $finish(false, 'Every ad set creation failed — the PAUSED campaign ' . $campaignId . ' exists without ad sets.', $data, $log);
        }
        $log[] = 'Build complete: 1 campaign, ' . $adSetsMade . ' ad set(s), ' . $adCounter . ' creative(s) attempted. Nothing is live — launch only after the owner approves it in Ads Manager.';
        return $finish(true, null, $data, $log);
    }

    /**
     * First promotable Page on the ad account, when meta.page_id is not
     * configured. Returns '' when none is available. Appends to $log.
     */
    private function discoverPageId(array &$log): string
    {
        $res = $this->request('GET', $this->url('/act_' . $this->adAccountId . '/promote_pages') . '&fields=id,name');
        if ($res['ok'] && !empty($res['data']['data'][0]['id'])) {
            $page = $res['data']['data'][0];
            $log[] = 'Facebook Page auto-discovered: ' . (string)($page['name'] ?? '') . ' (' . (string)$page['id'] . '). Set meta.page_id in the private config to pin a specific Page.';
            return (string)$page['id'];
        }
        return '';
    }

    /** Resolve one interest name to a Meta interest ID (null when unknown). */
    private function findInterestId(string $name): ?string
    {
        $url = sprintf(
            'https://graph.facebook.com/%s/search?type=adinterest&q=%s&limit=5&access_token=%s',
            $this->version,
            urlencode($name),
            urlencode($this->token)
        );
        $res = $this->request('GET', $url);
        if ($res['ok'] && !empty($res['data']['data'][0]['id'])) {
            return (string)$res['data']['data'][0]['id'];
        }
        return null;
    }

    /**
     * Upload a local video file to the ad account (multipart "source").
     * Returns the Meta video ID, or null on failure. Appends to $log.
     */
    private function uploadVideo(string $path, string $title, array &$log): ?string
    {
        $mime = mime_content_type($path) ?: 'video/mp4';
        $res = $this->requestMultipart($this->url('/act_' . $this->adAccountId . '/advideos'), [
            'source' => new CURLFile($path, $mime, basename($path)),
            'title'  => $title,
        ]);
        if ($res['ok'] && !empty($res['data']['id'])) {
            $log[] = 'Video uploaded to Meta: ' . (string)$res['data']['id'] . ' (Meta may still be processing it — the ad stays PAUSED meanwhile).';
            return (string)$res['data']['id'];
        }
        $log[] = 'Video upload failed: ' . ($res['error'] ?? 'unknown error');
        return null;
    }

    /** Multipart POST (file uploads). Same result shape as request(). */
    private function requestMultipart(string $url, array $fields): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 600, // library videos can be large
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $fields, // array incl. CURLFile => multipart/form-data
        ]);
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
            'error'     => isset($data['error']) ? trim(($data['error']['message'] ?? 'error') . ' [' . ($data['error']['code'] ?? '') . '/' . ($data['error']['error_subcode'] ?? '') . '] ' . ($data['error']['error_user_msg'] ?? '')) : ($code >= 300 ? 'HTTP ' . $code : null),
            'data'      => $data,
        ];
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
            'error'     => isset($data['error']) ? trim(($data['error']['message'] ?? 'error') . ' [' . ($data['error']['code'] ?? '') . '/' . ($data['error']['error_subcode'] ?? '') . '] ' . ($data['error']['error_user_msg'] ?? '')) : ($code >= 300 ? 'HTTP ' . $code : null),
            'data'      => $data,
        ];
    }
}

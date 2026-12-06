<?php
/**
 * Global Free Souq — Unified Ads Dashboard (Meta + TikTok)
 * PRIVATE CONFIG — TEMPLATE
 *
 * Copy this file to "config.php" IN THE SAME private/ FOLDER and fill in
 * the real values on the server only. The private/ folder must live OUTSIDE
 * the public web root on Hostinger (see README.md, deployment layout).
 *
 * NEVER commit real passwords or tokens to any shared location.
 * Tokens are handed over via the Secure Vault and pasted here by hand.
 */
return [

    // ---- Database (Hostinger MySQL) -------------------------------------
    'db' => [
        'host'    => 'localhost',
        'name'    => 'CHANGE_ME_db_name',
        'user'    => 'CHANGE_ME_db_user',
        'pass'    => 'CHANGE_ME_db_password',
        'charset' => 'utf8mb4',
    ],

    // ---- Seed users for setup/create_users.php ---------------------------
    // Run once from the command line / cron-job panel "PHP" after upload:
    //   php setup/create_users.php
    // It inserts these users with password_hash(). CHANGE the passwords
    // here before running, then DELETE the plain passwords from this file
    // (keep only the users in the database afterwards).
    'seed_users' => [
        [
            'username'     => 'CHANGE_ME_main_username',
            'password'     => 'CHANGE_ME_main_password',
            'role'         => 'main',          // full access, can create campaigns
            'display_name' => 'Global Free Souq',
        ],
        [
            'username'     => 'CHANGE_ME_guest_username',
            'password'     => 'CHANGE_ME_guest_password',
            'role'         => 'guest',         // view-only showcase login
            'display_name' => 'Guest',
        ],
    ],

    // ---- Meta Marketing API ----------------------------------------------
    // TODO (token phase): fill after the owner links his Facebook account in
    // Meta Accounts Center and the Meta connection is authorised.
    'meta' => [
        'access_token' => '',                  // long-lived user/system-user token
        'ad_account_id' => '',                 // e.g. act_1804827687205315 (no "act_" prefix needed here; client adds it)
        'api_version'  => 'v21.0',             // TODO: confirm latest stable at token phase
        'page_id'    => '',                    // Facebook Page ID the ads run from. Empty = the client
                                               // auto-discovers the first promotable Page on the ad
                                               // account; set it to pin a specific Page.
        'instagram_actor_id' => '',            // Instagram account ID (@globalfreesouq) for the ads'
                                               // Instagram identity. Requires the Instagram account to
                                               // be assigned to the system user as an asset (one-time
                                               // owner step, see README §7). Empty = Page identity only.
    ],

    // ---- TikTok Marketing API v1.3 ----------------------------------------
    // TODO (token phase): fill after the TikTok developer app is approved and
    // the owner completes advertiser authorisation (~2 min, one time).
    'tiktok' => [
        'access_token'  => '',                 // long-term token (does not expire)
        'advertiser_id' => '',                 // e.g. 7715702382172422150
        'api_base'      => 'https://business-api.tiktok.com/open_api/v1.3',
        'pixel_id'      => '',                 // the "GFS" website pixel ID — required to build a
                                               // website-conversions ad group (Purchase optimisation)
        'identity_id'   => '',                 // the @globalfreesouq identity ID used on ads
                                               // (CUSTOMIZED_USER identity from the advertiser/BC)
    ],

    // ---- App ---------------------------------------------------------------
    'app' => [
        'name'        => 'Global Free Souq — Ads Dashboard',
        'env'         => 'production',         // 'production' = errors hidden + logged privately
        'timezone'    => 'Asia/Qatar',
        'base_url'    => '',                   // e.g. https://ads.globalfreesouq.com (no trailing slash); '' = auto
        'upload_max_mb' => 200,                // creative video upload limit
    ],
];

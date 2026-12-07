<?php

$flag = static function (?string $value, bool $default): bool {
    if ($value === null || trim($value) === '') {
        return $default;
    }
    return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on', 'open'], true);
};

$sharedDir = null;
foreach ([env('GAMEJAM_SHARED_DIR'), base_path(), base_path('../web/src/lib')] as $candidate) {
    if (is_string($candidate) && $candidate !== '' && is_file("{$candidate}/gamejam.json") && is_file("{$candidate}/legal.json")) {
        $sharedDir = $candidate;
        break;
    }
}
if ($sharedDir === null) {
    throw new RuntimeException('Chýbajú súbory gamejam.json a legal.json (apps/web/src/lib).');
}
$rules = json_decode((string) file_get_contents("{$sharedDir}/gamejam.json"), true, 16, JSON_THROW_ON_ERROR);
$legal = json_decode((string) file_get_contents("{$sharedDir}/legal.json"), true, 16, JSON_THROW_ON_ERROR);

return [
    'registration_open' => $flag(env('REGISTRATION_OPEN'), true),

    'ip_hash_secret' => env('IP_HASH_SECRET'),
    'shared_client_ranges' => array_values(array_filter(array_map('trim', explode(',', (string) env('SHARED_CLIENT_RANGES', ''))))),
    'form_token_secret' => env('FORM_TOKEN_SECRET') ?: env('IP_HASH_SECRET'),

    'event_name' => $rules['event']['name'],
    'contact_email' => $rules['event']['contactEmail'],
    'data_controller' => $rules['event']['dataController'],
    'legal' => $legal,

    'mail' => [
        'registration_confirmation' => $flag(env('REGISTRATION_EMAILS'), false),
    ],

    'consent_version' => $legal['version'],
    'event_ends_at' => $rules['event']['endsAt'],

    'team' => $rules['team'],
    'ages' => $rules['ages'],
    'school_types' => array_keys($rules['schoolTypes']),
    'focus_options' => array_keys($rules['focus']),
    'school_type_labels' => $rules['schoolTypes'],
    'focus_labels' => $rules['focus'],
    'fields' => $rules['fields'],

    'data_retention_months_after_event' => $rules['event']['dataRetentionMonthsAfterEvent'],

    'registration' => [
        'window_seconds' => 3600,
        'attempts_per_ip' => 20,
        'successes_per_ip' => 5,
    ],

    'login' => [
        'max_failures' => 5,
        'window_seconds' => 900,
        'global_soft_cap' => 50,
        'max_delay_seconds' => 30,
        'bucket_count_cap' => 50,
        'global_count_cap' => 200,
    ],

    'retention' => [
        'ip_hash_days' => 30,
        'attempts_hours' => 24,
        'login_failure_audit_days' => 30,
    ],

    'device_cookie' => [
        'name' => env('DEVICE_COOKIE_NAME', '__Host-gj_device'),
        'ttl_days' => 30,
        'secure' => (bool) env('SESSION_SECURE_COOKIE', true),
    ],
];

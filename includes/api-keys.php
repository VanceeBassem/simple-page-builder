<?php
// Prevent direct access
if (!defined('ABSPATH')) {
  exit;
}

// ==================== API KEY MANAGEMENT FUNCTIONS ====================

/**
 * Generate a new API key with secure hashing
 */
function spb_generate_api_key($key_name, $expires_at = null)
{
  global $wpdb;
  $table_name = $wpdb->prefix . SPB_TABLE_API_KEYS;

  $final_expires_at = null;

  // Use provided expiration or default from settings
  if (!empty($expires_at) && $expires_at !== '') {
    $final_expires_at = sanitize_text_field($expires_at);
  } else {
    $default_expiry = get_option('spb_default_expiry', 'never');
    if ($default_expiry !== 'never') {
      $days = intval($default_expiry);
      if ($days > 0) {
        $final_expires_at = date('Y-m-d H:i:s', strtotime('+' . $days . ' days'));
      }
    }
  }

  $plain_key = wp_generate_password(64, false);
  $hashed_key = wp_hash_password($plain_key);
  $permissions = json_encode(['create_pages']);

  $data = [
    'api_key_hash' => $hashed_key,
    'key_name' => sanitize_text_field($key_name),
    'permissions' => $permissions,
  ];

  $formats = ['%s', '%s', '%s'];

  if (!empty($final_expires_at)) {
    $data['expires_at'] = $final_expires_at;
    $formats[] = '%s';
  }

  $result = $wpdb->insert($table_name, $data, $formats);

  if ($result === false) {
    error_log('SPB ERROR: Failed to insert API key: ' . $wpdb->last_error);
    return false;
  }

  return $plain_key;
}

/**
 * Verify API key with expiration check
 */
function spb_verify_api_key($plain_key)
{
  global $wpdb;
  $table_name = $wpdb->prefix . SPB_TABLE_API_KEYS;

  $keys = $wpdb->get_results("SELECT * FROM $table_name WHERE status = 'active'", ARRAY_A);
  foreach ($keys as $key) {
    if (wp_check_password($plain_key, $key['api_key_hash'])) {
      if ($key['expires_at'] && strtotime($key['expires_at']) < time()) {
        return false;
      }
      return $key;
    }
  }
  return false;
}

/**
 * Check rate limiting (100 requests per hour default)
 */
function spb_check_rate_limit($key_data)
{
  $current_hour = date('Y-m-d H');
  $last_hour = get_transient('spb_rate_' . $key_data['id']);
  if ($last_hour !== $current_hour) {
    set_transient('spb_rate_' . $key_data['id'], $current_hour, HOUR_IN_SECONDS);
    update_option('spb_requests_' . $key_data['id'], 0);
  }
  $requests = get_option('spb_requests_' . $key_data['id'], 0);
  $rate_limit = get_option('spb_rate_limit', 100);
  return $requests < $rate_limit;
}

/**
 * Increment request count for rate limiting
 */
function spb_increment_request($key_data)
{
  $requests = get_option('spb_requests_' . $key_data['id'], 0) + 1;
  update_option('spb_requests_' . $key_data['id'], $requests);
}
<?php
// Prevent direct access
if (!defined('ABSPATH')) {
  exit;
}

// ==================== REST API ENDPOINT ====================

/**
 * Main API endpoint for creating pages
 */
function spb_create_pages_endpoint(WP_REST_Request $request)
{
  $start_time = microtime(true);

  // Check if API is enabled globally
  $api_enabled = get_option('spb_api_enabled', 'yes');
  if ($api_enabled !== 'yes') {
    $response_time = (microtime(true) - $start_time) * 1000;
    spb_log_request('Unknown', 'Failed - API Disabled', 0, $_SERVER['REMOTE_ADDR'], $response_time);
    return new WP_Error('api_disabled', 'API access is currently disabled', ['status' => 503]);
  }

  // API Key authentication
  $api_key = $request->get_header('X-API-Key');
  if (!$api_key) {
    $response_time = (microtime(true) - $start_time) * 1000;
    spb_log_request('Unknown', 'Failed - No Key', 0, $_SERVER['REMOTE_ADDR'], $response_time);
    return new WP_Error('no_api_key', 'API key required', ['status' => 401]);
  }

  $key_data = spb_verify_api_key($api_key);
  if (!$key_data) {
    $response_time = (microtime(true) - $start_time) * 1000;
    spb_log_request('Unknown', 'Failed - Invalid Key', 0, $_SERVER['REMOTE_ADDR'], $response_time);
    return new WP_Error('invalid_api_key', 'Invalid API key', ['status' => 401]);
  }

  // Rate limiting check
  if (!spb_check_rate_limit($key_data)) {
    $response_time = (microtime(true) - $start_time) * 1000;
    spb_log_request($key_data['key_name'], 'Failed - Rate Limit', 0, $_SERVER['REMOTE_ADDR'], $response_time);
    return new WP_Error('rate_limit', 'Rate limit exceeded', ['status' => 429]);
  }

  // Validate request body
  $body = $request->get_json_params();
  if (!isset($body['pages']) || !is_array($body['pages'])) {
    $response_time = (microtime(true) - $start_time) * 1000;
    spb_log_request($key_data['key_name'], 'Failed - Bad Request', 0, $_SERVER['REMOTE_ADDR'], $response_time);
    return new WP_Error('bad_request', 'Invalid request body', ['status' => 400]);
  }

  // Create pages with enhanced validation
  $created_pages = [];
  $allowed_statuses = ['publish', 'draft', 'pending', 'private'];

  foreach ($body['pages'] as $page_data) {
    // Validate required fields
    if (!isset($page_data['title']) || empty(trim($page_data['title']))) {
      continue;
    }

    // Validate and sanitize status
    $status = sanitize_text_field($page_data['status'] ?? 'draft');
    if (!in_array($status, $allowed_statuses)) {
      $status = 'draft';
    }

    // Sanitize content
    $content = wp_kses_post($page_data['content'] ?? '');
    $title = sanitize_text_field($page_data['title']);

    $post_id = wp_insert_post([
      'post_title' => $title,
      'post_content' => $content,
      'post_status' => $status,
      'post_type' => 'page',
      'post_author' => 1,
    ]);

    if ($post_id && !is_wp_error($post_id)) {
      update_post_meta($post_id, '_spb_created', '1');
      update_post_meta($post_id, '_spb_api_key', $key_data['key_name']);
      $created_pages[] = [
        'id' => $post_id,
        'title' => get_the_title($post_id),
        'url' => get_permalink($post_id),
        'status' => $status,
      ];
    }
  }

  // Update API key usage stats
  global $wpdb;
  $wpdb->update(
    $wpdb->prefix . SPB_TABLE_API_KEYS,
    ['last_used' => current_time('mysql'), 'request_count' => $key_data['request_count'] + 1],
    ['id' => $key_data['id']]
  );
  spb_increment_request($key_data);

  // Log successful request
  $response_time = (microtime(true) - $start_time) * 1000;
  spb_log_request($key_data['key_name'], 'Success', count($created_pages), $_SERVER['REMOTE_ADDR'], $response_time);

  // Send webhook notification asynchronously
  if (!empty($created_pages)) {
    $webhook_data = [
      'event' => 'pages_created',
      'api_key_name' => $key_data['key_name'],
      'total_pages' => count($created_pages),
      'pages' => $created_pages
    ];

    wp_schedule_single_event(time() + 1, 'spb_send_webhook_event', [$webhook_data]);
  }

  return [
    'success' => true,
    'total_pages' => count($created_pages),
    'pages' => $created_pages,
    'response_time_ms' => round($response_time, 2),
  ];
}

// Register REST API route
add_action('rest_api_init', 'spb_register_api');
function spb_register_api()
{
  register_rest_route('pagebuilder/v1', '/create-pages', [
    'methods' => 'POST',
    'callback' => 'spb_create_pages_endpoint',
    'permission_callback' => '__return_true',
  ]);
}
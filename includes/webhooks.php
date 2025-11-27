<?php
// Prevent direct access
if (!defined('ABSPATH')) {
  exit;
}

// ==================== WEBHOOK SYSTEM ====================

/**
 * Send webhook notifications with retry logic and HMAC signatures
 */
function spb_send_webhook_notification($event_data)
{
  $webhook_url = get_option('spb_webhook_url', '');
  $webhook_secret = get_option('spb_webhook_secret', '');

  if (empty($webhook_url)) {
    return false;
  }

  // Generate request ID
  $request_id = 'req_' . bin2hex(random_bytes(8));
  $event_data['request_id'] = $request_id;
  $event_data['timestamp'] = current_time('c');

  // Convert to JSON
  $payload = json_encode($event_data);

  // Generate signature if secret is set
  $headers = [
    'Content-Type' => 'application/json',
    'User-Agent' => 'Simple-Page-Builder/1.0',
  ];

  if (!empty($webhook_secret)) {
    $signature = hash_hmac('sha256', $payload, $webhook_secret);
    $headers['X-Webhook-Signature'] = $signature;
  }

  // Send webhook with retry logic
  $max_retries = 2;
  $timeout = 10;

  for ($attempt = 0; $attempt <= $max_retries; $attempt++) {
    $response = wp_remote_post($webhook_url, [
      'headers' => $headers,
      'body' => $payload,
      'timeout' => $timeout,
      'redirection' => 5,
      'httpversion' => '1.0',
      'blocking' => true,
    ]);

    $is_success = !is_wp_error($response) && wp_remote_retrieve_response_code($response) >= 200 && wp_remote_retrieve_response_code($response) < 300;

    // Log webhook attempt
    spb_log_webhook_attempt($request_id, $event_data['event'], $is_success, $attempt, $response);

    if ($is_success) {
      return true;
    }

    // Exponential backoff: 1s, 2s, 4s
    if ($attempt < $max_retries) {
      sleep(pow(2, $attempt));
    }
  }

  return false;
}

/**
 * Log webhook delivery attempts
 */
function spb_log_webhook_attempt($request_id, $event, $success, $attempt, $response)
{
  $logs = get_option('spb_webhook_logs', []);

  $log_entry = [
    'request_id' => $request_id,
    'event' => $event,
    'timestamp' => current_time('mysql'),
    'success' => $success,
    'attempt' => $attempt + 1,
    'response_code' => is_wp_error($response) ? 'ERROR' : wp_remote_retrieve_response_code($response),
    'error_message' => is_wp_error($response) ? $response->get_error_message() : '',
  ];

  $logs[] = $log_entry;

  // Keep only last 100 webhook logs
  if (count($logs) > 100) {
    array_shift($logs);
  }

  update_option('spb_webhook_logs', $logs);
}

/**
 * Generate secure webhook secret
 */
function spb_generate_webhook_secret()
{
  return bin2hex(random_bytes(32));
}

// Register scheduled webhook action
add_action('spb_send_webhook_event', 'spb_handle_scheduled_webhook', 10, 1);
function spb_handle_scheduled_webhook($event_data)
{
  spb_send_webhook_notification($event_data);
}
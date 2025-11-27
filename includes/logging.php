<?php
// Prevent direct access
if (!defined('ABSPATH')) {
  exit;
}

// ==================== LOGGING SYSTEM ====================

/**
 * Log API requests with response time tracking
 */
function spb_log_request($api_key_name, $status, $pages_created, $ip, $response_time = null, $endpoint = null)
{
  $logs = get_option(SPB_LOG_OPTION, []);
  $logs[] = [
    'timestamp' => current_time('mysql'),
    'api_key_name' => $api_key_name,
    'endpoint' => $endpoint ?: '/pagebuilder/v1/create-pages',
    'status' => $status,
    'pages_created' => $pages_created,
    'response_time' => $response_time ? round($response_time, 2) : 0,
    'ip' => $ip,
  ];
  if (count($logs) > 1000) array_shift($logs);
  update_option(SPB_LOG_OPTION, $logs);
}
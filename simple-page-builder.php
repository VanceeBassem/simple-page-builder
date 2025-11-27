<?php
/**
 * Plugin Name: Simple Page Builder
 * Description: A plugin to create bulk pages via a secure REST API with authentication and webhooks.
 * Version: 1.0.0
 * Author: Vancee
 * License: GPL v2 or later
 */

// Prevent direct access
if (!defined('ABSPATH')) {
  exit;
}

// ==================== CONSTANTS & ACTIVATION ====================
define('SPB_TABLE_API_KEYS', 'spb_api_keys');
define('SPB_LOG_OPTION', 'spb_api_logs');

// Activation hook - creates database table
register_activation_hook(__FILE__, 'spb_activate');
function spb_activate()
{
  global $wpdb;
  $table_name = $wpdb->prefix . SPB_TABLE_API_KEYS;
  $charset_collate = $wpdb->get_charset_collate();

  $sql = "CREATE TABLE $table_name (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        api_key_hash varchar(255) NOT NULL,
        key_name varchar(100) NOT NULL,
        status enum('active','revoked') DEFAULT 'active',
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        expires_at datetime NULL,
        last_used datetime NULL,
        request_count int DEFAULT 0,
        permissions text NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY api_key_hash (api_key_hash)
    ) $charset_collate;";

  require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
  dbDelta($sql);
}

// Deactivation hook
register_deactivation_hook(__FILE__, 'spb_deactivate');
function spb_deactivate()
{
  // Clean up if needed
}

// ==================== INCLUDES ====================
// Include modular files for better organization
require_once plugin_dir_path(__FILE__) . 'includes/api-keys.php';
require_once plugin_dir_path(__FILE__) . 'includes/logging.php';
require_once plugin_dir_path(__FILE__) . 'includes/webhooks.php';
require_once plugin_dir_path(__FILE__) . 'includes/rest-api.php';
require_once plugin_dir_path(__FILE__) . 'includes/admin.php';
<?php
// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// ==================== ADMIN INTERFACE ====================

// Add admin menu
add_action('admin_menu', 'spb_admin_menu');
function spb_admin_menu()
{
    add_management_page('Page Builder', 'Page Builder', 'manage_options', 'simple-page-builder', 'spb_admin_page');
}

// Admin action processor
add_action('admin_init', 'spb_process_admin_actions');
function spb_process_admin_actions()
{
    if (!isset($_GET['page']) || $_GET['page'] !== 'simple-page-builder') {
        return;
    }

    global $wpdb;

    // Handle revoke action
    if (isset($_GET['revoke']) && is_numeric($_GET['revoke'])) {
        $key_id = intval($_GET['revoke']);

        if (!isset($_GET['_wpnonce']) || !wp_verify_nonce($_GET['_wpnonce'], 'spb_revoke_' . $key_id)) {
            wp_die('Security check failed');
        }

        $result = $wpdb->update(
            $wpdb->prefix . 'spb_api_keys',
            ['status' => 'revoked'],
            ['id' => $key_id],
            ['%s'],
            ['%d']
        );

        if ($result !== false) {
            wp_redirect(admin_url('tools.php?page=simple-page-builder&revoked=1#keys'));
            exit;
        }
    }

    // Handle reactivate action
    if (isset($_GET['reactivate']) && is_numeric($_GET['reactivate'])) {
        $key_id = intval($_GET['reactivate']);

        if (!isset($_GET['_wpnonce']) || !wp_verify_nonce($_GET['_wpnonce'], 'spb_reactivate_' . $key_id)) {
            wp_die('Security check failed');
        }

        $result = $wpdb->update(
            $wpdb->prefix . 'spb_api_keys',
            ['status' => 'active'],
            ['id' => $key_id],
            ['%s'],
            ['%d']
        );

        if ($result !== false) {
            wp_redirect(admin_url('tools.php?page=simple-page-builder&reactivated=1#keys'));
            exit;
        }
    }

    // Handle export logs
    if (isset($_GET['export_logs'])) {
        $logs = get_option(SPB_LOG_OPTION, []);
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="spb_logs_' . date('Y-m-d') . '.csv"');

        echo "Timestamp,Key Name,Endpoint,Status,Pages Created,Response Time (ms),IP\n";

        foreach ($logs as $log) {
            $response_time = isset($log['response_time']) ? $log['response_time'] : 0;
            $endpoint = isset($log['endpoint']) ? $log['endpoint'] : '/pagebuilder/v1/create-pages';

            echo '"' . $log['timestamp'] . '","' .
                $log['api_key_name'] . '","' .
                $endpoint . '","' .
                $log['status'] . '","' .
                $log['pages_created'] . '","' .
                $response_time . '","' .
                $log['ip'] . "\"\n";
        }
        exit;
    }

    // Handle settings save
    if (isset($_POST['save_settings']) && wp_verify_nonce($_POST['_wpnonce'], 'spb_settings')) {
        update_option('spb_webhook_url', sanitize_url($_POST['webhook_url']));
        update_option('spb_rate_limit', intval($_POST['rate_limit']));
        update_option('spb_api_enabled', sanitize_text_field($_POST['api_enabled']));
        update_option('spb_default_expiry', sanitize_text_field($_POST['default_expiry']));

        $webhook_secret = sanitize_text_field($_POST['webhook_secret']);
        if (empty($webhook_secret)) {
            update_option('spb_webhook_secret', spb_generate_webhook_secret());
        } else {
            update_option('spb_webhook_secret', $webhook_secret);
        }

        wp_redirect(admin_url('tools.php?page=simple-page-builder&settings_saved=1#settings'));
        exit;
    }

    // Handle test webhook
    if (isset($_POST['test_webhook']) && wp_verify_nonce($_POST['_wpnonce'], 'spb_test_webhook')) {
        $test_result = spb_send_webhook_notification([
            'event' => 'test',
            'api_key_name' => 'Test',
            'total_pages' => 2,
            'pages' => [
                ['id' => 1, 'title' => 'Test Page 1', 'url' => get_site_url() . '/test-1'],
                ['id' => 2, 'title' => 'Test Page 2', 'url' => get_site_url() . '/test-2']
            ]
        ]);

        if ($test_result) {
            wp_redirect(admin_url('tools.php?page=simple-page-builder&webhook_test=success#settings'));
        } else {
            wp_redirect(admin_url('tools.php?page=simple-page-builder&webhook_test=failed#settings'));
        }
        exit;
    }

    // Handle clear webhook logs
    if (isset($_POST['clear_webhook_logs']) && wp_verify_nonce($_POST['_wpnonce'], 'spb_clear_webhook_logs')) {
        update_option('spb_webhook_logs', []);
        wp_redirect(admin_url('tools.php?page=simple-page-builder&webhook_logs_cleared=1#webhook-logs'));
        exit;
    }
}

// Main admin page function
function spb_admin_page()
{
    wp_enqueue_script('jquery-ui-tabs');
    wp_enqueue_style('jquery-ui-css', '//code.jquery.com/ui/1.12.1/themes/base/jquery-ui.css');

    echo '<div class="wrap"><h1>Simple Page Builder</h1>';

    // Show success messages
    if (isset($_GET['settings_saved'])) {
        echo '<div class="notice notice-success"><p>Settings saved successfully.</p></div>';
    }
    if (isset($_GET['webhook_test'])) {
        if ($_GET['webhook_test'] === 'success') {
            echo '<div class="notice notice-success"><p>Test webhook sent successfully!</p></div>';
        } else {
            echo '<div class="notice notice-error"><p>Test webhook failed. Check the webhook logs.</p></div>';
        }
    }
    if (isset($_GET['webhook_logs_cleared'])) {
        echo '<div class="notice notice-success"><p>Webhook logs cleared.</p></div>';
    }

    echo '<div id="spb-tabs">';
    echo '<ul><li><a href="#keys">API Keys</a></li><li><a href="#logs">Activity Log</a></li><li><a href="#webhook-logs">Webhook Logs</a></li><li><a href="#pages">Created Pages</a></li><li><a href="#settings">Settings</a></li><li><a href="#docs">Documentation</a></li></ul>';

    // API Keys Tab
    echo '<div id="keys"><h2>Generate New API Key</h2>';

    if (isset($_GET['revoked'])) {
        echo '<div class="notice notice-success"><p>API key revoked successfully.</p></div>';
    }
    if (isset($_GET['reactivated'])) {
        echo '<div class="notice notice-success"><p>API key reactivated successfully.</p></div>';
    }

    echo '<form method="post">';
    wp_nonce_field('spb_generate_key');
    echo '<label>Key Name: <input type="text" name="key_name" required></label>';
    echo '<label>Expiration (optional): <input type="datetime-local" name="expires_at"></label>';
    echo '<input type="submit" name="generate_key" value="Generate Key">';
    echo '</form>';

    // Handle key generation
    if (isset($_POST['generate_key']) && wp_verify_nonce($_POST['_wpnonce'], 'spb_generate_key')) {
        $key = spb_generate_api_key($_POST['key_name'], $_POST['expires_at']);
        if ($key) {
            echo '<div class="notice notice-success"><p><strong>Generated Key (save this!):</strong> <code id="new-api-key">' . esc_html($key) . '</code> <button type="button" class="button button-small" onclick="copyApiKey()">Copy to Clipboard</button></p><p><em>This key will only be shown once. Save it securely!</em></p></div>';
        } else {
            echo '<div class="notice notice-error"><p>Error generating key.</p></div>';
        }
    }

    global $wpdb;
    $keys = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}spb_api_keys ORDER BY created_at DESC");
    echo '<h2>API Keys</h2><table class="widefat"><thead><tr><th>Name</th><th>Preview</th><th>Status</th><th>Created</th><th>Last Used</th><th>Requests</th><th>Actions</th></tr></thead><tbody>';

    if (empty($keys)) {
        echo '<tr><td colspan="7">No API keys found.</td></tr>';
    } else {
        foreach ($keys as $k) {
            $revoke_url = wp_nonce_url(
                admin_url('tools.php?page=simple-page-builder&revoke=' . $k->id),
                'spb_revoke_' . $k->id
            );

            $reactivate_url = wp_nonce_url(
                admin_url('tools.php?page=simple-page-builder&reactivate=' . $k->id),
                'spb_reactivate_' . $k->id
            );

            $status_badge = ($k->status === 'active') ?
                '<span style="color: green;">● Active</span>' :
                '<span style="color: red;">● Revoked</span>';

            echo '<tr>
                    <td>' . esc_html($k->key_name) . '</td>
                    <td>' . substr($k->api_key_hash, 0, 8) . '***</td>
                    <td>' . $status_badge . '</td>
                    <td>' . esc_html($k->created_at) . '</td>
                    <td>' . esc_html($k->last_used ?: 'Never') . '</td>
                    <td>' . intval($k->request_count) . '</td>
                    <td>';

            if ($k->status === 'active') {
                echo '<a href="' . esc_url($revoke_url) . '" style="color: red;">Revoke</a>';
            } else {
                echo '<a href="' . esc_url($reactivate_url) . '" style="color: green;">Reactivate</a>';
                echo ' | <em>Revoked</em>';
            }

            echo '</td></tr>';
        }
    }
    echo '</tbody></table>';
    echo '</div>';

    // Activity Log Tab
    echo '<div id="logs"><h2>API Activity Log</h2>';
    $logs = get_option(SPB_LOG_OPTION, []);
    echo '<table class="widefat"><thead><tr><th>Timestamp</th><th>Key Name</th><th>Endpoint</th><th>Status</th><th>Pages Created</th><th>Response Time</th><th>IP</th></tr></thead><tbody>';
    foreach (array_reverse($logs) as $log) {
        $response_time_display = isset($log['response_time']) && $log['response_time'] > 0 ?
            number_format($log['response_time'], 2) . ' ms' : 'N/A';
        $endpoint_display = isset($log['endpoint']) ? $log['endpoint'] : '/pagebuilder/v1/create-pages';

        echo '<tr>
                <td>' . esc_html($log['timestamp']) . '</td>
                <td>' . esc_html($log['api_key_name']) . '</td>
                <td>' . esc_html($endpoint_display) . '</td>
                <td>' . esc_html($log['status']) . '</td>
                <td>' . intval($log['pages_created']) . '</td>
                <td>' . esc_html($response_time_display) . '</td>
                <td>' . esc_html($log['ip']) . '</td>
            </tr>';
    }
    echo '</tbody></table>';
    echo '<a href="' . esc_url(admin_url('tools.php?page=simple-page-builder&export_logs=1')) . '">Export CSV</a>';
    echo '</div>';

    // Webhook Logs Tab
    echo '<div id="webhook-logs"><h2>Webhook Delivery Logs</h2>';
    $webhook_logs = get_option('spb_webhook_logs', []);

    if (empty($webhook_logs)) {
        echo '<p>No webhook logs found.</p>';
    } else {
        echo '<table class="widefat"><thead><tr><th>Request ID</th><th>Event</th><th>Timestamp</th><th>Attempt</th><th>Status</th><th>Response Code</th><th>Error</th></tr></thead><tbody>';
        foreach (array_reverse($webhook_logs) as $log) {
            $status_badge = $log['success'] ?
                '<span style="color: green;">✓ Success</span>' :
                '<span style="color: red;">✗ Failed</span>';

            echo '<tr>
                    <td><code>' . esc_html($log['request_id']) . '</code></td>
                    <td>' . esc_html($log['event']) . '</td>
                    <td>' . esc_html($log['timestamp']) . '</td>
                    <td>' . intval($log['attempt']) . '</td>
                    <td>' . $status_badge . '</td>
                    <td>' . esc_html($log['response_code']) . '</td>
                    <td>' . esc_html($log['error_message']) . '</td>
                </tr>';
        }
        echo '</tbody></table>';

        echo '<br><form method="post">';
        wp_nonce_field('spb_clear_webhook_logs');
        echo '<input type="submit" name="clear_webhook_logs" value="Clear Logs" class="button">';
        echo '</form>';
    }
    echo '</div>';

    // Created Pages Tab
    echo '<div id="pages"><h2>Created Pages</h2>';
    $pages = get_posts(['post_type' => 'page', 'meta_key' => '_spb_created', 'meta_value' => '1', 'numberposts' => -1]);
    echo '<table class="widefat"><thead><tr><th>Title</th><th>URL</th><th>Created Date</th><th>API Key</th></tr></thead><tbody>';
    foreach ($pages as $p) {
        $api_key = get_post_meta($p->ID, '_spb_api_key', true);
        echo '<tr><td>' . esc_html($p->post_title) . '</td><td><a href="' . get_permalink($p->ID) . '" target="_blank">' . get_permalink($p->ID) . '</a></td><td>' . $p->post_date . '</td><td>' . esc_html($api_key) . '</td></tr>';
    }
    echo '</tbody></table></div>';

    // Settings Tab
    echo '<div id="settings"><h2>Settings</h2><form method="post">';
    wp_nonce_field('spb_settings');
    $webhook_url = get_option('spb_webhook_url', '');
    $webhook_secret = get_option('spb_webhook_secret', '');
    $rate_limit = get_option('spb_rate_limit', 100);
    $api_enabled = get_option('spb_api_enabled', 'yes');
    $default_expiry = get_option('spb_default_expiry', 'never');

    echo '<h3>Webhook Settings</h3>';
    echo '<label>Webhook URL: <input type="url" name="webhook_url" value="' . esc_attr($webhook_url) . '" placeholder="https://example.com/webhook" style="width: 400px;"></label><br><br>';

    echo '<label>Webhook Secret: <input type="text" name="webhook_secret" value="' . esc_attr($webhook_secret) . '" placeholder="Leave empty to generate new secret" style="width: 400px;"></label>';
    echo '<p class="description">Used to verify webhook signatures. Keep this secret!</p>';

    if (empty($webhook_secret)) {
        echo '<p><strong>No webhook secret set. A new one will be generated when you save.</strong></p>';
    } else {
        echo '<p><strong>Current secret: ' . substr($webhook_secret, 0, 8) . '***</strong></p>';
    }

    echo '<br><hr><h3>API Settings</h3>';
    echo '<label>Rate Limit (requests/hour): <input type="number" name="rate_limit" value="' . intval($rate_limit) . '"></label><br><br>';
    echo '<label>API Enabled: <select name="api_enabled"><option value="yes"' . ($api_enabled == 'yes' ? ' selected' : '') . '>Yes</option><option value="no"' . ($api_enabled == 'no' ? ' selected' : '') . '>No</option></select></label><br><br>';
    echo '<label>Default Expiration: <select name="default_expiry"><option value="never"' . ($default_expiry == 'never' ? ' selected' : '') . '>Never</option><option value="30">30 days</option><option value="60">60 days</option><option value="90">90 days</option></select></label><br><br>';
    echo '<input type="submit" name="save_settings" value="Save Settings" class="button button-primary">';
    echo '</form>';

    // Test Webhook Section
    if (!empty($webhook_url)) {
        echo '<hr><h3>Test Webhook</h3>';
        echo '<form method="post">';
        wp_nonce_field('spb_test_webhook');
        echo '<input type="submit" name="test_webhook" value="Send Test Webhook" class="button">';
        echo '</form>';
    }
    echo '</div>';

    // Documentation Tab
    echo '<div id="docs"><h2>API Documentation</h2>';

    echo '<h3>API Endpoint</h3>';
    echo '<p><strong>Endpoint:</strong> POST ' . get_rest_url() . 'pagebuilder/v1/create-pages</p>';
    echo '<p><strong>Authentication:</strong> Include <code>X-API-Key</code> header with your API key.</p>';

    echo '<h3>Request Example</h3>';
    echo '<pre><code>{
  "pages": [
    {
      "title": "About Us",
      "content": "About us content...",
      "status": "publish"
    },
    {
      "title": "Contact",
      "content": "Contact content...", 
      "status": "draft"
    }
  ]
}</code></pre>';

    echo '<h3>Success Response</h3>';
    echo '<pre><code>{
  "success": true,
  "total_pages": 2,
  "pages": [
    {
      "id": 123,
      "title": "About Us",
      "url": "http://yoursite.com/about-us"
    },
    {
      "id": 124, 
      "title": "Contact",
      "url": "http://yoursite.com/contact"
    }
  ],
  "response_time_ms": 245.67
}</code></pre>';

    echo '<h3>Error Responses</h3>';

    echo '<h4>401 Unauthorized - Invalid API Key</h4>';
    echo '<pre><code>{
  "code": "invalid_api_key",
  "message": "Invalid API key",
  "data": {
    "status": 401
  }
}</code></pre>';

    echo '<h4>429 Too Many Requests - Rate Limit</h4>';
    echo '<pre><code>{
  "code": "rate_limit", 
  "message": "Rate limit exceeded",
  "data": {
    "status": 429
  }
}</code></pre>';

    echo '<h4>400 Bad Request - Invalid Input</h4>';
    echo '<pre><code>{
  "code": "bad_request",
  "message": "Invalid request body", 
  "data": {
    "status": 400
  }
}</code></pre>';

    echo '<h4>503 Service Unavailable - API Disabled</h4>';
    echo '<pre><code>{
  "code": "api_disabled",
  "message": "API access is currently disabled",
  "data": {
    "status": 503
  }
}</code></pre>';

    echo '<h3>cURL Examples</h3>';

    echo '<h4>Basic Example</h4>';
    echo '<pre><code>curl -X POST \\
  -H "X-API-Key: your_api_key_here" \\
  -H "Content-Type: application/json" \\
  -d \'{"pages": [{"title": "Test Page", "content": "Content", "status": "publish"}]}\' \\
  ' . get_rest_url() . 'pagebuilder/v1/create-pages</code></pre>';

    echo '<h3>Webhook Notifications</h3>';
    echo '<p>When pages are created successfully, a webhook POST request will be sent to your configured URL.</p>';

    echo '<h4>Webhook Payload</h4>';
    echo '<pre><code>{
  "event": "pages_created",
  "timestamp": "2025-10-07T14:30:00Z", 
  "request_id": "req_abc123xyz",
  "api_key_name": "Production Server",
  "total_pages": 3,
  "pages": [
    {
      "id": 123,
      "title": "About Us",
      "url": "http://site.com/about"
    },
    {
      "id": 124,
      "title": "Contact",
      "url": "http://site.com/contact"
    }
  ]
}</code></pre>';

    echo '<h4>Webhook Security</h4>';
    echo '<p>If a webhook secret is configured, requests will include an <code>X-Webhook-Signature</code> header using HMAC-SHA256.</p>';

    echo '<h5>PHP Verification Example</h5>';
    echo '<pre><code>// PHP example
$secret = "your_webhook_secret";
$payload = file_get_contents("php://input");
$signature = hash_hmac("sha256", $payload, $secret);
$header_signature = $_SERVER["HTTP_X_WEBHOOK_SIGNATURE"];

if (hash_equals($signature, $header_signature)) {
    // Signature is valid
    $data = json_decode($payload, true);
    http_response_code(200);
} else {
    // Invalid signature
    http_response_code(401);
    exit("Invalid signature");
}</code></pre>';

    echo '</div>';

    echo '</div></div>';
    echo '<script>
    jQuery("#spb-tabs").tabs();
    
    function copyApiKey() {
        const apiKeyElement = document.getElementById("new-api-key");
        const textArea = document.createElement("textarea");
        textArea.value = apiKeyElement.textContent;
        document.body.appendChild(textArea);
        textArea.select();
        document.execCommand("copy");
        document.body.removeChild(textArea);
        
        // Show success feedback
        const button = event.target;
        const originalText = button.textContent;
        button.textContent = "Copied!";
        button.style.backgroundColor = "#46b450";
        button.style.color = "white";
        
        setTimeout(function() {
            button.textContent = originalText;
            button.style.backgroundColor = "";
            button.style.color = "";
        }, 2000);
    }
    </script>';
}
?>
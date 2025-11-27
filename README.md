# Simple Page Builder - WordPress Plugin

A secure WordPress plugin that enables bulk page creation via REST API with advanced authentication, webhook notifications, and comprehensive management tools.

## 🚀 Features

- **Secure REST API Endpoint** - Create bulk pages via external applications
- **API Key Authentication** - Production-ready token-based authentication
- **Webhook Notifications** - Real-time notifications for page creation events
- **Admin Dashboard** - Complete management interface under Tools → Page Builder
- **Activity Logging** - Comprehensive audit trails for all API requests
- **Rate Limiting** - Configurable request limits per API key
- **Security First** - HMAC signatures, hashed API keys, and secure storage

## 📋 Requirements

- WordPress 5.0 or higher
- PHP 7.4 or higher
- MySQL 5.6 or higher

## 🛠 Installation

1. Upload the plugin files to `/wp-content/plugins/simple-page-builder/`
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Navigate to **Tools → Page Builder** to configure the plugin
4. Generate your first API key in the API Keys Management tab

## 🔌 API Usage

### Authentication
All API requests require an API Key in the `X-API-Key` header:

```http
X-API-Key: your_api_key_here
Create Pages Endpoint
Endpoint: POST /wp-json/pagebuilder/v1/create-pages

Headers:

http
Content-Type: application/json
X-API-Key: your_api_key_here
Request Body:

json
{
  "pages": [
    {
      "title": "About Us",
      "content": "Page content here",
      "status": "publish",
      "slug": "about-us",
      "template": "page-template.php"
    },
    {
      "title": "Contact",
      "content": "Contact page content",
      "status": "draft",
      "slug": "contact"
    }
  ]
}
Success Response (200):

json
{
  "success": true,
  "data": {
    "request_id": "req_abc123",
    "total_pages": 2,
    "created_pages": [
      {
        "id": 123,
        "title": "About Us",
        "slug": "about-us",
        "url": "https://yoursite.com/about-us",
        "edit_url": "https://yoursite.com/wp-admin/post.php?post=123&action=edit"
      }
    ],
    "failed_pages": []
  }
}
Error Response (400):

json
{
  "success": false,
  "error": {
    "code": "invalid_pages_data",
    "message": "Pages data must be a non-empty array"
  }
}
cURL Example
bash
curl -X POST https://yoursite.com/wp-json/pagebuilder/v1/create-pages \
  -H "Content-Type: application/json" \
  -H "X-API-Key: your_api_key_here" \
  -d '{
    "pages": [
      {
        "title": "Test Page",
        "content": "This is a test page created via API",
        "status": "publish"
      }
    ]
  }'
🔐 Webhook Notifications
When pages are created successfully, the plugin sends a POST request to your configured webhook URL:

Webhook Payload:

json
{
  "event": "pages_created",
  "timestamp": "2025-10-07T14:30:00Z",
  "request_id": "req_abc123xyz",
  "api_key_name": "Production Server",
  "total_pages": 3,
  "pages": [
    {
      "id": 123,
      "title": "About Us",
      "url": "https://yoursite.com/about",
      "edit_url": "https://yoursite.com/wp-admin/post.php?post=123&action=edit"
    }
  ]
}
Security Headers:

X-Webhook-Signature: HMAC-SHA256 signature for verification

X-Webhook-Timestamp: Timestamp to prevent replay attacks

Verifying Webhook Signatures
php
$secret = 'your_webhook_secret';
$payload = file_get_contents('php://input');
$signature = hash_hmac('sha256', $payload, $secret);

if (hash_equals($signature, $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'])) {
    // Signature is valid
    $data = json_decode($payload, true);
} else {
    // Invalid signature
    http_response_code(401);
    exit;
}
🎯 Admin Interface
API Keys Management
Generate new API keys with customizable expiration

View key usage statistics and last used timestamps

Revoke keys instantly

Secure key storage (only shown once upon generation)

Activity Logs
Comprehensive request logging with filters

Export logs as CSV

IP address tracking and response time monitoring

Created Pages
View all pages created via API

Quick links to edit pages in WordPress

Filter by date range and API key

Settings
Configure default webhook URL

Set rate limits (requests per hour)

Manage global API access

Configure default key expiration

🔒 Security Features
API Key Hashing: Keys are stored using WordPress password hashing

Rate Limiting: Configurable limits to prevent abuse

HMAC Signatures: Secure webhook verification

Request Logging: Complete audit trail for all API interactions

Input Validation: Comprehensive data validation and sanitization

Nonce Verification: WordPress security nonces for admin actions

📊 Database Schema
The plugin creates a custom table for API key management:

sql
CREATE TABLE wp_spb_api_keys (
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
);
🐛 Troubleshooting
Common Issues
API Key Not Working

Check if the key is active and not expired

Verify the key is correctly included in the X-API-Key header

Check if API access is enabled in settings

Webhook Not Firing

Verify webhook URL is correctly configured

Check the activity logs for webhook delivery status

Ensure the webhook endpoint is accessible and returns 200 OK

Rate Limit Exceeded

Check the current rate limit settings

View request counts in the API Keys management tab

Consider increasing limits or optimizing request frequency

Debug Mode
Enable WordPress debug mode to see detailed error messages:

php
// wp-config.php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
🔄 Changelog
Version 1.0.0
Initial release

Secure REST API for bulk page creation

API key authentication system

Webhook notifications

Comprehensive admin interface

🤝 Contributing
We welcome contributions! Please feel free to submit pull requests or open issues for bugs and feature requests.

📄 License
This plugin is licensed under the GPL v2 or later.

🆘 Support
For support and documentation, please visit the plugin's GitHub repository or contact the development team.

text

## Git Commands to Set Up Repository

```bash
# Initialize git repository
git init

# Add all files
git add .

# Make initial commit
git commit -m "Initial commit: Simple Page Builder plugin v1.0.0

- Secure REST API for bulk page creation
- API key authentication system  
- Webhook notifications
- Comprehensive admin interface
- Activity logging and monitoring"

# Create GitHub repository and push
git remote add origin https://github.com/VanceeBassem/simple-page-builder.git
git branch -M main
git push -u origin main

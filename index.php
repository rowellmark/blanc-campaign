<?php
/**
 * Plugin Name: Blanc Leads - Campaigns
 * Description: Campaigns and newsletters extension for Blanc Leads CRM.
 * Version: 1.4.0
 * Author: Rowell Mark Blanca
 * Author URI: https://www.rowellblanca.dev/
 * Text Domain: blanc-leads-campaign
 * Requires Plugins: blanc-leads
 */

if (!defined('ABSPATH')) {
    exit;
}

// Check for base plugin dependency
add_action('plugins_loaded', 'blanc_leads_campaign_check_dependency');

function blanc_leads_campaign_check_dependency() {
    if (!class_exists('BlancLeads\Plugin')) {
        add_action('admin_notices', function() {
            ?>
            <div class="notice notice-error is-dismissible" style="border-left-color: #d88d5d; padding: 15px 20px; background: #fff; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05), 0 2px 4px -1px rgba(0,0,0,0.03); border-radius: 4px; margin: 15px 0;">
                <p style="margin: 0; color: #4a5568; font-size: 13px; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;">
                    The <strong>Blanc Leads - Campaigns</strong> addon requires the core <strong>Blanc Leads</strong> plugin to be installed and active.
                </p>
            </div>
            <?php
        });
        return;
    }

    // Register Autoloader for the BlancLeadsCampaign namespace
    spl_autoload_register(function ($class) {
        $prefix = 'BlancLeadsCampaign\\';
        $base_dir = __DIR__ . '/includes/';

        $len = strlen($prefix);
        if (strncmp($prefix, $class, $len) !== 0) {
            return;
        }

        $relative_class = substr($class, $len);
        $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';

        if (file_exists($file)) {
            require $file;
        }
    });

    // Initialize the addon
    \BlancLeadsCampaign\Plugin::init(__FILE__);

}

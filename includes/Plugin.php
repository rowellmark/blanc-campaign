<?php
namespace BuildForUserLeadsCampaign;

if (!defined('ABSPATH')) {
    exit;
}

class Plugin {
    const VERSION = '1.4.0';
    private static $plugin_file;

    public static function init($plugin_file) {
        self::$plugin_file = $plugin_file;

        // Register activation hook
        register_activation_hook($plugin_file, ['BuildForUserLeadsCampaign\Activator', 'activate']);
        add_action('plugins_loaded', ['BuildForUserLeadsCampaign\Activator', 'maybe_upgrade']);

        // Admin structures
        add_action('admin_menu', [__CLASS__, 'admin_menu'], 15);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_assets']);

        // Register AJAX handlers with dual-prefix registration
        $wp_ajaxs = [
            'get_blast_recipients' => ['BuildForUserLeadsCampaign\Admin\Handlers', 'get_recipients_count'],
            'create_blast' => ['BuildForUserLeadsCampaign\Admin\Handlers', 'create_blast'],
            'send_blast_batch' => ['BuildForUserLeadsCampaign\Admin\Handlers', 'send_blast_batch'],
            'ai_draft_newsletter' => ['BuildForUserLeadsCampaign\Admin\Handlers', 'ai_draft_newsletter'],
            'delete_blast' => ['BuildForUserLeadsCampaign\Admin\Handlers', 'delete_blast'],
            'get_templates' => ['BuildForUserLeadsCampaign\Admin\Handlers', 'get_templates'],
            'save_template' => ['BuildForUserLeadsCampaign\Admin\Handlers', 'save_template'],
            'delete_template' => ['BuildForUserLeadsCampaign\Admin\Handlers', 'delete_template'],
            'campaign_save_email_settings' => ['BuildForUserLeadsCampaign\Admin\Handlers', 'save_email_settings']
        ];

        foreach ($wp_ajaxs as $action => $callback) {
            add_action('wp_ajax_buildforuser_leads_' . $action, $callback);
            add_action('wp_ajax_blanc_leads_' . $action, $callback);
        }

        // Mobile REST endpoints
        new \BuildForUserLeadsCampaign\Admin\AppRESTController();
    }

    public static function admin_menu() {
        // Add submenu page under buildforuser-leads or blanc-leads parent page
        $parent = class_exists('\BuildForUserLeads\Plugin') ? 'buildforuser-leads' : 'blanc-leads';
        add_submenu_page(
            $parent,
            'Campaigns',
            '🚀 Campaigns',
            'manage_options',
            'buildforuser-leads-campaign',
            ['BuildForUserLeadsCampaign\Admin\Pages', 'render_newsletter_page']
        );
    }

    public static function enqueue_assets($hook) {
        // Enqueue only on our submenu page
        if (strpos($hook, 'buildforuser-leads-campaign') === false && strpos($hook, 'blanc-leads-campaign') === false) {
            return;
        }

        wp_enqueue_media();

        // Enqueue premium fonts
        wp_enqueue_style(
            'blanc-leads-campaign-fonts',
            'https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Outfit:wght@400;500;600;700;800&display=swap',
            [],
            null
        );

        // Enqueue CSS
        wp_enqueue_style(
            'blanc-leads-campaign-admin',
            plugins_url('assets/admin.css', self::$plugin_file),
            [],
            self::VERSION
        );

        // Enqueue JS
        wp_enqueue_script(
            'blanc-leads-campaign-admin',
            plugins_url('assets/admin.js', self::$plugin_file),
            ['jquery'],
            self::VERSION,
            true
        );

        $branding = [];
        $email_service_class = class_exists('\BuildForUserLeads\Services\EmailService') ? '\BuildForUserLeads\Services\EmailService' : (class_exists('\BlancLeads\Services\EmailService') ? '\BlancLeads\Services\EmailService' : '');
        if ($email_service_class) {
            $branding = $email_service_class::branding_settings();
        }

        // Localize variables
        wp_localize_script('blanc-leads-campaign-admin', 'blancLeadsNewsletter', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'createNonce' => wp_create_nonce('blanc_leads_create_blast'),
            'sendNonce' => wp_create_nonce('blanc_leads_send_blast'),
            'countNonce' => wp_create_nonce('blanc_leads_count_recipients'),
            'aiNonce' => wp_create_nonce('blanc_leads_ai_draft'),
            'deleteNonce' => wp_create_nonce('blanc_leads_delete_blast'),
            'getTemplatesNonce' => wp_create_nonce('blanc_leads_get_templates'),
            'saveTemplateNonce' => wp_create_nonce('blanc_leads_save_template'),
            'deleteTemplateNonce' => wp_create_nonce('blanc_leads_delete_template'),
            'saveEmailSettingsNonce' => wp_create_nonce('blanc_leads_campaign_save_email_settings'),
            'branding' => $branding,
        ]);
    }
}

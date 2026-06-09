<?php
namespace BlancLeadsCampaign;

if (!defined('ABSPATH')) {
    exit;
}

class Plugin {
    const VERSION = '1.4.0';
    private static $plugin_file;

    public static function init($plugin_file) {
        self::$plugin_file = $plugin_file;

        // Register activation hook
        register_activation_hook($plugin_file, ['BlancLeadsCampaign\Activator', 'activate']);
        add_action('plugins_loaded', ['BlancLeadsCampaign\Activator', 'maybe_upgrade']);

        // Admin structures
        add_action('admin_menu', [__CLASS__, 'admin_menu'], 15);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_assets']);

        // Register AJAX handlers
        add_action('wp_ajax_blanc_leads_get_blast_recipients', ['BlancLeadsCampaign\Admin\Handlers', 'get_recipients_count']);
        add_action('wp_ajax_blanc_leads_create_blast', ['BlancLeadsCampaign\Admin\Handlers', 'create_blast']);
        add_action('wp_ajax_blanc_leads_send_blast_batch', ['BlancLeadsCampaign\Admin\Handlers', 'send_blast_batch']);
        add_action('wp_ajax_blanc_leads_ai_draft_newsletter', ['BlancLeadsCampaign\Admin\Handlers', 'ai_draft_newsletter']);
        add_action('wp_ajax_blanc_leads_delete_blast', ['BlancLeadsCampaign\Admin\Handlers', 'delete_blast']);
        add_action('wp_ajax_blanc_leads_get_templates', ['BlancLeadsCampaign\Admin\Handlers', 'get_templates']);
        add_action('wp_ajax_blanc_leads_save_template', ['BlancLeadsCampaign\Admin\Handlers', 'save_template']);
        add_action('wp_ajax_blanc_leads_delete_template', ['BlancLeadsCampaign\Admin\Handlers', 'delete_template']);
        add_action('wp_ajax_blanc_leads_campaign_save_email_settings', ['BlancLeadsCampaign\Admin\Handlers', 'save_email_settings']);

        // Mobile REST endpoints
        new \BlancLeadsCampaign\Admin\AppRESTController();
    }

    public static function admin_menu() {
        // Add submenu page under blanc-leads parent page
        add_submenu_page(
            'blanc-leads',
            'Campaigns',
            '🚀 Campaigns',
            'manage_options',
            'blanc-leads-campaign',
            ['BlancLeadsCampaign\Admin\Pages', 'render_newsletter_page']
        );
    }

    public static function enqueue_assets($hook) {
        // Enqueue only on our submenu page
        if (strpos($hook, 'blanc-leads-campaign') === false) {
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
        if (class_exists('\BlancLeads\Services\EmailService')) {
            $branding = \BlancLeads\Services\EmailService::branding_settings();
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

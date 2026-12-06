<?php
namespace BuildForUserLeadsCampaign;

if (!defined('ABSPATH')) {
    exit;
}

class Activator {
    const VERSION = '1.4.0';

    public static function activate() {
        global $wpdb;
        $table = Helpers::newsletter_table_name();
        $templates_table = Helpers::templates_table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            subject TEXT NOT NULL,
            message LONGTEXT NOT NULL,
            email_design VARCHAR(50) NOT NULL DEFAULT 'default',
            custom_html LONGTEXT NULL,
            sent_by BIGINT UNSIGNED NULL,
            status VARCHAR(40) NOT NULL DEFAULT 'draft',
            total_recipients INT NOT NULL DEFAULT 0,
            sent_count INT NOT NULL DEFAULT 0,
            failed_count INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            completed_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY created_at (created_at),
            KEY status (status)
        ) {$charset_collate};";

        $sql_templates = "CREATE TABLE {$templates_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(255) NOT NULL,
            subject TEXT NOT NULL,
            content LONGTEXT NOT NULL,
            email_design VARCHAR(50) NOT NULL DEFAULT 'default',
            custom_html LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY name (name)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
        dbDelta($sql_templates);

        self::migrate_campaign_templates_to_shared();

        update_option('blanc_leads_campaign_version', self::VERSION);
    }

    public static function maybe_upgrade() {
        if (get_option('blanc_leads_campaign_version') !== self::VERSION) {
            self::activate();
        }
    }

    public static function migrate_campaign_templates_to_shared() {
        if (get_option('blanc_leads_campaign_templates_migrated') === '1' || (!class_exists('\BuildForUserLeads\Helpers') && !class_exists('\BlancLeads\Helpers'))) {
            return;
        }

        global $wpdb;
        $templates_table = Helpers::templates_table_name();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $templates_table)) !== $templates_table) {
            self::seed_campaign_defaults();
            update_option('blanc_leads_campaign_templates_migrated', '1');
            return;
        }

        $rows = $wpdb->get_results("SELECT * FROM {$templates_table} ORDER BY created_at ASC");
        if (empty($rows)) {
            self::seed_campaign_defaults();
            update_option('blanc_leads_campaign_templates_migrated', '1');
            return;
        }

        $helpers_class = class_exists('\BuildForUserLeads\Helpers') ? '\BuildForUserLeads\Helpers' : '\BlancLeads\Helpers';
        $shared = $helpers_class::email_templates();
        foreach ($rows as $row) {
            $base_name = sanitize_text_field($row->name ?: 'Campaign Template');
            $name = $helpers_class::unique_template_name($base_name, $shared);
            $shared[$name] = [
                'subject' => sanitize_text_field($row->subject ?: $name),
                'content' => sanitize_textarea_field($row->content ?: ''),
                'email_design' => sanitize_key($row->email_design ?: 'default'),
                'custom_html' => (string) ($row->custom_html ?: ''),
                'audience' => 'both',
                'origin' => 'campaign_migrated',
            ];
        }

        $helpers_class::save_email_templates($shared);
        self::seed_campaign_defaults();
        update_option('blanc_leads_campaign_templates_migrated', '1');
    }

    private static function seed_campaign_defaults() {
        if (!class_exists('\BuildForUserLeads\Helpers') && !class_exists('\BlancLeads\Helpers')) {
            return;
        }

        $helpers_class = class_exists('\BuildForUserLeads\Helpers') ? '\BuildForUserLeads\Helpers' : '\BlancLeads\Helpers';
        $shared = $helpers_class::email_templates();
        $defaults = [
            'Welcome & Onboarding' => [
                'subject' => 'Welcome to [Company Name]! Here is your quick start guide',
                'content' => "Hi {first_name},\n\nWe're delighted to welcome you to the [Company Name] family.\n\nTo get started, here are our top resources:\n1. Quick Start Guide: [Link to Guide]\n2. Video Tutorials: [Link to Videos]\n3. Schedule a Kickoff: [Link to Booking Page]\n\nIf you have any questions, reply directly to this email.\n\nBest regards,\n[Your Name]\n[Your Company]",
                'email_design' => 'default',
            ],
            'Product / Service Launch' => [
                'subject' => 'Introducing our brand new [Product/Service]!',
                'content' => "Hi {first_name},\n\nWe are thrilled to announce the launch of [Product/Service Name].\n\nIt is designed to help you [mention key benefit] and includes:\n- Key Feature 1\n- Key Feature 2\n- Key Feature 3\n\nClick below to learn more or schedule a walkthrough:\n[Link/Call-to-Action]\n\nBest regards,\n[Your Name]\n[Your Company]",
                'email_design' => 'minimalist',
            ],
            'Special Promotion / Offer' => [
                'subject' => 'Exclusive: Save [Discount]% on [Service/Product] for a limited time!',
                'content' => "Hi {first_name},\n\nWe have an exclusive offer for you. For the next [number] days, save [Discount]% on [Product/Service Name].\n\nUse coupon code SPECIAL[Discount] at checkout or click below:\n[Claim Your Discount Link]\n\nHurry, this offer expires on [Date/Day].\n\nWarm regards,\n[Your Name]\n[Your Company]",
                'email_design' => 'marketing',
            ],
            'Monthly Newsletter Update' => [
                'subject' => '[Month] Newsletter: Insights, Updates, and What is Next',
                'content' => "Hi {first_name},\n\nWelcome to this month's newsletter. Here is what we have for you:\n- Feature Story: [Brief headline]\n- Useful Tip: [Actionable tip]\n- What's Next: [Upcoming event or feature]\n\nRead the full updates here:\n[Read More Link]\n\nThank you for being part of our community.\n\nWarm regards,\n[Your Name]\n[Your Company]",
                'email_design' => 'marketing',
            ],
            'Customer Feedback Survey' => [
                'subject' => '{first_name}, got 2 minutes? We would love your feedback!',
                'content' => "Hi {first_name},\n\nCould you spare 2 minutes to share your thoughts on [Service/Product Name]? Your feedback helps shape what we improve next.\n\nTake the quick survey here:\n[Link to Survey]\n\nWe appreciate your time and support.\n\nWith gratitude,\n[Your Name]\n[Your Company]",
                'email_design' => 'plain',
            ],
            'Re-engagement / Follow-up' => [
                'subject' => 'Are you still looking to improve your [Goal/Industry topic]?',
                'content' => "Hi {first_name},\n\nIt's been a little while since we last spoke. Are you still looking for ways to improve your [Goal/Topic]?\n\nWe have helped companies like yours achieve [specific outcome], and I would love to see if we can help you too.\n\nBook a quick call here:\n[Link to Calendar]\n\nBest regards,\n[Your Name]\n[Your Company]",
                'email_design' => 'plain',
            ],
        ];

        foreach ($defaults as $name => $template) {
            if (isset($shared[$name])) {
                continue;
            }
            $shared[$name] = [
                'subject' => $template['subject'],
                'content' => $template['content'],
                'email_design' => $template['email_design'],
                'custom_html' => '',
                'audience' => 'both',
                'origin' => 'campaign_default',
            ];
        }

        $helpers_class::save_email_templates($shared);
    }
}

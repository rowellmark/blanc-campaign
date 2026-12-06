<?php
namespace BuildForUserLeadsCampaign;

if (!defined('ABSPATH')) {
    exit;
}

class Helpers {
    public static function newsletter_table_name() {
        global $wpdb;
        return $wpdb->prefix . 'blanc_newsletters';
    }

    public static function templates_table_name() {
        global $wpdb;
        return $wpdb->prefix . 'blanc_campaign_templates';
    }
}

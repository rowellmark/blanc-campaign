<?php
namespace BuildForUserLeadsCampaign\Admin;

use BuildForUserLeadsCampaign\Helpers;
use BuildForUserLeadsCampaign\Services\NewsletterService;

if (!defined('ABSPATH')) {
    exit;
}

class Handlers {

    public static function save_email_settings() {
        check_ajax_referer('blanc_leads_campaign_save_email_settings', '_wpnonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => esc_html__('Unauthorized access.', 'blanc-leads-campaign')]);
        }

        if (!class_exists('\BuildForUserLeads\Services\EmailService') && !class_exists('\BlancLeads\Services\EmailService')) {
            wp_send_json_error(['message' => esc_html__('The base BuildForUser Leads email service is not available.', 'blanc-leads-campaign')]);
        }

        $email_service = class_exists('\BuildForUserLeads\Services\EmailService') ? '\BuildForUserLeads\Services\EmailService' : '\BlancLeads\Services\EmailService';
        $existing = $email_service::branding_settings();
        $branding_in = (array) ($_POST['branding'] ?? []);
        $branding_in = wp_unslash($branding_in);

        $branding = array_merge($existing, [
            'logo_url' => esc_url_raw($branding_in['logo_url'] ?? ''),
            'header_text' => sanitize_textarea_field($branding_in['header_text'] ?? ''),
            'footer_text' => sanitize_textarea_field($branding_in['footer_text'] ?? ''),
            'primary_color' => sanitize_hex_color($branding_in['primary_color'] ?? '#2C7A75') ?: '#2C7A75',
            'background_color' => sanitize_hex_color($branding_in['background_color'] ?? '#f3f4f6') ?: '#f3f4f6',
            'phone' => sanitize_text_field($branding_in['phone'] ?? ''),
            'website_url' => esc_url_raw($branding_in['website_url'] ?? ''),
        ]);

        update_option('blanc_leads_email_branding', $branding);

        wp_send_json_success([
            'message' => esc_html__('Campaign email settings saved.', 'blanc-leads-campaign'),
            'branding' => $email_service::branding_settings(),
        ]);
    }

    public static function get_recipients_count() {
        check_ajax_referer('blanc_leads_count_recipients', '_wpnonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => esc_html__('Unauthorized access.', 'blanc-leads-campaign')]);
        }

        $status = sanitize_text_field($_POST['lead_status'] ?? '');
        $stage = sanitize_text_field($_POST['nurture_stage'] ?? '');

        $recipients = NewsletterService::get_recipients($status, $stage);
        
        wp_send_json_success([
            'count' => count($recipients)
        ]);
    }

    public static function create_blast() {
        check_ajax_referer('blanc_leads_create_blast', '_wpnonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => esc_html__('Unauthorized access.', 'blanc-leads-campaign')]);
        }

        $subject = sanitize_text_field($_POST['subject'] ?? '');
        $message = wp_kses_post($_POST['message'] ?? '');
        $status = sanitize_text_field($_POST['lead_status'] ?? '');
        $stage = sanitize_text_field($_POST['nurture_stage'] ?? '');
        $email_design = sanitize_text_field($_POST['email_design'] ?? 'default');
        $custom_html = isset($_POST['custom_html']) ? wp_unslash($_POST['custom_html']) : '';

        $email_service = class_exists('\BuildForUserLeads\Services\EmailService') ? '\BuildForUserLeads\Services\EmailService' : (class_exists('\BlancLeads\Services\EmailService') ? '\BlancLeads\Services\EmailService' : '');
        if ($email_design === 'custom_html' && $email_service) {
            $custom_html = $email_service::normalize_custom_html($custom_html);
            $custom_html_error = $email_service::custom_html_validation_error($custom_html);
            if ($custom_html_error) {
                wp_send_json_error(['message' => $custom_html_error]);
            }
        } else {
            $custom_html = '';
        }

        if (empty($subject) || empty($message)) {
            wp_send_json_error(['message' => esc_html__('Subject and message body cannot be empty.', 'blanc-leads-campaign')]);
        }

        $recipients = NewsletterService::get_recipients($status, $stage);
        $total = count($recipients);

        if ($total === 0) {
            wp_send_json_error(['message' => esc_html__('No matched recipients found for the selected filters.', 'blanc-leads-campaign')]);
        }

        global $wpdb;
        $table = Helpers::newsletter_table_name();

        $inserted = $wpdb->insert($table, [
            'subject' => $subject,
            'message' => $message,
            'email_design' => $email_design,
            'custom_html' => $custom_html,
            'sent_by' => get_current_user_id(),
            'status' => 'sending',
            'total_recipients' => $total,
            'sent_count' => 0,
            'failed_count' => 0,
            'created_at' => current_time('mysql'),
            'completed_at' => null,
        ]);

        if (!$inserted) {
            wp_send_json_error(['message' => esc_html__('Failed to initialize the email campaign record in the database.', 'blanc-leads-campaign')]);
        }

        $blast_id = $wpdb->insert_id;

        // Simplify recipients to pass to frontend for chunking
        $queue = [];
        foreach ($recipients as $r) {
            $queue[] = [
                'id' => $r['id'],
                'email' => $r['email'],
                'name' => $r['name'],
            ];
        }

        wp_send_json_success([
            'blast_id' => $blast_id,
            'total' => $total,
            'queue' => $queue,
            'message' => esc_html__('Email campaign initialized successfully. Ready to send.', 'blanc-leads-campaign'),
        ]);
    }

    public static function send_blast_batch() {
        check_ajax_referer('blanc_leads_send_blast', '_wpnonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => esc_html__('Unauthorized access.', 'blanc-leads-campaign')]);
        }

        $blast_id = absint($_POST['blast_id'] ?? 0);
        $recipient_ids = array_map('absint', (array) ($_POST['recipient_ids'] ?? []));

        if (!$blast_id || empty($recipient_ids)) {
            wp_send_json_error(['message' => esc_html__('Invalid batch request parameters.', 'blanc-leads-campaign')]);
        }

        global $wpdb;
        $table = Helpers::newsletter_table_name();
        $blast = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $blast_id));

        if (!$blast) {
            wp_send_json_error(['message' => esc_html__('Email campaign record not found.', 'blanc-leads-campaign')]);
        }

        $helpers_class = class_exists('\BuildForUserLeads\Helpers') ? '\BuildForUserLeads\Helpers' : '\BlancLeads\Helpers';
        $leads_table = $helpers_class::table_name();
        $batch_sent = 0;
        $batch_failed = 0;
        $results = [];

        foreach ($recipient_ids as $lead_id) {
            $lead = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$leads_table} WHERE id = %d", $lead_id));
            if (!$lead) {
                $batch_failed++;
                $results[] = [
                    'id' => $lead_id,
                    'success' => false,
                    'error' => esc_html__('Lead record not found.', 'blanc-leads-campaign')
                ];
                continue;
            }

            $fields = json_decode($lead->fields ?: '[]', true) ?: [];
            $email = $helpers_class::extract_email($fields);

            if (!$email || !is_email($email)) {
                $batch_failed++;
                $results[] = [
                    'id' => $lead_id,
                    'email' => $email ?: 'N/A',
                    'success' => false,
                    'error' => esc_html__('No valid email address recorded.', 'blanc-leads-campaign')
                ];
                continue;
            }

            $lead_data = [
                'id' => $lead->id,
                'email' => $email,
                'name' => $helpers_class::extract_name($fields) ?: ('Lead #' . $lead->id),
                'lead' => $lead,
                'fields' => $fields
            ];

            // Send branded email
            $outcome = NewsletterService::send_blast_email($blast_id, $lead_data, $blast->subject, $blast->message, $blast->email_design, $blast->custom_html);

            if ($outcome['success']) {
                $batch_sent++;
                $results[] = [
                    'id' => $lead_id,
                    'email' => $email,
                    'name' => $lead_data['name'],
                    'success' => true
                ];
            } else {
                $batch_failed++;
                $results[] = [
                    'id' => $lead_id,
                    'email' => $email,
                    'name' => $lead_data['name'],
                    'success' => false,
                    'error' => $outcome['error']
                ];
            }
        }

        // Update database tallies
        $new_sent = intval($blast->sent_count) + $batch_sent;
        $new_failed = intval($blast->failed_count) + $batch_failed;
        $is_done = ($new_sent + $new_failed) >= intval($blast->total_recipients);
        
        $update_data = [
            'sent_count' => $new_sent,
            'failed_count' => $new_failed,
        ];
        
        if ($is_done) {
            $update_data['status'] = 'completed';
            $update_data['completed_at'] = current_time('mysql');
        }

        $wpdb->update($table, $update_data, ['id' => $blast_id], ['%d', '%d', '%s', '%s'], ['%d']);

        wp_send_json_success([
            'blast_id' => $blast_id,
            'batch_sent' => $batch_sent,
            'batch_failed' => $batch_failed,
            'total_sent' => $new_sent,
            'total_failed' => $new_failed,
            'is_completed' => $is_done,
            'results' => $results
        ]);
    }

    public static function ai_draft_newsletter() {
        check_ajax_referer('blanc_leads_ai_draft', '_wpnonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => esc_html__('Unauthorized access.', 'blanc-leads-campaign')]);
        }

        $ai_service = class_exists('\BuildForUserLeads\Services\AIService') ? '\BuildForUserLeads\Services\AIService' : (class_exists('\BlancLeads\Services\AIService') ? '\BlancLeads\Services\AIService' : '');
        if (!$ai_service || !$ai_service::has_key()) {
            wp_send_json_error(['message' => esc_html__('AI Service is not configured or disabled in core settings.', 'blanc-leads-campaign')]);
        }

        $topic = sanitize_text_field($_POST['topic'] ?? '');
        $status = sanitize_text_field($_POST['lead_status'] ?? '');
        $stage = sanitize_text_field($_POST['nurture_stage'] ?? '');

        if (empty($topic)) {
            wp_send_json_error(['message' => esc_html__('Topic description is required for AI generation.', 'blanc-leads-campaign')]);
        }

        $helpers_class = class_exists('\BuildForUserLeads\Helpers') ? '\BuildForUserLeads\Helpers' : '\BlancLeads\Helpers';
        $audience = esc_html__('your leads', 'blanc-leads-campaign');
        if ($status || $stage) {
            $status_label = $status ? $helpers_class::label_for_status($status) : '';
            $stage_label = $stage ? $helpers_class::label_for_stage($stage) : '';
            $audience = trim($status_label . ' ' . $stage_label) . ' leads';
        }

        $system_prompt = "You are an expert marketing strategist and premium copywriter. 
Write a professional, high-converting email newsletter.
Provide a clear, engaging subject line at the very beginning starting with 'Subject: [Subject Line]'.
Follow it with a blank line, then the newsletter body.
Personalize the content using the placeholder {first_name} for the recipient's first name, and {name} for their full name where appropriate.
Do not use markdown in the output, format it as plain text with standard paragraphs.";

        $user_prompt = sprintf(
            "Draft a newsletter to %s on the following topic:\n\n\"%s\"\n\nMake sure the copy is persuasive and matches our business profile.",
            $audience,
            $topic
        );

        $result = $ai_service::chat($system_prompt, $user_prompt, 800);

        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }

        wp_send_json_success([
            'draft' => trim($result)
        ]);
    }

    public static function delete_blast() {
        check_ajax_referer('blanc_leads_delete_blast', '_wpnonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => esc_html__('Unauthorized access.', 'blanc-leads-campaign')]);
        }

        $blast_id = absint($_POST['blast_id'] ?? 0);
        if (!$blast_id) {
            wp_send_json_error(['message' => esc_html__('Invalid campaign ID.', 'blanc-leads-campaign')]);
        }

        global $wpdb;
        $table = Helpers::newsletter_table_name();
        $deleted = $wpdb->delete($table, ['id' => $blast_id], ['%d']);

        if (!$deleted) {
            wp_send_json_error(['message' => esc_html__('Failed to delete the record from the database.', 'blanc-leads-campaign')]);
        }

        wp_send_json_success([
            'message' => esc_html__('Email campaign record deleted successfully.', 'blanc-leads-campaign')
        ]);
    }

    public static function get_templates() {
        check_ajax_referer('blanc_leads_get_templates', '_wpnonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => esc_html__('Unauthorized access.', 'blanc-leads-campaign')]);
        }

        if (!class_exists('\BuildForUserLeads\Helpers') && !class_exists('\BlancLeads\Helpers')) {
            wp_send_json_error(['message' => esc_html__('The base BuildForUser Leads plugin is not available.', 'blanc-leads-campaign')]);
        }

        $helpers_class = class_exists('\BuildForUserLeads\Helpers') ? '\BuildForUserLeads\Helpers' : '\BlancLeads\Helpers';
        $templates = [];
        foreach ($helpers_class::email_templates('campaigns') as $name => $template) {
            $payload = $helpers_class::template_payload($name, $template, $name);
            if ($payload) {
                $templates[] = $payload;
            }
        }

        wp_send_json_success([
            'pre_designed' => [],
            'custom' => $templates,
            'templates' => $templates,
        ]);
    }

    public static function save_template() {
        check_ajax_referer('blanc_leads_save_template', '_wpnonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => esc_html__('Unauthorized access.', 'blanc-leads-campaign')]);
        }

        $name = sanitize_text_field($_POST['name'] ?? '');
        $subject = sanitize_text_field($_POST['subject'] ?? '');
        $content = wp_kses_post($_POST['content'] ?? '');
        $email_design = sanitize_text_field($_POST['email_design'] ?? 'default');
        $custom_html = isset($_POST['custom_html']) ? wp_unslash($_POST['custom_html']) : '';

        $email_service = class_exists('\BuildForUserLeads\Services\EmailService') ? '\BuildForUserLeads\Services\EmailService' : (class_exists('\BlancLeads\Services\EmailService') ? '\BlancLeads\Services\EmailService' : '');
        if ($email_design === 'custom_html' && $email_service) {
            $custom_html = $email_service::normalize_custom_html($custom_html);
            $custom_html_error = $email_service::custom_html_validation_error($custom_html);
            if ($custom_html_error) {
                wp_send_json_error(['message' => $custom_html_error]);
            }
        } else {
            $custom_html = '';
        }

        if (empty($name) || empty($subject) || empty($content)) {
            wp_send_json_error(['message' => esc_html__('Template name, subject, and content are required.', 'blanc-leads-campaign')]);
        }

        if (!class_exists('\BuildForUserLeads\Helpers') && !class_exists('\BlancLeads\Helpers')) {
            wp_send_json_error(['message' => esc_html__('The base BuildForUser Leads plugin is not available.', 'blanc-leads-campaign')]);
        }

        $helpers_class = class_exists('\BuildForUserLeads\Helpers') ? '\BuildForUserLeads\Helpers' : '\BlancLeads\Helpers';
        $templates = $helpers_class::email_templates();
        $template_name = $helpers_class::unique_template_name($name, $templates);
        $templates[$template_name] = [
            'subject' => $subject,
            'content' => $content,
            'email_design' => $email_design,
            'custom_html' => $custom_html,
            'audience' => 'both',
            'origin' => 'custom',
        ];
        $helpers_class::save_email_templates($templates);

        wp_send_json_success([
            'message' => esc_html__('Template saved successfully.', 'blanc-leads-campaign'),
            'template' => [
                'id' => esc_html($template_name),
                'name' => esc_html($template_name),
                'subject' => esc_html($subject),
                'content' => esc_textarea($content),
                'email_design' => esc_attr($email_design),
                'custom_html' => esc_textarea($custom_html),
                'created_at' => date_i18n(get_option('date_format') . ' ' . get_option('time_format'), time()),
                'icon' => '📄'
            ]
        ]);
    }

    public static function delete_template() {
        check_ajax_referer('blanc_leads_delete_template', '_wpnonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => esc_html__('Unauthorized access.', 'blanc-leads-campaign')]);
        }

        $template_id = sanitize_text_field(wp_unslash($_POST['template_id'] ?? ''));
        if ($template_id === '') {
            wp_send_json_error(['message' => esc_html__('Invalid template ID.', 'blanc-leads-campaign')]);
        }

        if (!class_exists('\BuildForUserLeads\Helpers') && !class_exists('\BlancLeads\Helpers')) {
            wp_send_json_error(['message' => esc_html__('The base BuildForUser Leads plugin is not available.', 'blanc-leads-campaign')]);
        }

        $helpers_class = class_exists('\BuildForUserLeads\Helpers') ? '\BuildForUserLeads\Helpers' : '\BlancLeads\Helpers';
        $templates = $helpers_class::email_templates();
        if (!isset($templates[$template_id])) {
            wp_send_json_error(['message' => esc_html__('Template not found in shared email settings.', 'blanc-leads-campaign')]);
        }

        unset($templates[$template_id]);
        $helpers_class::save_email_templates($templates);

        wp_send_json_success([
            'message' => esc_html__('Template deleted successfully.', 'blanc-leads-campaign')
        ]);
    }
}

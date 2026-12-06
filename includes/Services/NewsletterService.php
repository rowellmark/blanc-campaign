<?php
namespace BuildForUserLeadsCampaign\Services;

if (!defined('ABSPATH')) {
    exit;
}

class NewsletterService {
    
    public static function get_recipients($status = '', $stage = '') {
        global $wpdb;
        $table = \BuildForUserLeads\Helpers::table_name();
        
        $where = ['1=1'];
        $params = [];
        
        if ($status) {
            $where[] = 'lead_status = %s';
            $params[] = $status;
        }
        if ($stage) {
            $where[] = 'nurture_stage = %s';
            $params[] = $stage;
        }
        
        $where_sql = implode(' AND ', $where);
        $sql = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY created_at DESC";
        
        if ($params) {
            $leads = $wpdb->get_results($wpdb->prepare($sql, $params));
        } else {
            $leads = $wpdb->get_results($sql);
        }
        
        $recipients = [];
        if (!empty($leads)) {
            foreach ($leads as $lead) {
                $fields = json_decode($lead->fields ?: '[]', true) ?: [];
                $email = \BuildForUserLeads\Helpers::extract_email($fields);
                if ($email && is_email($email)) {
                    $recipients[] = [
                        'id' => intval($lead->id),
                        'email' => sanitize_email($email),
                        'name' => \BuildForUserLeads\Helpers::extract_name($fields) ?: ('Lead #' . $lead->id),
                        'lead' => $lead,
                        'fields' => $fields
                    ];
                }
            }
        }
        return $recipients;
    }

    public static function send_blast_email($blast_id, $lead_data, $subject_template, $body_template, $email_design = 'default', $custom_html = '') {
        global $wpdb;
        
        $lead = $lead_data['lead'];
        $fields = $lead_data['fields'];
        $to_email = $lead_data['email'];
        
        // Replace placeholders
        $subject = \BuildForUserLeads\Helpers::template_replace($subject_template, $lead, $fields);
        $message = \BuildForUserLeads\Helpers::template_replace($body_template, $lead, $fields);
        
        // Wrap email with selected HTML layout design
        $html_body = self::render_campaign_html($email_design, $subject, $message, $lead, $fields, $custom_html);
        
        // Construct standard WordPress email headers
        $headers = [
            'Content-Type: text/html; charset=UTF-8',
        ];
        
        // Clear any previous mailing errors
        $email_service = class_exists('\BuildForUserLeads\Services\EmailService') ? '\BuildForUserLeads\Services\EmailService' : '\BlancLeads\Services\EmailService';
        $email_service::clear_last_error();
        
        // Execute dispatch
        $sent = wp_mail($to_email, $subject, $html_body, $headers);
        $status = $sent ? 'sent' : 'failed';
        $error_msg = $sent ? '' : $email_service::get_last_error();
        if (!$sent && empty($error_msg)) {
            $error_msg = esc_html__('Unknown wp_mail failure.', 'blanc-leads-campaign');
        }
        
        // Insert into core email log table
        $email_table = \BuildForUserLeads\Helpers::email_table_name();
        $wpdb->insert($email_table, [
            'lead_id' => $lead->id,
            'sent_by' => get_current_user_id(),
            'to_email' => $to_email,
            'subject' => $subject,
            'message' => $message,
            'headers' => implode("\r\n", $headers),
            'status' => $status,
            'error_message' => $error_msg,
            'created_at' => current_time('mysql'),
        ]);
        
        // Add activity entry on the lead CRM timeline
        $activity_note = ($status === 'failed') 
            ? sprintf(esc_html__('Campaign email failed: %s (Error: %s)', 'blanc-leads-campaign'), $subject, $error_msg)
            : sprintf(esc_html__('Campaign email sent: %s', 'blanc-leads-campaign'), $subject);
            
        \BuildForUserLeads\Helpers::add_activity($lead->id, $activity_note, 'email_notification');
        
        return [
            'success' => $sent,
            'error' => $error_msg
        ];
    }

    public static function render_campaign_html($design, $subject, $message, $lead = null, $fields = [], $custom_html = '') {
        $email_service = class_exists('\BuildForUserLeads\Services\EmailService') ? '\BuildForUserLeads\Services\EmailService' : (class_exists('\BlancLeads\Services\EmailService') ? '\BlancLeads\Services\EmailService' : '');
        if ($email_service) {
            return $email_service::branded_email_html($subject, $message, $lead, $fields, $design, $custom_html);
        }
        
        // Fallback layout rendering if core EmailService is unavailable
        $body_html = wpautop($message);
        return '<div style="background:#ffffff;padding:20px;font-family:sans-serif;">' . $body_html . '</div>';
    }
}

<?php
namespace BuildForUserLeadsCampaign\Admin;

use BuildForUserLeadsCampaign\Helpers;
use BuildForUserLeadsCampaign\Services\NewsletterService;

if (!defined('ABSPATH')) {
    exit;
}

class AppRESTController {
    public function __construct() {
        add_action('rest_api_init', [$this, 'register_routes']);
    }

    public function register_routes() {
        $ns = 'blanc-leads-campaign/v1';

        register_rest_route($ns, '/app/blasts', [
            'methods'             => 'GET',
            'callback'            => [$this, 'get_blasts'],
            'permission_callback' => [$this, 'check_auth'],
        ]);

        register_rest_route($ns, '/app/blasts', [
            'methods'             => 'POST',
            'callback'            => [$this, 'create_blast'],
            'permission_callback' => [$this, 'check_auth'],
        ]);

        register_rest_route($ns, '/app/blasts/(?P<id>\d+)/send', [
            'methods'             => 'POST',
            'callback'            => [$this, 'send_blast_batch'],
            'permission_callback' => [$this, 'check_auth'],
        ]);
    }

    public function check_auth(\WP_REST_Request $request): bool {
        if (class_exists('BuildForUser\Chatbot\Endpoint\AppEndpoint')) {
            return \BuildForUser\Chatbot\Endpoint\AppEndpoint::token_auth($request);
        }
        if (class_exists('Blanc\Chatbot\Endpoint\AppEndpoint')) {
            return \Blanc\Chatbot\Endpoint\AppEndpoint::token_auth($request);
        }
        return current_user_can('manage_options');
    }

    public function get_blasts(\WP_REST_Request $request) {
        global $wpdb;
        $table = Helpers::newsletter_table_name();
        
        $paged = max(1, intval($request->get_param('paged') ?: 1));
        $per_page = max(1, min(100, intval($request->get_param('per_page') ?: 10)));
        $offset = ($paged - 1) * $per_page;

        $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT %d OFFSET %d",
            $per_page,
            $offset
        ));

        $blasts = [];
        foreach ($rows as $row) {
            $blasts[] = [
                'id' => intval($row->id),
                'subject' => $row->subject,
                'message' => $row->message,
                'sent_by' => intval($row->sent_by),
                'status' => $row->status,
                'total_recipients' => intval($row->total_recipients),
                'sent_count' => intval($row->sent_count),
                'failed_count' => intval($row->failed_count),
                'created_at' => $row->created_at,
                'completed_at' => $row->completed_at
            ];
        }

        return rest_ensure_response([
            'blasts' => $blasts,
            'total' => $total,
            'pages' => ceil($total / $per_page),
            'page' => $paged
        ]);
    }

    public function create_blast(\WP_REST_Request $request) {
        $body = $request->get_json_params();
        $subject = sanitize_text_field($body['subject'] ?? '');
        $message = wp_kses_post($body['message'] ?? '');
        $status = sanitize_text_field($body['lead_status'] ?? '');
        $stage = sanitize_text_field($body['nurture_stage'] ?? '');

        if (empty($subject) || empty($message)) {
            return new \WP_Error('missing_params', 'Subject and message body are required.', ['status' => 400]);
        }

        if (!class_exists('BuildForUserLeadsCampaign\Services\NewsletterService')) {
            return new \WP_Error('missing_service', 'Newsletter service not found.', ['status' => 500]);
        }

        $recipients = NewsletterService::get_recipients($status, $stage);
        $total = count($recipients);

        if ($total === 0) {
            return new \WP_Error('no_recipients', 'No matched recipients found for the selected filters.', ['status' => 400]);
        }

        global $wpdb;
        $table = Helpers::newsletter_table_name();

        $inserted = $wpdb->insert($table, [
            'subject' => $subject,
            'message' => $message,
            'sent_by' => get_current_user_id(),
            'status' => 'sending',
            'total_recipients' => $total,
            'sent_count' => 0,
            'failed_count' => 0,
            'created_at' => current_time('mysql'),
            'completed_at' => null,
        ]);

        if (!$inserted) {
            return new \WP_Error('insert_failed', 'Failed to initialize the email blast in database.', ['status' => 500]);
        }

        $blast_id = $wpdb->insert_id;

        $queue = [];
        foreach ($recipients as $r) {
            $queue[] = [
                'id' => intval($r['id']),
                'email' => $r['email'],
                'name' => $r['name'],
            ];
        }

        return rest_ensure_response([
            'blast_id' => $blast_id,
            'total' => $total,
            'queue' => $queue,
            'message' => 'Email blast initialized successfully.'
        ]);
    }

    public function send_blast_batch(\WP_REST_Request $request) {
        $blast_id = absint($request->get_param('id'));
        $body = $request->get_json_params();
        $recipient_ids = array_map('absint', (array) ($body['recipient_ids'] ?? []));

        if (!$blast_id || empty($recipient_ids)) {
            return new \WP_Error('invalid_params', 'Invalid parameters.', ['status' => 400]);
        }

        global $wpdb;
        $table = Helpers::newsletter_table_name();
        $blast = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $blast_id));

        if (!$blast) {
            return new \WP_Error('blast_not_found', 'Email blast record not found.', ['status' => 404]);
        }

        if (!class_exists('BuildForUserLeads\Helpers') && !class_exists('BlancLeads\Helpers')) {
            return new \WP_Error('missing_crm', 'Core CRM not available.', ['status' => 500]);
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
                    'error' => 'Lead record not found.'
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
                    'error' => 'No valid email address recorded.'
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

            $outcome = NewsletterService::send_blast_email($blast_id, $lead_data, $blast->subject, $blast->message);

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

        $wpdb->update($table, $update_data, ['id' => $blast_id]);

        return rest_ensure_response([
            'blast_id' => $blast_id,
            'batch_sent' => $batch_sent,
            'batch_failed' => $batch_failed,
            'total_sent' => $new_sent,
            'total_failed' => $new_failed,
            'is_completed' => $is_done,
            'results' => $results
        ]);
    }
}

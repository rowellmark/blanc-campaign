<?php
namespace BuildForUserLeadsCampaign\Admin;

use BuildForUserLeadsCampaign\Helpers;

if (!defined('ABSPATH')) {
    exit;
}

class Pages {

    public static function render_newsletter_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'blanc-leads-campaign'));
        }

        global $wpdb;
        $table = Helpers::newsletter_table_name();
        
        // Fetch past blasts
        $blasts = $wpdb->get_results("SELECT * FROM {$table} ORDER BY created_at DESC LIMIT 100");

        // Fetch statuses and stages from base plugin
        $helpers_class = class_exists('\BuildForUserLeads\Helpers') ? '\BuildForUserLeads\Helpers' : '\BlancLeads\Helpers';
        $statuses = $helpers_class::statuses(true); // Include 'All' option
        $stages = $helpers_class::stages(true);     // Include 'All' option
        
        $ai_service_class = class_exists('\BuildForUserLeads\Services\AIService') ? '\BuildForUserLeads\Services\AIService' : (class_exists('\BlancLeads\Services\AIService') ? '\BlancLeads\Services\AIService' : '');
        $ai_configured = $ai_service_class && $ai_service_class::has_key();

        $shared_templates = $helpers_class ? $helpers_class::email_templates('campaigns') : [];
        $email_service_class = class_exists('\BuildForUserLeads\Services\EmailService') ? '\BuildForUserLeads\Services\EmailService' : (class_exists('\BlancLeads\Services\EmailService') ? '\BlancLeads\Services\EmailService' : '');
        $branding = $email_service_class ? $email_service_class::branding_settings() : [];
        ?>
        <div class="wrap bl-wrap">
            <!-- Hero Header -->
            <div class="bl-hero">
                <div>
                    <h1>Campaigns &amp; Newsletters</h1>
                    <p>Dispatch branded broadcasts, promotional offers, and newsletter updates to targeted segments of your leads.</p>
                </div>
            </div>

            <!-- Tabs Navigation -->
            <div class="bl-tabs">
                <a href="#compose" class="bl-nav-tab is-active" data-target="#bl-tab-compose">Compose Campaign</a>
                <a href="#history" class="bl-nav-tab" data-target="#bl-tab-history">Campaign History</a>
                <a href="#mobile" class="bl-nav-tab" data-target="#bl-tab-mobile">Mobile Connection</a>
            </div>

            <!-- TAB 1: COMPOSE -->
            <div id="bl-tab-compose" class="bl-tab-content is-active">
                <div class="bl-detail-grid">
                    <!-- Left: Email Editor Form -->
                    <div>
                        <div class="bl-panel" style="margin:0;">
                                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:16px;">
                                    <h2 style="margin:0;">Draft Newsletter</h2>
                                </div>

                                <!-- Dynamic Template Showcase Row -->
                                <div class="bl-templates-showcase-container" style="margin-bottom:20px; border-bottom:1px solid rgba(20,36,43,0.06); padding-bottom:16px;">
                                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                                        <label style="display:block; margin:0; font-family:'Outfit',sans-serif; font-size:13px; font-weight:700; color:#102a31;"><strong>Shared email templates</strong></label>
                                        <button type="button" id="bl-save-current-template-btn" class="button button-small" style="border-radius:8px; display:inline-flex; align-items:center; gap:4px; font-weight:600; font-size:11px; min-height:30px;">
                                            💾 Save As Template
                                        </button>
                                        <a class="button button-small" href="<?php echo esc_url(admin_url('admin.php?page=blanc-leads-templates')); ?>" style="border-radius:8px; display:inline-flex; align-items:center; gap:4px; font-weight:600; font-size:11px; min-height:30px;">
                                            Manage Email Settings
                                        </a>
                                    </div>
                                    <div class="bl-visual-templates-grid" id="bl-campaign-templates-carousel" style="display:flex; gap:12px; overflow-x:auto; padding-bottom:10px;">
                                        <?php if (!empty($shared_templates)) : ?>
                                            <?php foreach ($shared_templates as $template_name => $tmpl) : ?>
                                                <div class="bl-visual-template-card bl-campaign-template-card" 
                                                     data-id="<?php echo esc_attr($template_name); ?>"
                                                     data-subject="<?php echo esc_attr($tmpl['subject']); ?>" 
                                                     data-body="<?php echo esc_attr($tmpl['content']); ?>"
                                                     data-design="<?php echo esc_attr($tmpl['email_design'] ?: 'default'); ?>"
                                                     data-custom-html="<?php echo esc_attr($tmpl['custom_html'] ?: ''); ?>"
                                                     style="flex:0 0 140px; border:1px solid rgba(44, 122, 117, 0.12); border-radius:12px; padding:12px; background:#fff; cursor:pointer; text-align:center; transition:all 0.2s; box-shadow:0 2px 4px rgba(0,0,0,0.02); position:relative;">
                                                    <span class="bl-tmpl-delete-btn" data-id="<?php echo esc_attr($template_name); ?>" style="position:absolute; top:4px; right:6px; font-size:14px; color:#ef4444; cursor:pointer; font-weight:bold; display:none;">&times;</span>
                                                    <span style="font-size:22px; display:block; margin-bottom:4px;">📄</span>
                                                    <strong style="font-size:11px; display:block; color:#1e293b; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?php echo esc_html($template_name); ?></strong>
                                                    <span style="font-size:8px; color:#475569; font-weight:700; text-transform:uppercase; display:block; margin-top:4px;"><?php echo esc_html($tmpl['email_design'] ?: 'default'); ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php else : ?>
                                            <div class="bl-empty" style="padding:12px;">No shared templates found. Open Email Settings to add one.</div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <form id="bl-newsletter-compose-form" method="post">
                                    <!-- Visual Design Selector cards -->
                                    <div style="margin-bottom:20px;">
                                        <label style="display:block; margin-bottom:10px; font-family:'Outfit',sans-serif; font-size:13px; font-weight:700; color:#102a31;"><strong>Email Layout Design</strong></label>
                                        <div class="bl-design-selector-row" style="display:flex; gap:10px; flex-wrap:wrap;">
                                            <div class="bl-design-card is-active" data-design="default" style="width:105px; flex:0 0 105px; border:2px solid #2C7A75; border-radius:12px; padding:10px; background:#fff; cursor:pointer; transition:all 0.2s; text-align:center; box-shadow:0 4px 6px -1px rgba(0,0,0,0.02);">
                                                <div class="bl-design-card-preview" style="background:#f1f5f9; height:34px; border-radius:8px; margin-bottom:6px; font-size:9px; display:flex; align-items:center; justify-content:center; color:#64748b; font-weight:700; font-family:'Outfit',sans-serif; border-top:3px solid #2C7A75;">CRM Branded</div>
                                                <span style="font-size:10px; font-weight:700; color:#1e293b; display:block;">CRM Brand</span>
                                            </div>
                                            <div class="bl-design-card" data-design="minimalist" style="width:105px; flex:0 0 105px; border:2px solid rgba(44, 122, 117, 0.12); border-radius:12px; padding:10px; background:#fff; cursor:pointer; transition:all 0.2s; text-align:center; box-shadow:0 4px 6px -1px rgba(0,0,0,0.02);">
                                                <div class="bl-design-card-preview" style="background:#fff; height:34px; border-radius:8px; margin-bottom:6px; font-size:9px; display:flex; align-items:center; justify-content:center; color:#64748b; font-weight:700; font-family:'Outfit',sans-serif; border-bottom:1px solid #e2e8f0; border-top:1px solid #e2e8f0;">Minimalist</div>
                                                <span style="font-size:10px; font-weight:700; color:#64748b; display:block;">Minimalist</span>
                                            </div>
                                            <div class="bl-design-card" data-design="marketing" style="width:105px; flex:0 0 105px; border:2px solid rgba(44, 122, 117, 0.12); border-radius:12px; padding:10px; background:#fff; cursor:pointer; transition:all 0.2s; text-align:center; box-shadow:0 4px 6px -1px rgba(0,0,0,0.02);">
                                                <div class="bl-design-card-preview" style="background:linear-gradient(135deg, #2C7A75 0%, #102a31 100%); height:34px; border-radius:8px; margin-bottom:6px; font-size:9px; display:flex; align-items:center; justify-content:center; color:#fff; font-weight:700; font-family:'Outfit',sans-serif;">Marketing</div>
                                                <span style="font-size:10px; font-weight:700; color:#64748b; display:block;">Marketing</span>
                                            </div>
                                            <div class="bl-design-card" data-design="editorial" style="width:105px; flex:0 0 105px; border:2px solid rgba(44, 122, 117, 0.12); border-radius:12px; padding:10px; background:#fff; cursor:pointer; transition:all 0.2s; text-align:center; box-shadow:0 4px 6px -1px rgba(0,0,0,0.02);">
                                                <div class="bl-design-card-preview" style="background:#fcf8f2; height:34px; border-radius:8px; margin-bottom:6px; font-size:9px; display:flex; align-items:center; justify-content:center; color:#d88d5d; font-weight:700; font-family:'Outfit',sans-serif; border-left:3px solid #d88d5d;">Editorial</div>
                                                <span style="font-size:10px; font-weight:700; color:#64748b; display:block;">Editorial</span>
                                            </div>
                                            <div class="bl-design-card" data-design="plain" style="width:105px; flex:0 0 105px; border:2px solid rgba(44, 122, 117, 0.12); border-radius:12px; padding:10px; background:#fff; cursor:pointer; transition:all 0.2s; text-align:center; box-shadow:0 4px 6px -1px rgba(0,0,0,0.02);">
                                                <div class="bl-design-card-preview" style="background:#fff; border:1px dashed #cbd5e1; height:34px; border-radius:8px; margin-bottom:6px; font-size:9px; display:flex; align-items:center; justify-content:center; color:#94a3b8; font-weight:700; font-family:'Outfit',sans-serif;">Plain Text</div>
                                                <span style="font-size:10px; font-weight:700; color:#64748b; display:block;">Plain Text</span>
                                            </div>
                                            <div class="bl-design-card" data-design="custom_html" style="width:105px; flex:0 0 105px; border:2px solid rgba(44, 122, 117, 0.12); border-radius:12px; padding:10px; background:#fff; cursor:pointer; transition:all 0.2s; text-align:center; box-shadow:0 4px 6px -1px rgba(0,0,0,0.02);">
                                                <div class="bl-design-card-preview" style="background:#fff; border:1px dashed #cbd5e1; height:34px; border-radius:8px; margin-bottom:6px; font-size:9px; display:flex; align-items:center; justify-content:center; color:#2C7A75; font-weight:700; font-family:'Outfit',sans-serif;">💻 Custom HTML</div>
                                                <span style="font-size:10px; font-weight:700; color:#64748b; display:block;">Custom HTML</span>
                                            </div>
                                        </div>
                                        <input type="hidden" id="bl-blast-design" name="email_design" value="default">
                                    </div>

                                    <!-- Collapse-in custom html uploader panel -->
                                    <div id="bl-custom-html-uploader-panel" style="display:none; background:#fafbfe; border:1px solid rgba(44, 122, 117, 0.15); border-radius:12px; padding:16px; margin-bottom:20px;">
                                        <h4 style="margin:0 0 8px 0; font-size:12px; font-weight:700; color:#2C7A75; font-family:'Outfit',sans-serif;">💻 CUSTOM LAYOUT HTML</h4>
                                        <p class="bl-small" style="margin:0 0 12px 0; font-size:11px; color:#64748b;">Upload your own raw HTML layout (e.g. from Mailchimp). Insert the <code>{message}</code> placeholder tag where email body text should render.</p>
                                        
                                        <div class="bl-upload-dropzone" id="bl-campaign-dropzone" style="border:2px dashed rgba(44, 122, 117, 0.25); border-radius:8px; padding:14px; text-align:center; background:#fff; margin-bottom:12px; cursor:pointer; transition:all 0.2s;">
                                            <span style="font-size:20px; display:block; margin-bottom:4px;">📤</span>
                                            <strong style="font-size:11px; display:block; color:#1e293b;">Click or Drag to upload email layout (.html)</strong>
                                            <input type="file" id="bl-campaign-html-file-upload" accept=".html,.txt" style="display:none;">
                                        </div>
                                        
                                        <textarea id="bl-campaign-custom-html-code" name="custom_html" style="width:100%; height:160px; font-family:monospace; font-size:11px;" placeholder="&lt;html&gt;&lt;body&gt;... {message} ...&lt;/body&gt;&lt;/html&gt;"></textarea>
                                    </div>

                                    <p>
                                        <label><strong>Subject Line</strong></label>
                                        <input type="text" id="bl-blast-subject" name="subject" style="width:100%" placeholder="e.g., Exciting updates from our team!" required>
                                    </p>
                                    
                                    <p>
                                        <label><strong>Email Message Body</strong></label>
                                        <textarea id="bl-blast-message" name="message" style="width:100%; height:320px;" placeholder="Type your newsletter body here..." required></textarea>
                                    </p>

                                    <!-- Variables Insertion helper -->
                                    <div class="bl-variables-helper" style="margin: 16px 0; background: #fafbfe; border: 1px solid rgba(44, 122, 117, 0.15); border-radius: 12px; padding: 14px;">
                                        <span class="bl-small" style="font-weight:700; color: #2C7A75; display:block; margin-bottom:8px;">INSERT MERGE FIELDS:</span>
                                        <div class="bl-badge-container" style="display:flex; gap:8px; flex-wrap:wrap;">
                                            <button type="button" class="bl-var-badge button button-small" data-var="{first_name}">Recipient First Name</button>
                                            <button type="button" class="bl-var-badge button button-small" data-var="{name}">Recipient Full Name</button>
                                            <button type="button" class="bl-var-badge button button-small" data-var="{email}">Recipient Email</button>
                                            <button type="button" class="bl-var-badge button button-small" data-var="{form_name}">Source Form Name</button>
                                        </div>
                                        <span class="bl-small" style="display:block; margin-top:8px; font-size:11px; color:#64748b;">Click a badge to insert it at the cursor position. Standard email branding settings will wrap this plaintext.</span>
                                    </div>

                                    <p style="margin-top:24px;">
                                        <button type="submit" class="button button-primary button-hero" id="bl-start-blast-btn" style="background:#2C7A75; border-color:#2C7A75; width:100%; min-height:48px;">
                                            🚀 Start Campaign Blast
                                        </button>
                                    </p>
                                </form>
                            </div>
                        </div>

                    <!-- Right: Filters & AI Drawer -->
                    <div class="bl-sidebar">
                        <!-- Filters Panel -->
                        <div class="bl-panel">
                            <h2>Target Recipients</h2>
                            <p class="bl-small">Select status and pipeline stages to construct your target recipient segment.</p>
                            
                            <p>
                                <label><strong>Lead Status</strong></label>
                                <select id="bl-filter-status" name="lead_status" style="width:100%;">
                                    <?php foreach ($statuses as $key => $label) : ?>
                                        <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </p>

                            <p>
                                <label><strong>Kanban Stage</strong></label>
                                <select id="bl-filter-stage" name="nurture_stage" style="width:100%;">
                                    <?php foreach ($stages as $key => $label) : ?>
                                        <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </p>

                            <!-- Live Counter Display -->
                            <div class="bl-recipient-tally-box" style="margin-top:20px; padding:16px; background:#f0fdfa; border: 1px solid rgba(44, 122, 117, 0.15); border-radius: 16px; text-align:center;">
                                <span class="bl-small" style="font-weight:800; text-transform:uppercase; color:#0d9488; letter-spacing:0.05em;">Audience Size</span>
                                <strong id="bl-recipients-count-value" style="font-size:38px; display:block; color:#115e59; margin-top:4px;">0</strong>
                                <span class="bl-small" style="color:#0f766e;">leads with valid email addresses.</span>
                            </div>
                        </div>

                        <!-- Quick Email Settings Panel -->
                        <div class="bl-panel">
                            <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:10px; margin-bottom:12px;">
                                <div>
                                    <h2 style="margin:0;">Email Settings</h2>
                                    <p class="bl-small" style="margin:4px 0 0;">Adjust common campaign branding. Full template settings stay in Email Settings.</p>
                                </div>
                                <a class="button button-small" href="<?php echo esc_url(admin_url('admin.php?page=blanc-leads-templates')); ?>" style="white-space:nowrap;">Full Settings</a>
                            </div>
                            <form id="bl-campaign-email-settings-form">
                                <p>
                                    <label><strong>Header Logo URL</strong></label>
                                    <input type="url" id="bl-campaign-brand-logo" name="branding[logo_url]" value="<?php echo esc_attr($branding['logo_url'] ?? ''); ?>" style="width:100%;" placeholder="https://example.com/logo.png">
                                </p>
                                <p>
                                    <label><strong>Header Text</strong></label>
                                    <textarea id="bl-campaign-brand-header" name="branding[header_text]" style="width:100%; height:58px;"><?php echo esc_textarea($branding['header_text'] ?? ''); ?></textarea>
                                </p>
                                <p>
                                    <label><strong>Footer Text</strong></label>
                                    <textarea id="bl-campaign-brand-footer" name="branding[footer_text]" style="width:100%; height:58px;"><?php echo esc_textarea($branding['footer_text'] ?? ''); ?></textarea>
                                </p>
                                <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                                    <p style="margin-top:0;">
                                        <label><strong>Primary</strong></label>
                                        <input type="color" id="bl-campaign-brand-primary" name="branding[primary_color]" value="<?php echo esc_attr($branding['primary_color'] ?? '#2C7A75'); ?>" style="width:100%; min-height:34px;">
                                    </p>
                                    <p style="margin-top:0;">
                                        <label><strong>Background</strong></label>
                                        <input type="color" id="bl-campaign-brand-bg" name="branding[background_color]" value="<?php echo esc_attr($branding['background_color'] ?? '#f3f4f6'); ?>" style="width:100%; min-height:34px;">
                                    </p>
                                </div>
                                <p>
                                    <label><strong>Business Phone</strong></label>
                                    <input type="text" id="bl-campaign-brand-phone" name="branding[phone]" value="<?php echo esc_attr($branding['phone'] ?? ''); ?>" style="width:100%;" placeholder="+1 (800) 555-0199">
                                </p>
                                <p>
                                    <label><strong>Website URL</strong></label>
                                    <input type="url" id="bl-campaign-brand-website" name="branding[website_url]" value="<?php echo esc_attr($branding['website_url'] ?? ''); ?>" style="width:100%;" placeholder="https://example.com">
                                </p>
                                <div id="bl-campaign-email-settings-notice" class="notice" style="display:none; margin:0 0 12px; padding:8px 10px;"></div>
                                <p style="margin-bottom:0;">
                                    <button type="submit" class="button button-secondary" id="bl-save-campaign-email-settings" style="width:100%;">Save Email Settings</button>
                                </p>
                            </form>
                        </div>

                        <!-- Live Preview Column -->
                        <div class="bl-panel bl-preview-panel" style="position:sticky; top:40px; margin:0 0 20px 0; padding:20px; display:flex; flex-direction:column; max-height:600px; overflow:hidden; z-index:10;">
                            <h3 style="margin:0 0 12px 0; font-family:'Outfit', sans-serif;">Live Design Preview</h3>
                            <div style="flex-grow:1; background:#f1f5f9; border:1px solid #cbd5e1; border-radius:14px; overflow:hidden; display:flex; flex-direction:column;">
                                <div style="background:#e2e8f0; border-bottom:1px solid #cbd5e1; padding:8px 12px; display:flex; align-items:center; gap:6px; font-family:sans-serif; font-size:10px; color:#64748b; box-sizing:border-box;">
                                    <span style="display:inline-block; width:8px; height:8px; border-radius:50%; background:#ef4444; flex-shrink:0;"></span>
                                    <span style="display:inline-block; width:8px; height:8px; border-radius:50%; background:#f59e0b; flex-shrink:0;"></span>
                                    <span style="display:inline-block; width:8px; height:8px; border-radius:50%; background:#10b981; flex-shrink:0;"></span>
                                    <span style="margin-left:10px; font-family:monospace; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" id="bl-preview-browser-subject">Subject: (Exciting updates...)</span>
                                </div>
                                <div id="bl-campaign-preview-frame" style="flex-grow:1; background:#f8fafc; overflow-y:auto; padding:0; box-sizing:border-box; min-height:300px;">
                                    <!-- Real-time HTML rendered template preview goes here -->
                                </div>
                            </div>
                        </div>

                        <!-- AI Assistant Box -->
                        <div class="bl-panel bl-ai-panel">
                            <h2>AI Email Copywriter</h2>
                            <?php if (!$ai_configured) : ?>
                                <div class="bl-ai-setup-notice" style="padding:15px; border-radius:12px; background:#f8fafc; border:1px solid #cbd5e1; text-align:center;">
                                    <p class="bl-small" style="margin:0 0 10px 0;">AI copywriting is currently disabled. Connect a provider in AI Settings first.</p>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=blanc-leads-ai')); ?>" class="button button-small" style="background:#2C7A75; color:#fff; border-color:#2C7A75;">Configure AI</a>
                                </div>
                            <?php else : ?>
                                <p class="bl-small">Enter a short topic, context or offer, and the AI will draft the subject line and email copy for you.</p>
                                <p>
                                    <textarea id="bl-ai-topic-prompt" style="width:100%; height:90px;" placeholder="e.g., Summer sale announcement. 20% off all consultations if booked before Friday. Friendly but urgent tone."></textarea>
                                </p>
                                <p style="margin-bottom:0;">
                                    <button type="button" class="button button-secondary" id="bl-trigger-ai-draft-btn" style="width:100%; min-height:36px; display:flex; align-items:center; justify-content:center; gap:6px;">
                                        ✨ Generate AI Draft
                                    </button>
                                </p>
                            <?php endif; ?>
                        </div>

                        <!-- Mobile Connection Quick Panel -->
                        <?php if (get_option('blanc_leads_show_mobile_connect', '0') === '1') : ?>
                        <?php
                        $token = 'qrconn_' . bin2hex(random_bytes(16));
                        $user_id = get_current_user_id();
                        set_transient('blanc_qr_auth_' . $token, $user_id, 300); // 5 mins

                        $qr_payload = [
                            'site_url' => get_home_url(),
                            'auth_token' => $token,
                            'site_name' => get_bloginfo('name'),
                        ];
                        $qr_url = 'https://api.qrserver.com/v1/create-qr-code/?size=160x160&data=' . urlencode(json_encode($qr_payload));
                        ?>
                        <div class="bl-panel bl-mobile-connect-panel" style="position: relative; overflow: hidden; padding: 0; margin-top: 4px;">
                            <!-- Gradient header band -->
                            <div style="background: linear-gradient(135deg, #102a31 0%, #2C7A75 100%); padding: 16px 20px 14px; border-radius: 22px 22px 0 0; position: relative; overflow: hidden;">
                                <div style="position:absolute;top:-30px;right:-30px;width:100px;height:100px;border-radius:50%;background:radial-gradient(circle,rgba(255,255,255,0.07),transparent 70%);pointer-events:none;"></div>
                                <div style="display:flex; align-items:center; justify-content:space-between; gap:10px;">
                                    <div style="display:flex; align-items:center; gap:10px;">
                                        <div style="width:32px;height:32px;border-radius:9px;background:rgba(255,255,255,0.12);display:flex;align-items:center;justify-content:center;font-size:17px;">📱</div>
                                        <div>
                                            <h2 style="font-size: 13px; margin: 0; color: #fff; font-weight: 800; letter-spacing: -0.01em;">Connect Mobile App</h2>
                                            <p style="margin: 1px 0 0; font-size: 10px; color: rgba(255,255,255,0.6); line-height: 1.3;">BuildForUser CRM Companion</p>
                                        </div>
                                    </div>
                                    <!-- Live indicator -->
                                    <div style="display:flex;align-items:center;gap:5px;background:rgba(255,255,255,0.1);padding:3px 9px;border-radius:99px;">
                                        <span style="width:6px;height:6px;border-radius:50%;background:#4ade80;display:inline-block;animation:blMobilePulse 2s infinite;"></span>
                                        <span style="font-size:9px;color:rgba(255,255,255,0.8);font-weight:700;letter-spacing:0.03em;">LIVE</span>
                                    </div>
                                </div>
                            </div>
                            <!-- QR Code body -->
                            <div style="padding: 16px 20px;">
                                <p style="margin: 0 0 12px 0; font-size: 12px; line-height: 1.5; color: #475569;">Open the <strong style="color:#102a31;">BuildForUser CRM</strong> app, scan to sync leads &amp; campaigns.</p>
                                <div style="text-align: center; margin-bottom: 12px;">
                                    <div style="display: inline-block; background: #fff; padding: 12px; border-radius: 18px; border: 1px solid rgba(44, 122, 117, 0.12); box-shadow: 0 10px 30px rgba(44, 122, 117, 0.08);">
                                        <img src="<?php echo esc_url($qr_url); ?>" alt="Connection QR Code" style="width: 110px; height: 110px; display: block; border-radius: 8px;" />
                                    </div>
                                </div>
                                <!-- Step instructions -->
                                <div style="background:#f8fafc; border:1px solid rgba(44,122,117,0.1); border-radius:10px; padding:9px 12px; display:flex; flex-direction:column; gap:6px;">
                                    <div style="display:flex;align-items:center;gap:7px;font-size:11px;color:#475569;">
                                        <span style="width:18px;height:18px;border-radius:50%;background:linear-gradient(135deg,#2C7A75,#114a57);color:#fff;font-size:9px;font-weight:800;display:flex;align-items:center;justify-content:center;flex-shrink:0;">1</span>
                                        Download <strong style="color:#102a31;">BuildForUser CRM</strong> app
                                    </div>
                                    <div style="display:flex;align-items:center;gap:7px;font-size:11px;color:#475569;">
                                        <span style="width:18px;height:18px;border-radius:50%;background:linear-gradient(135deg,#2C7A75,#114a57);color:#fff;font-size:9px;font-weight:800;display:flex;align-items:center;justify-content:center;flex-shrink:0;">2</span>
                                        Tap <strong style="color:#102a31;">Scan to Connect</strong> &amp; point at QR
                                    </div>
                                </div>
                            </div>
                            <!-- Footer expiry -->
                            <div style="padding: 8px 20px 12px; border-top: 1px dashed rgba(44,122,117,0.12);">
                                <span style="font-size: 10px; color: #94a3b8; display: flex; align-items:center; gap:5px; justify-content:center;">🕒 Expires in 5 min &bull; Refresh to renew</span>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- TAB 2: HISTORY -->
            <div id="bl-tab-history" class="bl-tab-content" style="display:none;">
                <div class="bl-panel">
                    <h2>Past Campaigns</h2>
                    <p class="bl-small">History logs of sent newsletter campaigns. Re-sending is not supported, delete old records if you want to clean up logs.</p>
                    
                    <table class="wp-list-table widefat fixed striped table-view-list bl-leads-table" style="margin-top:16px;">
                        <thead>
                            <tr>
                                <th style="width:160px;">Date Started</th>
                                <th>Subject Line</th>
                                <th style="width:120px; text-align:center;">Recipients</th>
                                <th style="width:120px; text-align:center;">Sent</th>
                                <th style="width:120px; text-align:center;">Failed</th>
                                <th style="width:120px; text-align:center;">Success Rate</th>
                                <th style="width:120px; text-align:center;">Status</th>
                                <th style="width:100px; text-align:right;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($blasts)) : ?>
                                <tr>
                                    <td colspan="8" class="bl-empty">No email campaigns sent yet. Go to "Compose Campaign" to send your first newsletter campaign.</td>
                                </tr>
                            <?php else : ?>
                                <?php foreach ($blasts as $b) : 
                                    $success_rate = $b->total_recipients > 0 ? round(($b->sent_count / $b->total_recipients) * 100) : 0;
                                    $badge_class = 'bl-status-idle';
                                    if ($b->status === 'completed') {
                                        $badge_class = 'bl-status-success';
                                    } elseif ($b->status === 'sending') {
                                        $badge_class = 'bl-status-checking';
                                    } elseif ($b->status === 'failed') {
                                        $badge_class = 'bl-status-error';
                                    }
                                    ?>
                                    <tr id="bl-blast-row-<?php echo intval($b->id); ?>">
                                        <td><?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($b->created_at))); ?></td>
                                        <td>
                                            <strong><?php echo esc_html($b->subject); ?></strong>
                                            <details style="margin-top:6px; font-size:12px; color:#475569;">
                                                <summary style="cursor:pointer; font-weight:700; color:#2C7A75;">Show Email Content</summary>
                                                <div style="background:#f8fafc; padding:10px; border:1px solid #e2e8f0; border-radius:8px; margin-top:4px; white-space:pre-wrap; max-height:200px; overflow-y:auto;"><?php echo esc_html($b->message); ?></div>
                                            </details>
                                        </td>
                                        <td style="text-align:center;"><strong><?php echo intval($b->total_recipients); ?></strong></td>
                                        <td style="text-align:center; color:#059669;"><strong><?php echo intval($b->sent_count); ?></strong></td>
                                        <td style="text-align:center; color:#dc2626;"><strong><?php echo intval($b->failed_count); ?></strong></td>
                                        <td style="text-align:center;">
                                            <div style="display:flex; align-items:center; justify-content:center; gap:6px;">
                                                <div style="width:50px; height:6px; background:#cbd5e1; border-radius:3px; overflow:hidden;">
                                                    <div style="width:<?php echo intval($success_rate); ?>%; height:100%; background:#2C7A75;"></div>
                                                </div>
                                                <span class="bl-small"><strong><?php echo intval($success_rate); ?>%</strong></span>
                                            </div>
                                        </td>
                                        <td style="text-align:center;">
                                            <span class="bl-badge <?php echo esc_attr($b->status); ?>"><?php echo esc_html(ucfirst($b->status)); ?></span>
                                        </td>
                                        <td style="text-align:right;">
                                            <button type="button" class="button button-small bl-danger bl-btn-delete-blast" data-blast-id="<?php echo intval($b->id); ?>" style="color:#ef4444;">Delete</button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- TAB 3: MOBILE CONNECTION -->
            <div id="bl-tab-mobile" class="bl-tab-content" style="display:none;">
                <?php
                $token = 'qrconn_' . bin2hex(random_bytes(16));
                $user_id = get_current_user_id();
                set_transient('blanc_qr_auth_' . $token, $user_id, 300); // 5 mins

                $qr_payload = [
                    'site_url' => get_home_url(),
                    'auth_token' => $token,
                    'site_name' => get_bloginfo('name'),
                ];
                $qr_url = 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=' . urlencode(json_encode($qr_payload));
                ?>
                <div class="bl-panel" style="max-width: 700px; margin: 0 auto; text-align: center; padding: 40px 30px;">
                    <h2>Connect Mobile Companion App</h2>
                    <p class="bl-small" style="max-width: 500px; margin: 10px auto 30px auto; font-size: 14px; color: #64748b;">
                        Scan the QR code below using the **BuildForUser CRM** mobile app camera to connect instantly, or configure manually.
                    </p>
                    
                    <div style="display: inline-block; background: #fff; padding: 20px; border-radius: 24px; box-shadow: 0 10px 25px -5px rgba(44, 122, 117, 0.1), 0 8px 10px -6px rgba(44, 122, 117, 0.05); border: 1px solid rgba(44, 122, 117, 0.08); margin-bottom: 24px;">
                        <img src="<?php echo esc_url($qr_url); ?>" alt="Connection QR Code" style="width: 220px; height: 220px; display: block; border-radius: 12px;" />
                    </div>
                    
                    <p class="bl-small" style="font-size: 12px; color: #475569; font-weight: 500;">
                        🕒 This QR code expires in <strong>5 minutes</strong>. Refresh this page to generate a new one.
                    </p>
                    
                    <div style="margin-top: 40px; padding: 20px 24px; background: #fafbfe; border: 1px solid rgba(44, 122, 117, 0.15); border-radius: 16px; text-align: left;">
                        <h4 style="margin: 0 0 12px 0; color: #1e293b; font-size: 15px; font-weight: 700;">Manual Connection Setup</h4>
                        <p class="bl-small" style="margin-bottom: 16px; color: #64748b;">If you cannot scan the QR code, use these details to connect the mobile app manually:</p>
                        
                        <ul style="list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 10px;">
                            <li>
                                <strong style="color: #475569; font-size: 13px;">WordPress Site URL:</strong> 
                                <code style="background: #e2e8f0; padding: 3px 8px; border-radius: 6px; font-size: 12px; font-family: monospace; color: #0f172a; margin-left: 6px;"><?php echo esc_html(get_home_url()); ?></code>
                            </li>
                            <li>
                                <strong style="color: #475569; font-size: 13px;">Auth Method:</strong> 
                                <code style="background: #e2e8f0; padding: 3px 8px; border-radius: 6px; font-size: 12px; font-family: monospace; color: #0f172a; margin-left: 6px;">Username &amp; Application Password</code>
                            </li>
                        </ul>
                        
                        <p class="bl-small" style="margin-top: 14px; font-size: 12px; color: #64748b; line-height: 1.5; font-style: italic;">
                            💡 <strong>Recommendation:</strong> Create a unique Application Password in your WordPress user profile settings (Users > Profile > Application Passwords) rather than typing your primary password.
                        </p>
                    </div>
                </div>
            </div>

            <!-- ACTIVE SENDING OVERLAY SCREEN -->
            <div id="bl-sending-overlay" class="bl-sending-overlay-backdrop" style="display:none; position:fixed; inset:0; background:rgba(15, 23, 42, 0.6); backdrop-filter:blur(4px); z-index:99999; align-items:center; justify-content:center;">
                <div class="bl-sending-card bl-panel" style="width:100%; max-width:600px; padding:32px; border-radius:28px; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25); border:1px solid rgba(255,255,255,0.1); background:#ffffff; position:relative; overflow:hidden;">
                    <!-- Circular design decor -->
                    <div style="position:absolute; top:-60px; right:-60px; width:150px; height:150px; border-radius:50%; background:radial-gradient(circle, rgba(44, 122, 117, 0.1) 0%, transparent 70%); pointer-events:none;"></div>
                    
                    <h3 style="margin:0 0 8px 0; font-size:22px; font-weight:800; color:#1e293b;">Email Campaign Processing</h3>
                    <p class="bl-small" style="margin:0 0 24px 0; font-size:13px; color:#64748b;">Processing recipient batches. Do not close this browser window until the campaign completes.</p>

                    <!-- Gradient Progress bar -->
                    <div style="margin-bottom:12px;">
                        <div style="display:flex; justify-content:space-between; margin-bottom:6px; font-size:12px; font-weight:700;">
                            <span id="bl-overlay-progress-label" style="color:#0f766e;">Sending emails...</span>
                            <span id="bl-overlay-progress-percent" style="color:#0f766e;">0%</span>
                        </div>
                        <div style="height:12px; background:rgba(20,36,43,0.06); border-radius:6px; overflow:hidden; border: 1px solid rgba(20,36,43,0.02);">
                            <div id="bl-overlay-progress-fill" style="width:0%; height:100%; background:linear-gradient(90deg, #2C7A75 0%, #115e59 100%); border-radius:inherit; transition:width 0.2s ease;"></div>
                        </div>
                    </div>

                    <!-- Statistics grid -->
                    <div style="display:grid; grid-template-columns:repeat(4, 1fr); gap:12px; text-align:center; margin-bottom:24px; background:#f8fafc; border:1px solid rgba(20,36,43,0.05); border-radius:16px; padding:16px;">
                        <div>
                            <span class="bl-small" style="font-size:10px; font-weight:700; color:#64748b; text-transform:uppercase;">Matched</span>
                            <strong id="bl-stat-matched" style="font-size:20px; display:block; color:#1e293b; margin-top:2px;">0</strong>
                        </div>
                        <div>
                            <span class="bl-small" style="font-size:10px; font-weight:700; color:#64748b; text-transform:uppercase;">Sent</span>
                            <strong id="bl-stat-sent" style="font-size:20px; display:block; color:#059669; margin-top:2px;">0</strong>
                        </div>
                        <div>
                            <span class="bl-small" style="font-size:10px; font-weight:700; color:#64748b; text-transform:uppercase;">Failed</span>
                            <strong id="bl-stat-failed" style="font-size:20px; display:block; color:#dc2626; margin-top:2px;">0</strong>
                        </div>
                        <div>
                            <span class="bl-small" style="font-size:10px; font-weight:700; color:#64748b; text-transform:uppercase;">Remaining</span>
                            <strong id="bl-stat-remaining" style="font-size:20px; display:block; color:#3b82f6; margin-top:2px;">0</strong>
                        </div>
                    </div>

                    <!-- Live scrolling logs -->
                    <label style="font-size:11px; font-weight:800; text-transform:uppercase; color:#64748b; margin-bottom:6px; display:block;">Live Dispatch Logs</label>
                    <div id="bl-overlay-log" style="height:150px; background:#0f172a; border-radius:14px; padding:14px; overflow-y:auto; font-family:monospace; font-size:11px; line-height:1.6; color:#cbd5e1; border:1px solid rgba(255,255,255,0.05); margin-bottom:24px;">
                        <div style="color:#64748b;">Initializing dispatch log stream...</div>
                    </div>

                    <!-- Action Controls -->
                    <div style="display:flex; gap:12px; justify-content:flex-end;">
                        <button type="button" class="button" id="bl-overlay-pause-btn" style="min-width:100px;">Pause</button>
                        <button type="button" class="button bl-danger" id="bl-overlay-cancel-btn" style="min-width:100px; color:#ef4444; border-color:#fca5a5;">Cancel</button>
                        <button type="button" class="button button-primary" id="bl-overlay-close-btn" style="min-width:100px; display:none; background:#2C7A75; border-color:#2C7A75;">Close Dashboard</button>
                    </div>
                </div>
            </div>

            <!-- SAVE AS TEMPLATE POPUP MODAL -->
            <div id="bl-save-template-modal" class="bl-templates-modal-backdrop" style="display:none; position:fixed; inset:0; background:rgba(15, 23, 42, 0.6); backdrop-filter:blur(4px); z-index:99999; align-items:center; justify-content:center;">
                <div class="bl-templates-card bl-panel" style="width:100%; max-width:450px; padding:24px; border-radius:20px; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25); border:1px solid rgba(255,255,255,0.1); background:#ffffff; position:relative;">
                    <button type="button" id="bl-close-save-modal-btn" style="position:absolute; top:16px; right:16px; background:none; border:none; font-size:20px; cursor:pointer; color:#94a3b8; transition:color 0.2s;" onmouseover="this.style.color='#475569'" onmouseout="this.style.color='#94a3b8'">&times;</button>
                    
                    <h3 style="margin:0 0 6px 0; font-size:18px; font-weight:800; color:#1e293b; font-family:'Outfit',sans-serif;">Save Custom Template</h3>
                    <p class="bl-small" style="margin:0 0 16px 0; font-size:12px; color:#64748b;">Create a reusable template containing the current subject line and message body text.</p>

                    <form id="bl-save-template-form">
                        <p style="margin-bottom:20px;">
                            <label style="display:block; margin-bottom:6px; font-weight:700; font-size:12px; color:#1e293b;">Template Name</label>
                            <input type="text" id="bl-new-template-name" placeholder="e.g., Summer Launch Discount Email" style="width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:8px; font-size:13px; font-family:'Plus Jakarta Sans', sans-serif;" required>
                        </p>
                        <div style="display:flex; justify-content:flex-end; gap:10px;">
                            <button type="button" id="bl-cancel-save-template-btn" class="button" style="border-radius:8px;">Cancel</button>
                            <button type="submit" class="button button-primary" style="background:#2C7A75; border-color:#2C7A75; border-radius:8px; font-weight:600;">Save Template</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }
}

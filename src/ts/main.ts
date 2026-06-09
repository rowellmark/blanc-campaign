import '../scss/admin.scss';

declare var jQuery: any;
declare var blancLeadsNewsletter: {
  ajaxurl: string;
  createNonce: string;
  sendNonce: string;
  countNonce: string;
  aiNonce: string;
  deleteNonce: string;
  getTemplatesNonce: string;
  saveTemplateNonce: string;
  deleteTemplateNonce: string;
  saveEmailSettingsNonce: string;
  branding: Record<string, string>;
};

(function ($: any) {
  'use strict';

  // State Management for active sending queue
  let queue: Array<{ id: number; email: string; name: string }> = [];
  let blastId = 0;
  let totalRecipients = 0;
  let sentCount = 0;
  let failedCount = 0;
  let currentIndex = 0;
  const batchSize = 5; // Send 5 emails per AJAX request to avoid timeouts
  let isPaused = false;
  let isCancelled = false;

  // Track the last focused input for merge fields insertion
  let lastFocusedInput: HTMLInputElement | HTMLTextAreaElement | null = null;

  $(document).ready(function () {
    lastFocusedInput = document.getElementById('bl-blast-message') as HTMLTextAreaElement;
    
    // Bind focus events
    $('#bl-blast-subject, #bl-blast-message').on('focus', function (this: any) {
      lastFocusedInput = this;
    });

    // Real-time Preview bindings
    $('#bl-blast-subject, #bl-blast-message').on('input', function() {
      renderLivePreview();
    });

    $('.bl-design-card').on('click', function(this: any, e: Event) {
      e.preventDefault();
      $('.bl-design-card').removeClass('is-active').css('border-color', 'rgba(44, 122, 117, 0.12)');
      $(this).addClass('is-active').css('border-color', '#2C7A75');
      const design = $(this).attr('data-design') || 'default';
      $('#bl-blast-design').val(design);
      
      if (design === 'custom_html') {
        $('#bl-custom-html-uploader-panel').slideDown(250);
      } else {
        $('#bl-custom-html-uploader-panel').slideUp(200);
      }
      renderLivePreview();
    });

    $('#bl-campaign-email-settings-form').on('input change', 'input, textarea', function () {
      blancLeadsNewsletter.branding = {
        ...(blancLeadsNewsletter.branding || {}),
        ...collectCampaignEmailSettings()
      };
      renderLivePreview();
    });

    $('#bl-campaign-email-settings-form').on('submit', function (this: any, e: Event) {
      e.preventDefault();
      const form = $(this);
      const btn = $('#bl-save-campaign-email-settings');
      const notice = $('#bl-campaign-email-settings-notice');
      const originalText = btn.text();

      btn.prop('disabled', true).text('Saving...');
      notice.removeClass('notice-success notice-error notice-info')
        .addClass('notice-info')
        .html('<p style="margin:0;">Saving email settings...</p>')
        .show();

      const formData = form.serializeArray();
      formData.push({ name: 'action', value: 'blanc_leads_campaign_save_email_settings' });
      formData.push({ name: '_wpnonce', value: blancLeadsNewsletter.saveEmailSettingsNonce });

      $.post(blancLeadsNewsletter.ajaxurl, formData)
        .done(function (resp: any) {
          if (resp && resp.success) {
            blancLeadsNewsletter.branding = resp.data && resp.data.branding ? resp.data.branding : {
              ...(blancLeadsNewsletter.branding || {}),
              ...collectCampaignEmailSettings()
            };
            notice.removeClass('notice-info notice-error')
              .addClass('notice-success')
              .html('<p style="margin:0;">Email settings saved.</p>')
              .show();
            renderLivePreview();
            return;
          }

          const msg = resp && resp.data && resp.data.message ? resp.data.message : 'Failed to save email settings.';
          notice.removeClass('notice-info notice-success')
            .addClass('notice-error')
            .html('<p style="margin:0;">' + esc(msg) + '</p>')
            .show();
        })
        .fail(function () {
          notice.removeClass('notice-info notice-success')
            .addClass('notice-error')
            .html('<p style="margin:0;">Communication error while saving email settings.</p>')
            .show();
        })
        .always(function () {
          btn.prop('disabled', false).text(originalText);
        });
    });

    // 1. Tab Swapping
    $('.bl-nav-tab').on('click', function (this: any, e: Event) {
      e.preventDefault();
      const target = $(this).attr('data-target');
      
      $('.bl-nav-tab').removeClass('is-active');
      $('.bl-tab-content').removeClass('is-active').hide();
      
      $(this).addClass('is-active');
      $(target).addClass('is-active').show();
    });

    // 2. Merge Tags Variable Insertion
    $('.bl-var-badge').on('click', function (this: any, e: Event) {
      e.preventDefault();
      const varText = $(this).attr('data-var');
      if (!varText || !lastFocusedInput) return;

      const input = lastFocusedInput;
      const start = input.selectionStart || 0;
      const end = input.selectionEnd || 0;
      const text = input.value;
      
      input.value = text.substring(0, start) + varText + text.substring(end);
      input.focus();
      input.selectionStart = input.selectionEnd = start + varText.length;
    });

    // 3. Recipient Tally Live Count
    function updateRecipientCount() {
      const status = $('#bl-filter-status').val();
      const stage = $('#bl-filter-stage').val();
      
      $('#bl-recipients-count-value').text('...');

      $.post(blancLeadsNewsletter.ajaxurl, {
        action: 'blanc_leads_get_blast_recipients',
        lead_status: status,
        nurture_stage: stage,
        _wpnonce: blancLeadsNewsletter.countNonce
      })
      .done(function (resp: any) {
        if (resp && resp.success) {
          $('#bl-recipients-count-value').text(resp.data.count);
        } else {
          $('#bl-recipients-count-value').text('0');
        }
      })
      .fail(function () {
        $('#bl-recipients-count-value').text('Error');
      });
    }

    $('#bl-filter-status, #bl-filter-stage').on('change', updateRecipientCount);
    updateRecipientCount(); // Run immediately on load

    // 4. AI Newsletter Drafting
    $('#bl-trigger-ai-draft-btn').on('click', function (this: any, e: Event) {
      e.preventDefault();
      const prompt = $('#bl-ai-topic-prompt').val();
      const status = $('#bl-filter-status').val();
      const stage = $('#bl-filter-stage').val();
      
      if (!prompt) {
        alert('Please write a brief topic or prompt for the AI Copywriter.');
        return;
      }

      const btn = $(this);
      btn.prop('disabled', true).text('Working...');

      $.post(blancLeadsNewsletter.ajaxurl, {
        action: 'blanc_leads_ai_draft_newsletter',
        topic: prompt,
        lead_status: status,
        nurture_stage: stage,
        _wpnonce: blancLeadsNewsletter.aiNonce
      })
      .done(function (resp: any) {
        if (resp && resp.success) {
          const draft = resp.data.draft || '';
          let subject = '';
          let body = draft;
          const lines = draft.split('\n');
          
          if (lines.length && /^\s*subject\s*:/i.test(lines[0])) {
            subject = lines[0].replace(/^\s*subject\s*:\s*/i, '').trim();
            body = lines.slice(1).join('\n').trim();
          }

          if (subject) {
            $('#bl-blast-subject').val(subject);
          }
          $('#bl-blast-message').val(body);
          $('#bl-ai-topic-prompt').val('');
        } else {
          const msg = resp && resp.data && resp.data.message ? resp.data.message : 'AI request failed.';
          alert('Error: ' + msg);
        }
      })
      .fail(function (xhr: any) {
        let msg = 'Failed to generate AI draft.';
        if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
          msg = xhr.responseJSON.data.message;
        }
        alert('Error: ' + msg);
      })
      .always(function () {
        btn.prop('disabled', false).text('✨ Generate AI Draft');
      });
    });

    // 5. Submit Form & Start Email Blast Setup
    $('#bl-newsletter-compose-form').on('submit', function (e: Event) {
      e.preventDefault();
      
      const count = parseInt($('#bl-recipients-count-value').text(), 10);
      if (isNaN(count) || count <= 0) {
        alert('Cannot send: There are no target recipients matching the current filters.');
        return;
      }

      /* if (!confirm(`Are you sure you want to start this email blast to ${count} recipient(s)?\nThis will send emails immediately.`)) {
        return;
      } */

      const subject = $('#bl-blast-subject').val();
      const message = $('#bl-blast-message').val();
      const status = $('#bl-filter-status').val();
      const stage = $('#bl-filter-stage').val();
      const design = $('#bl-blast-design').val() || 'default';

      // Reset state variables
      queue = [];
      blastId = 0;
      totalRecipients = 0;
      sentCount = 0;
      failedCount = 0;
      currentIndex = 0;
      isPaused = false;
      isCancelled = false;

      // Show overlay and clear log
      $('#bl-sending-overlay').css('display', 'flex');
      $('#bl-overlay-progress-fill').css('width', '0%');
      $('#bl-overlay-progress-percent').text('0%');
      $('#bl-overlay-progress-label').text('Initializing blast...');
      $('#bl-overlay-log').html('<div style="color:#64748b;">Requesting recipient list from database...</div>');
      
      // Update UI controls
      $('#bl-overlay-pause-btn').show().text('Pause').prop('disabled', false);
      $('#bl-overlay-cancel-btn').show().prop('disabled', false);
      $('#bl-overlay-close-btn').hide();

      // Update tallies
      $('#bl-stat-matched').text(count);
      $('#bl-stat-sent').text('0');
      $('#bl-stat-failed').text('0');
      $('#bl-stat-remaining').text(count);

      // Call database to create blast record and fetch queue
      $.post(blancLeadsNewsletter.ajaxurl, {
        action: 'blanc_leads_create_blast',
        subject: subject,
        message: message,
        lead_status: status,
        nurture_stage: stage,
        email_design: design,
        custom_html: $('#bl-campaign-custom-html-code').val() || '',
        _wpnonce: blancLeadsNewsletter.createNonce
      })
      .done(function (resp: any) {
        if (resp && resp.success) {
          blastId = resp.data.blast_id;
          totalRecipients = resp.data.total;
          queue = resp.data.queue;
          
          appendLog(`[INFO] Created blast record #${blastId} with ${totalRecipients} recipients.`, 'log-info');
          appendLog(`[INFO] Starting batch execution (batch size: ${batchSize})...`, 'log-info');
          
          processNextBatch();
        } else {
          const msg = resp && resp.data && resp.data.message ? resp.data.message : 'Failed to create blast.';
          appendLog(`[ERROR] ${msg}`, 'log-error');
          showOverlayError();
        }
      })
      .fail(function (xhr: any) {
        let msg = 'Failed to communicate with the server.';
        if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
          msg = xhr.responseJSON.data.message;
        }
        appendLog(`[ERROR] ${msg}`, 'log-error');
        showOverlayError();
      });
    });

    // 6. AJAX Batch Sender Loop
    function processNextBatch() {
      if (isCancelled) {
        appendLog('[CANCELLED] Sending process was halted by the user.', 'log-error');
        finishBlastProcessing('Cancelled');
        return;
      }

      if (isPaused) {
        appendLog('[PAUSED] Sending process paused. Standing by...', 'log-info');
        return;
      }

      if (currentIndex >= totalRecipients) {
        appendLog('[COMPLETED] Email blast completed successfully!', 'log-success');
        finishBlastProcessing('Completed');
        return;
      }

      const batch = queue.slice(currentIndex, currentIndex + batchSize);
      const recipientIds = batch.map(item => item.id);
      
      $('#bl-overlay-progress-label').text(`Sending batch ${Math.floor(currentIndex / batchSize) + 1} of ${Math.ceil(totalRecipients / batchSize)}...`);
      appendLog(`Sending batch to ${batch.length} lead(s)...`, 'log-info');

      $.post(blancLeadsNewsletter.ajaxurl, {
        action: 'blanc_leads_send_blast_batch',
        blast_id: blastId,
        recipient_ids: recipientIds,
        _wpnonce: blancLeadsNewsletter.sendNonce
      })
      .done(function (resp: any) {
        if (resp && resp.success) {
          const data = resp.data;
          sentCount = data.total_sent;
          failedCount = data.total_failed;
          
          // Log batch outcomes
          if (data.results && data.results.length) {
            data.results.forEach((item: any) => {
              if (item.success) {
                appendLog(`✓ Sent email to: ${item.name} (${item.email})`, 'log-success');
              } else {
                appendLog(`✗ Failed to: ${item.name} (${item.email}) - ${item.error || 'Unknown error'}`, 'log-error');
              }
            });
          }

          // Update stats indicators
          const completed = sentCount + failedCount;
          const remaining = totalRecipients - completed;
          
          $('#bl-stat-sent').text(sentCount);
          $('#bl-stat-failed').text(failedCount);
          $('#bl-stat-remaining').text(remaining);
          
          // Progress bar calc
          const percent = Math.round((completed / totalRecipients) * 100);
          $('#bl-overlay-progress-fill').css('width', percent + '%');
          $('#bl-overlay-progress-percent').text(percent + '%');

          // Increment index and recursively trigger next batch
          currentIndex += batch.length;
          processNextBatch();
        } else {
          const msg = resp && resp.data && resp.data.message ? resp.data.message : 'Batch dispatch error.';
          appendLog(`[ERROR] ${msg}`, 'log-error');
          // Try to continue anyway
          currentIndex += batch.length;
          setTimeout(processNextBatch, 1000);
        }
      })
      .fail(function (xhr: any) {
        let msg = 'Server batch request failed.';
        if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
          msg = xhr.responseJSON.data.message;
        }
        appendLog(`[ERROR] ${msg}`, 'log-error');
        // Wait and retry
        appendLog('Retrying batch in 3 seconds...', 'log-info');
        setTimeout(processNextBatch, 3000);
      });
    }

    // 7. Overlay helpers
    function appendLog(text: string, className: string = '') {
      const logBox = $('#bl-overlay-log');
      const item = $('<div style="margin-bottom:4px;"></div>').text(text);
      if (className) {
        item.wrapInner(`<span class="${className}"></span>`);
      }
      logBox.append(item);
      logBox.scrollTop(logBox[0].scrollHeight);
    }

    function showOverlayError() {
      $('#bl-overlay-progress-label').text('Error encountered.');
      $('#bl-overlay-progress-fill').css('background', '#ef4444');
      $('#bl-overlay-pause-btn').hide();
      $('#bl-overlay-cancel-btn').hide();
      $('#bl-overlay-close-btn').show().text('Close');
    }

    function finishBlastProcessing(status: string) {
      $('#bl-overlay-progress-label').text(`Process ${status}.`);
      $('#bl-overlay-pause-btn').hide();
      $('#bl-overlay-cancel-btn').hide();
      $('#bl-overlay-close-btn').show().text('Close Dashboard');
    }

    // 8. Overlay Buttons Controls
    $('#bl-overlay-pause-btn').on('click', function (this: any, e: Event) {
      e.preventDefault();
      if (isPaused) {
        isPaused = false;
        $(this).text('Pause');
        appendLog('[INFO] Resuming email blast...', 'log-info');
        processNextBatch();
      } else {
        isPaused = true;
        $(this).text('Resume');
        appendLog('[INFO] Pausing email blast (current batch will finish)...', 'log-info');
      }
    });

    $('#bl-overlay-cancel-btn').on('click', function (this: any, e: Event) {
      e.preventDefault();
      if (confirm('Are you sure you want to cancel the remaining emails in this blast? This cannot be undone.')) {
        isCancelled = true;
        $(this).prop('disabled', true).text('Cancelling...');
      }
    });

    $('#bl-overlay-close-btn').on('click', function (e: Event) {
      e.preventDefault();
      $('#bl-sending-overlay').hide();
      // Reload page to reflect updated tallies and list items in the History tab
      window.location.reload();
    });

    // 9. Past Blast Deletion Handler
    $(document).on('click', '.bl-btn-delete-blast', function (this: any, e: Event) {
      e.preventDefault();
      const blastId = $(this).attr('data-blast-id');
      if (!blastId) return;

      if (!confirm('Are you sure you want to delete this historical email blast record? This will not affect emails already sent.')) {
        return;
      }

      const btn = $(this);
      const row = $(`#bl-blast-row-${blastId}`);
      btn.prop('disabled', true).text('Deleting...');

      $.post(blancLeadsNewsletter.ajaxurl, {
        action: 'blanc_leads_delete_blast',
        blast_id: blastId,
        _wpnonce: blancLeadsNewsletter.deleteNonce
      })
      .done(function (resp: any) {
        if (resp && resp.success) {
          row.fadeOut(300, function () {
            row.remove();
          });
        } else {
          const msg = resp && resp.data && resp.data.message ? resp.data.message : 'Failed to delete record.';
          alert('Error: ' + msg);
          btn.prop('disabled', false).text('Delete');
        }
      })
      .fail(function () {
        alert('Error: Communication error.');
        btn.prop('disabled', false).text('Delete');
      });
    });

    // 10. Email Templates Selection and Custom Template Management
    $(document).on('click', '.bl-campaign-template-card', function (this: any, e: Event) {
      if ($(e.target).hasClass('bl-tmpl-delete-btn')) {
        return;
      }
      e.preventDefault();
      $('.bl-campaign-template-card').css('border-color', 'rgba(44, 122, 117, 0.12)').css('background', '#fff');
      $(this).css('border-color', '#2C7A75').css('background', '#f0fdfa');

      const subject = $(this).attr('data-subject') || '';
      const body = $(this).attr('data-body') || '';
      const design = $(this).attr('data-design') || 'default';
      const customHtml = $(this).attr('data-custom-html') || '';

      $('#bl-blast-subject').val(subject);
      $('#bl-blast-message').val(body);
      $('#bl-blast-design').val(design);

      $('.bl-design-card').removeClass('is-active').css('border-color', 'rgba(44, 122, 117, 0.12)');
      $(`.bl-design-card[data-design="${design}"]`).addClass('is-active').css('border-color', '#2C7A75');

      if (design === 'custom_html') {
        $('#bl-campaign-custom-html-code').val(customHtml);
        $('#bl-custom-html-uploader-panel').show();
      } else {
        $('#bl-custom-html-uploader-panel').hide();
      }

      renderLivePreview();

      const elements = $('#bl-blast-subject, #bl-blast-message');
      elements.css('background', '#f0fdfa').css('border-color', '#2C7A75');
      setTimeout(() => {
        elements.css('background', '').css('border-color', '');
      }, 800);
    });

    $(document).on('mouseenter', '.bl-campaign-template-card', function (this: any) {
      $(this).find('.bl-tmpl-delete-btn').show();
    }).on('mouseleave', '.bl-campaign-template-card', function (this: any) {
      $(this).find('.bl-tmpl-delete-btn').hide();
    });

    $(document).on('click', '.bl-tmpl-delete-btn', function (this: any, e: Event) {
      e.preventDefault();
      e.stopPropagation();
      const id = $(this).attr('data-id');
      if (!id) return;

      if (!confirm('Are you sure you want to delete this custom template? This action cannot be undone.')) {
        return;
      }

      const card = $(this).closest('.bl-campaign-template-card');
      
      $.post(blancLeadsNewsletter.ajaxurl, {
        action: 'blanc_leads_delete_template',
        template_id: id,
        _wpnonce: blancLeadsNewsletter.deleteTemplateNonce
      })
      .done(function (resp: any) {
        if (resp && resp.success) {
          card.fadeOut(300, function () {
            card.remove();
          });
        } else {
          alert(resp.data && resp.data.message ? resp.data.message : 'Failed to delete template.');
        }
      })
      .fail(function () {
        alert('Communication error.');
      });
    });

    // Save as template modal open
    $('#bl-save-current-template-btn').on('click', function(e: Event) {
      e.preventDefault();
      const subject = $('#bl-blast-subject').val();
      const message = $('#bl-blast-message').val();
      
      if (!subject || !message) {
        alert('Please enter a subject line and email message body first.');
        return;
      }
      
      $('#bl-new-template-name').val('');
      $('#bl-save-template-modal').css('display', 'flex');
    });

    $('#bl-close-save-modal-btn, #bl-cancel-save-template-btn').on('click', function() {
      $('#bl-save-template-modal').css('display', 'none');
    });

    // Submit save custom template
    $('#bl-save-template-form').on('submit', function(this: any, e: Event) {
      e.preventDefault();
      const name = $('#bl-new-template-name').val();
      const subject = $('#bl-blast-subject').val();
      const message = $('#bl-blast-message').val();
      const design = $('#bl-blast-design').val() || 'default';
      const customHtml = $('#bl-campaign-custom-html-code').val() || '';
      
      const submitBtn = $(this).find('button[type="submit"]');
      const origText = submitBtn.text();
      submitBtn.text('Saving...').prop('disabled', true);
      
      $.post(blancLeadsNewsletter.ajaxurl, {
        action: 'blanc_leads_save_template',
        name: name,
        subject: subject,
        content: message,
        email_design: design,
        custom_html: customHtml,
        _wpnonce: blancLeadsNewsletter.saveTemplateNonce
      })
      .done(function(resp: any) {
        if (resp && resp.success) {
          const tmpl = resp.data.template;
          
          // Prepend card to visual carousel
          const newCard = $(`
            <div class="bl-visual-template-card bl-campaign-template-card" 
                 data-id="${tmpl.id}"
                 data-subject="${esc(tmpl.subject)}" 
                 data-body="${esc(tmpl.content)}"
                 data-design="${tmpl.email_design}"
                 data-custom-html="${esc(tmpl.custom_html || '')}"
                 style="flex:0 0 140px; border:1px solid rgba(44, 122, 117, 0.12); border-radius:12px; padding:12px; background:#fff; cursor:pointer; text-align:center; transition:all 0.2s; box-shadow:0 2px 4px rgba(0,0,0,0.02); position:relative;">
                <span class="bl-tmpl-delete-btn" data-id="${tmpl.id}" style="position:absolute; top:4px; right:6px; font-size:14px; color:#ef4444; cursor:pointer; font-weight:bold; display:none;">&times;</span>
                <span style="font-size:22px; display:block; margin-bottom:4px;">📄</span>
                <strong style="font-size:11px; display:block; color:#1e293b; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">${tmpl.name}</strong>
                <span style="font-size:8px; color:#475569; font-weight:700; text-transform:uppercase; display:block; margin-top:4px;">Saved Template</span>
            </div>
          `);
          
          $('#bl-campaign-templates-carousel').prepend(newCard);
          $('#bl-save-template-modal').css('display', 'none');
          alert('Template saved successfully!');
        } else {
          alert(resp.data && resp.data.message ? resp.data.message : 'Failed to save template.');
        }
      })
      .fail(function() {
        alert('Communication error.');
      })
      .always(function() {
        submitBtn.text(origText).prop('disabled', false);
      });
    });

    // Drag & Drop / File Upload for Custom HTML
    const dropzone = $('#bl-campaign-dropzone');
    const fileUpload = $('#bl-campaign-html-file-upload');
    const customHtmlTextarea = $('#bl-campaign-custom-html-code');

    dropzone.on('click', function () {
      fileUpload.trigger('click');
    });

    fileUpload.on('change', function (this: any, e: any) {
      const file = e.target.files[0];
      if (!file) return;
      readHtmlFile(file);
    });

    dropzone.on('dragover dragenter', function (e: any) {
      e.preventDefault();
      e.stopPropagation();
      dropzone.css('border-color', '#2C7A75').css('background', '#f0fdfa');
    });

    dropzone.on('dragleave drop', function (e: any) {
      e.preventDefault();
      e.stopPropagation();
      dropzone.css('border-color', 'rgba(44, 122, 117, 0.25)').css('background', '#fff');
    });

    dropzone.on('drop', function (e: any) {
      const file = e.originalEvent.dataTransfer.files[0];
      if (file && (file.name.endsWith('.html') || file.name.endsWith('.txt'))) {
        readHtmlFile(file);
      } else {
        alert('Please drop an HTML template file (.html or .txt)');
      }
    });

    function readHtmlFile(file: File) {
      const reader = new FileReader();
      reader.onload = function (e: any) {
        const text = e.target.result || '';
        customHtmlTextarea.val(text);
        renderLivePreview();
      };
      reader.readAsText(file);
    }

    customHtmlTextarea.on('input', renderLivePreview);

    function esc(str: string): string {
      return String(str || '').replace(/[&<>"]/g, (c) => {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c] || c;
      });
    }

    function collectCampaignEmailSettings(): Record<string, string> {
      return {
        logo_url: String($('#bl-campaign-brand-logo').val() || ''),
        header_text: String($('#bl-campaign-brand-header').val() || ''),
        footer_text: String($('#bl-campaign-brand-footer').val() || ''),
        primary_color: String($('#bl-campaign-brand-primary').val() || '#2C7A75'),
        background_color: String($('#bl-campaign-brand-bg').val() || '#f3f4f6'),
        phone: String($('#bl-campaign-brand-phone').val() || ''),
        website_url: String($('#bl-campaign-brand-website').val() || '')
      };
    }

    // Live Render init
    renderLivePreview();

    function renderLivePreview() {
      const subject = ($('#bl-blast-subject').val() as string) || '';
      const message = ($('#bl-blast-message').val() as string) || 'Start typing your email body to see a live preview...';
      const design = $('#bl-blast-design').val() || 'default';

      // Update browser subject line tab title
      $('#bl-preview-browser-subject').text(subject ? `Subject: ${subject}` : 'Subject: (No Subject)');

      const branding = (blancLeadsNewsletter as any).branding || {};
      const logo = branding.logo_url || '';
      const primaryColor = branding.primary_color || '#2C7A75';
      const bgColor = branding.background_color || '#f3f4f6';
      const contentWidth = branding.content_width || 640;
      const headerText = branding.header_text || '';
      const footerText = branding.footer_text || '';
      
      const phone = branding.phone || '';
      const address = branding.address || '';
      const website = branding.website_url || '';
      
      const facebook = branding.facebook_url || '';
      const instagram = branding.instagram_url || '';
      const linkedin = branding.linkedin_url || '';

      function esc(str: string): string {
        return String(str || '').replace(/[&<>"]/g, (c) => {
          return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c] || c;
        });
      }

      function sanitizeCustomHtml(html: string): string {
        const blockedTags = 'script|iframe|object|embed|form|input|button|textarea|select|option|base|link';
        return String(html || '')
          .replace(/\0/g, '')
          .replace(new RegExp(`<\\s*(${blockedTags})\\b[^>]*>[\\s\\S]*?<\\s*\\/\\s*\\1\\s*>`, 'gi'), '')
          .replace(new RegExp(`<\\s*(${blockedTags})\\b[^>]*\\/?\\s*>`, 'gi'), '')
          .replace(/\s+on[a-z]+\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+)/gi, '')
          .replace(/\s+(href|src|xlink:href)\s*=\s*(["'])\s*(?:javascript|vbscript):.*?\2/gi, '')
          .replace(/\s+(href|src|xlink:href)\s*=\s*(?:javascript|vbscript):[^\s>]+/gi, '');
      }

      // Format text with paragraph tags and linebreaks
      const bodyHtml = message
        .replace(/[&<>]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' } as any)[c] || c)
        .replace(/\n/g, '<br>')
        .split(/(?:<br>\s*){2,}/)
        .map(p => `<p style="margin:0 0 16px 0; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;">${p}</p>`)
        .join('');

      let contactHtml = '';
      const contactItems: string[] = [];
      if (phone) contactItems.push(`<strong>Phone:</strong> ${esc(phone)}`);
      if (address) contactItems.push(esc(address));
      if (website) contactItems.push(`<a href="${esc(website)}" target="_blank" style="color:${primaryColor};text-decoration:none;font-weight:600;">Website</a>`);
      if (contactItems.length > 0) {
        contactHtml = `<div style="margin-bottom:12px;color:#64748b;font-size:12px;line-height:1.5;text-align:center;">${contactItems.join(' &nbsp;&bull;&nbsp; ')}</div>`;
      }

      let socialHtml = '';
      const socialItems: string[] = [];
      if (facebook) socialItems.push(`<a href="${esc(facebook)}" target="_blank" style="color:#64748b;text-decoration:none;font-weight:500;">Facebook</a>`);
      if (instagram) socialItems.push(`<a href="${esc(instagram)}" target="_blank" style="color:#64748b;text-decoration:none;font-weight:500;">Instagram</a>`);
      if (linkedin) socialItems.push(`<a href="${esc(linkedin)}" target="_blank" style="color:#64748b;text-decoration:none;font-weight:500;">LinkedIn</a>`);
      if (socialItems.length > 0) {
        socialHtml = `<div style="margin-bottom:16px;font-size:12px;line-height:1.5;text-align:center;">${socialItems.join(' &nbsp;|&nbsp; ')}</div>`;
      }

      const creditSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 96 96" fill="none" width="22" height="22" style="display:inline-block;vertical-align:middle;" aria-hidden="true"><rect x="10" y="10" width="76" height="76" rx="24" fill="#2C7A75"/><path d="M31 25H54C65 25 72 30 72 39C72 46 67 51 60 53V54C69 56 75 61 75 69C75 80 66 86 52 86H31V25ZM43 35V49H53C58 49 61 46 61 42C61 37 58 35 53 35H43ZM43 59V76H54C61 76 64 73 64 68C64 62 60 59 52 59H43Z" fill="#ffffff"/></svg>';
      const creditHtml = `<div style="margin-top:20px;padding-top:16px;border-top:1px solid #e2e8f0;text-align:center;color:#94a3b8;font-size:10px;letter-spacing:0.05em;text-transform:uppercase;line-height:22px;">
        <span>Sent via</span> &nbsp; ${creditSvg} &nbsp; <span style="font-weight:700;color:#64748b;vertical-align:middle;display:inline-block;line-height:22px;">Blanc Leads</span>
      </div>`;

      let finalHtml = '';

      switch (design) {
        case 'custom_html': {
          const customHtml = ($('#bl-campaign-custom-html-code').val() as string) || '';
          if (!customHtml) {
            finalHtml = `
              <div style="background:#ffffff;padding:20px;font-family:sans-serif;text-align:center;color:#64748b;border:1px dashed #cbd5e1;border-radius:12px;margin:20px;">
                Upload or paste layout HTML to view custom preview
              </div>`;
          } else {
            let html = sanitizeCustomHtml(customHtml);
            html = html.replace(/{subject}/gi, esc(subject));
            html = html.replace(/{message}/gi, bodyHtml);
            html = html.replace(/{content}/gi, bodyHtml);
            html = html.replace(/{primary_color}/gi, primaryColor);
            html = html.replace(/{background_color}/gi, bgColor);
            html = html.replace(/{logo_url}/gi, logo);
            html = html.replace(/{phone}/gi, esc(phone));
            html = html.replace(/{address}/gi, esc(address));
            html = html.replace(/{website_url}/gi, esc(website));
            finalHtml = html;
          }
          break;
        }

        case 'minimalist':
          finalHtml = `
            <div style="background:#ffffff;padding:24px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;box-sizing:border-box;color:#334155;">
              <div style="max-width:${contentWidth}px;margin:auto;box-sizing:border-box;">
                <div style="border-bottom:1px solid #e2e8f0;padding-bottom:16px;margin-bottom:24px;">
                  ${logo ? `<img src="${esc(logo)}" style="max-width:140px;max-height:50px;height:auto;display:block">` : '<span style="font-weight:bold;color:#1e293b;">LOGO</span>'}
                </div>
                <div style="font-size:14px;line-height:1.6;">
                  ${bodyHtml}
                </div>
                <div style="margin-top:40px;padding-top:16px;border-top:1px solid #e2e8f0;font-size:11px;color:#64748b;">
                  ${footerText ? `<div style="margin-bottom:12px;">${esc(footerText)}</div>` : ''}
                  ${contactHtml}
                  ${socialHtml}
                </div>
              </div>
            </div>`;
          break;

        case 'marketing':
          finalHtml = `
            <div style="background:${bgColor};padding:30px 10px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;box-sizing:border-box;color:#1e293b;">
              <div style="max-width:${contentWidth}px;margin:auto;background:#ffffff;border-radius:16px;overflow:hidden;box-shadow:0 10px 25px -5px rgba(0,0,0,0.05);box-sizing:border-box;border:1px solid rgba(0,0,0,0.02);">
                <div style="background:linear-gradient(135deg, ${primaryColor} 0%, #102a31 100%);padding:30px 24px;text-align:center;color:#ffffff;">
                  ${logo ? `<img src="${esc(logo)}" style="max-width:160px;max-height:60px;height:auto;margin:0 auto 12px;display:block;filter:brightness(0) invert(1);">` : ''}
                  <h1 style="margin:0;font-size:20px;font-weight:800;letter-spacing:-0.02em;color:#ffffff;font-family:sans-serif;">${esc(subject || 'Campaign Announcement')}</h1>
                </div>
                <div style="padding:30px 24px;font-size:14px;line-height:1.7;">
                  ${bodyHtml}
                </div>
                <div style="padding:24px;background:#f8fafc;border-top:1px solid #f1f5f9;font-size:11px;color:#64748b;text-align:center;">
                  ${footerText ? `<div style="white-space:pre-line;text-align:center;color:#64748b;margin-bottom:12px;">${esc(footerText)}</div>` : ''}
                  ${contactHtml}
                  ${socialHtml}
                  ${creditHtml}
                </div>
              </div>
            </div>`;
          break;

        case 'editorial':
          finalHtml = `
            <div style="background:#fcf8f2;padding:32px 12px;font-family:Georgia,serif;box-sizing:border-box;color:#2d2926;line-height:1.7;">
              <div style="max-width:${contentWidth}px;margin:auto;box-sizing:border-box;">
                <div style="border-top:4px solid #2d2926;border-bottom:1px solid #2d2926;padding:12px 0;margin-bottom:24px;display:flex;justify-content:space-between;align-items:center;">
                  ${logo ? `<img src="${esc(logo)}" style="max-width:110px;max-height:40px;height:auto;display:block;filter:grayscale(1);">` : '<span style="font-weight:bold;">LOGO</span>'}
                  <span style="font-family:sans-serif;font-size:10px;font-weight:700;letter-spacing:0.1em;text-transform:uppercase;">BULLETIN</span>
                </div>
                <div style="font-size:15px;">
                  ${bodyHtml}
                </div>
                <div style="margin-top:40px;border-top:1px solid #2d2926;padding-top:20px;font-family:sans-serif;font-size:10px;color:#706c68;text-align:center;">
                  ${footerText ? `<div style="margin-bottom:12px;">${esc(footerText)}</div>` : ''}
                  ${contactHtml}
                  ${socialHtml}
                </div>
              </div>
            </div>`;
          break;

        case 'plain':
          finalHtml = `
            <div style="font-family:monospace;font-size:13px;line-height:1.5;color:#000000;white-space:pre-wrap;padding:16px;background:#ffffff;">${esc(message)}</div>`;
          break;

        case 'default':
        default:
          finalHtml = `
            <div style="background:${bgColor};padding:30px 10px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;box-sizing:border-box;">
              <div style="max-width:${contentWidth}px;margin:auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e2e8f0;box-shadow:0 4px 12px rgba(0,0,0,0.03);box-sizing:border-box;">
                <div style="height:6px;background-color:${primaryColor};padding:0;"></div>
                <div style="text-align:center;padding:24px;border-bottom:1px solid #f1f5f9;box-sizing:border-box;">
                  ${logo ? `<img src="${esc(logo)}" style="max-width:200px;max-height:70px;height:auto;margin:0 auto 12px;display:block">` : '<span style="font-weight:bold;color:#2C7A75;">BRAND</span>'}
                  ${headerText ? `<div style="font-size:13px;color:#64748b;line-height:1.6;white-space:pre-line;text-align:center;">${esc(headerText)}</div>` : ''}
                </div>
                <div style="padding:30px 24px;font-size:14px;line-height:1.6;color:#334155;box-sizing:border-box;">
                  ${bodyHtml}
                </div>
                <div style="text-align:center;padding:24px;background-color:#f8fafc;border-top:1px solid #f1f5f9;color:#64748b;font-size:11px;line-height:1.6;box-sizing:border-box;">
                  ${footerText ? `<div style="white-space:pre-line;text-align:center;color:#64748b;margin-bottom:12px;">${esc(footerText)}</div>` : ''}
                  ${contactHtml}
                  ${socialHtml}
                  ${creditHtml}
                </div>
              </div>
            </div>`;
          break;
      }

      $('#bl-campaign-preview-frame').html(finalHtml);
    }
  });
})(jQuery);

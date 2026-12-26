<?php
// ============================================================
// Admin account tools (Phase 5): on a student's or supervisor's
// detail page, the admin can change that account's EMAIL or
// reset its PASSWORD. Actions handled by admin_account_action.php.
// ============================================================

function mentra_admin_account_flash()
{
    if (empty($_GET['ac_msg'])) return '';
    $cls = (($_GET['ac_status'] ?? '') === 'ok') ? 'alert-success' : 'alert-error';
    // Fall back to gh alert classes if admin.css lacks alert-* names
    return '<div class="' . $cls . '" style="padding:11px 16px;border-radius:9px;font-size:13px;margin-bottom:16px;">'
         . htmlspecialchars($_GET['ac_msg']) . '</div>';
}

/**
 * Account card for admin/student_detail.php and admin/supervisor_detail.php.
 * $target: user row with at least id, full_name, email.
 */
function mentra_render_admin_account_card(array $target)
{
    $tid = (int)$target['id'];
    $h = '<div class="detail-card ac-card">'
       . '<h3 class="ac-title"><i class="ti ti-lock"></i> Account — Email &amp; Password (admin only)</h3>'
       . '<p class="ac-hint">For <strong>' . htmlspecialchars($target['full_name']) . '</strong> · current login email: <strong>'
       . htmlspecialchars($target['email']) . '</strong></p>'

       // Change email
       . '<form method="POST" action="../backend/admin_account_action.php" class="ac-form">'
       . '<input type="hidden" name="action" value="change_email">'
       . '<input type="hidden" name="target_user_id" value="' . $tid . '">'
       . '<div class="form-group"><label>New email address</label>'
       . '<input type="email" name="new_email" required placeholder="person@example.com" autocomplete="off"></div>'
       . '<button type="submit" class="ac-btn">Save new email</button>'
       . '</form>'

       // Reset password
       . '<form method="POST" action="../backend/admin_account_action.php" class="ac-form">'
       . '<input type="hidden" name="action" value="change_password">'
       . '<input type="hidden" name="target_user_id" value="' . $tid . '">'
       . '<div class="form-group"><label>New password <span class="required">*</span> <span class="optional">(at least 8 characters)</span></label>'
       . '<input type="password" name="new_password" required minlength="8" autocomplete="new-password"></div>'
       . '<div class="form-group"><label>Confirm new password <span class="required">*</span></label>'
       . '<input type="password" name="confirm_password" required minlength="8" autocomplete="new-password"></div>'
       . '<button type="submit" class="ac-btn">Reset password</button>'
       . '<p class="ac-hint">The old password stops working immediately. Give the new password to the user yourself (in person / phone) — never by writing it in code.</p>'
       . '</form>'
       . '</div>';
    return $h;
}

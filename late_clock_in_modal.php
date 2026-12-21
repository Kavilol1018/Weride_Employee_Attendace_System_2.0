<?php
// Late clock-in pop-up shared by the employee, GL and TL dashboards.
// Expects $shift_hour (today's shift) and $has_clocked_in. The server re-checks lateness and the reason on submit.
if (!isset($shift_hour) || !empty($has_clocked_in)) {
    return;
}
$late_modal_start = get_shift_bounds($shift_hour)[0];
// With an approved morning half-day, the due time moves to after the leave
$late_modal_noon = date('H:i', strtotime($late_modal_start) + 3 * 3600);
$late_modal_half_due = get_late_cutoff($late_modal_noon, $shift_hour, $today_att['status'] ?? '');
?>
<style>
    #lateReasonModal { display: none; position: fixed; inset: 0; background: rgba(15,23,42,0.6); z-index: 10000; align-items: center; justify-content: center; padding: 16px; }
    #lateReasonModal .late-box { background: #ffffff; color: #0f172a; border-radius: 16px; padding: 28px; width: 100%; max-width: 440px; box-shadow: 0 25px 60px rgba(0,0,0,0.3); }
    #lateReasonModal h2 { font-size: 20px; font-weight: 700; color: #ef4444; margin-bottom: 8px; }
    #lateReasonModal p { font-size: 14px; line-height: 1.5; margin-bottom: 16px; }
    #lateReasonModal label { display: block; font-size: 13px; font-weight: 700; margin-bottom: 6px; }
    #lateReasonModal textarea { width: 100%; min-height: 96px; padding: 10px 14px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; font-family: inherit; resize: vertical; background: #ffffff; color: #0f172a; }
    #lateReasonModal .late-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 18px; }
    #lateReasonModal .late-actions button { padding: 10px 18px; border: none; border-radius: 8px; font-size: 14px; font-weight: 700; cursor: pointer; }
    #lateReasonModal .late-cancel { background: #e2e8f0; color: #334155; }
    #lateReasonModal .late-submit { background: #ef4444; color: #ffffff; }
    body.dark-mode #lateReasonModal .late-box { background: #1e293b; color: #f8fafc; }
    body.dark-mode #lateReasonModal textarea { background: #0f172a; border-color: #475569; color: #f8fafc; }
</style>
<div id="lateReasonModal" role="dialog" aria-modal="true" aria-labelledby="lateReasonTitle">
    <div class="late-box">
        <h2 id="lateReasonTitle">You are late</h2>
        <p>You were due at <strong id="lateReasonDue"><?php echo htmlspecialchars($late_modal_start); ?></strong>. Enter a reason to clock in.</p>
        <form method="POST" action="" id="lateReasonForm">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
            <label for="lateReasonInput">Reason for lateness</label>
            <textarea name="late_reason" id="lateReasonInput" maxlength="500" required placeholder="e.g. Train delay"></textarea>
            <div class="late-actions">
                <button type="button" class="late-cancel" id="lateReasonCancel">Cancel</button>
                <button type="submit" name="clock_in" value="1" class="late-submit">Clock In</button>
            </div>
        </form>
    </div>
</div>
<script>
    (function () {
        const modal = document.getElementById('lateReasonModal');
        const input = document.getElementById('lateReasonInput');
        const clockInForm = document.getElementById('clockInForm');
        const toMin = function (t) { const p = t.split(':'); return parseInt(p[0], 10) * 60 + parseInt(p[1], 10); };
        const shiftStart = '<?php echo $late_modal_start; ?>';
        const halfDayFrom = '<?php echo $late_modal_noon; ?>';
        const halfDayDue = '<?php echo $late_modal_half_due; ?>'; // same as shiftStart when there is no half-day leave

        // Follow the server clock, so a wrong PC clock or a page left open does not matter
        const serverSecAtLoad = <?php echo (int)date('H') * 3600 + (int)date('i') * 60 + (int)date('s'); ?>;
        const loadedAt = Date.now();
        function nowMin() {
            return Math.floor((serverSecAtLoad + (Date.now() - loadedAt) / 1000) / 60);
        }
        function dueTime() {
            return nowMin() >= toMin(halfDayFrom) ? halfDayDue : shiftStart;
        }
        function isLateNow() {
            return nowMin() > toMin(dueTime());
        }
        function openModal() {
            document.getElementById('lateReasonDue').textContent = dueTime();
            modal.style.display = 'flex';
            input.focus();
        }

        if (clockInForm) {
            clockInForm.addEventListener('submit', function (e) {
                if (isLateNow()) {
                    e.preventDefault();
                    e.stopPropagation();
                    openModal();
                }
            });
        }
        document.getElementById('lateReasonCancel').addEventListener('click', function () {
            modal.style.display = 'none';
        });
        input.addEventListener('input', function () {
            input.setCustomValidity('');
        });
        document.getElementById('lateReasonForm').addEventListener('submit', function (e) {
            if (input.value.trim() === '') {
                e.preventDefault();
                e.stopPropagation();
                input.setCustomValidity('Please enter a reason.');
                input.reportValidity();
            }
        });

        <?php if (isset($_GET['late'])): ?>
        openModal();
        <?php endif; ?>
    })();
</script>

<?php
/**
 * Shared rule-based chat assistant ("cbot") — no AI service, no API key, no
 * data leaves the page. Requires _bootstrap.php already included. The KB
 * logic itself lives in public/js/marketing.js (initChatWidget()); only the
 * few dynamic values (WhatsApp link, email, login URL, refund window, live
 * pricing summary) are bridged from PHP to JS here, per page.
 */
?>
<button class="cbot-btn" id="cbotBtn" aria-label="Chat with us">
  <svg viewBox="0 0 24 24"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8z"/></svg>
</button>

<div class="cbot-panel" id="cbotPanel" role="dialog" aria-label="Chat assistant">
  <div class="cbot-head">
    <span class="d"></span><b><?= $h($appName) ?> Assistant</b>
    <button class="x" id="cbotClose" aria-label="Close">&times;</button>
  </div>
  <div class="cbot-body" id="cbotBody"></div>
  <div class="cbot-chips" id="cbotChips"></div>
  <div class="cbot-input">
    <input type="text" id="cbotInput" placeholder="Type your question…" autocomplete="off">
    <button id="cbotSend" aria-label="Send">
      <svg viewBox="0 0 24 24" style="width:18px;height:18px;fill:none;stroke:#fff;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;margin:auto"><path d="M22 2 11 13M22 2l-7 20-4-9-9-4Z"/></svg>
    </button>
  </div>
</div>

<script>
  window.addEventListener('DOMContentLoaded', function () {
    if (window.initChatWidget) {
      window.initChatWidget({
        wa: <?= json_encode($waGeneral) ?>,
        email: <?= json_encode($email) ?>,
        login: <?= json_encode($loginUrl) ?>,
        refundDays: <?= json_encode($refundDays) ?>,
        pricingHtml: <?= json_encode($chatPricingHtml, JSON_UNESCAPED_UNICODE) ?>
      });
    }
  });
</script>

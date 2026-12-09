/*
 * Email verification widget for registration forms (pharmacy signup, partner application).
 * Adds "Verify email" next to an email field: sends a 6-digit code, checks it, then locks the field.
 * This is only the user interface — the server refuses to create anything unless the same browser session verified
 * exactly the submitted address, whatever this script does.
 *
 *   var ev = EmailVerify.attach(inputEl, { request: function (action, email, code) { return fetch(...)-promise of JSON } });
 *   ev.isVerified()  // true once the current address is confirmed
 */
(function (w) {
  'use strict';
  var RE = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text) e.textContent = text; return e; }

  function attach(input, opts) {
    var verified = false, verifiedFor = '', cooldownTimer = null;
    var box = el('div', 'mt-2');
    var row = el('div', 'd-flex align-items-center gap-2 flex-wrap');
    var sendBtn = el('button', 'btn btn-sm btn-outline-primary', 'Verify email');
    sendBtn.type = 'button';
    var badge = el('span', 'badge text-bg-success d-none', '');
    badge.innerHTML = '<i class="bi bi-patch-check-fill me-1" aria-hidden="true"></i>Verified';
    var changeBtn = el('button', 'btn btn-sm btn-link px-0 d-none', 'Change email');
    changeBtn.type = 'button';
    row.appendChild(sendBtn); row.appendChild(badge); row.appendChild(changeBtn);

    var codeRow = el('div', 'd-none mt-2');
    var codeGroup = el('div', 'input-group');
    var code = el('input', 'form-control text-center');
    code.type = 'text'; code.inputMode = 'numeric'; code.maxLength = 6; code.autocomplete = 'one-time-code';
    code.placeholder = '6-digit code'; code.setAttribute('aria-label', 'Email verification code'); code.style.letterSpacing = '.3em';
    var okBtn = el('button', 'btn btn-primary', 'Confirm');
    okBtn.type = 'button';
    codeGroup.appendChild(code); codeGroup.appendChild(okBtn);
    var resend = el('button', 'btn btn-sm btn-link px-0 mt-1', 'Send a new code');
    resend.type = 'button';
    codeRow.appendChild(codeGroup); codeRow.appendChild(resend);

    var status = el('div', 'small mt-1'); status.setAttribute('aria-live', 'polite');
    box.appendChild(row); box.appendChild(codeRow); box.appendChild(status);
    input.insertAdjacentElement('afterend', box);

    function say(text, kind) { status.className = 'small mt-1 ' + (kind === 'error' ? 'text-danger' : (kind === 'ok' ? 'text-success' : 'text-secondary')); status.textContent = text || ''; }
    function email() { return input.value.trim().toLowerCase(); }
    function busy(btn, on, label) { btn.disabled = on; if (label) btn.textContent = label; }

    function cooldown(sec) {
      clearInterval(cooldownTimer);
      var left = sec;
      resend.disabled = true; resend.textContent = 'Send a new code (' + left + 's)';
      cooldownTimer = setInterval(function () {
        left--;
        if (left <= 0) { clearInterval(cooldownTimer); resend.disabled = false; resend.textContent = 'Send a new code'; }
        else resend.textContent = 'Send a new code (' + left + 's)';
      }, 1000);
    }

    function send() {
      var e = email();
      if (!RE.test(e)) { say('Enter a valid email address first.', 'error'); input.focus(); return; }
      busy(sendBtn, true, 'Sending…'); resend.disabled = true;
      opts.request('send', e, '').then(function (j) {
        if (j && j.success) {
          codeRow.classList.remove('d-none'); code.value = ''; code.focus();
          say(j.message || 'We sent a code to your email.', 'info');
          sendBtn.textContent = 'Code sent'; cooldown(60);
        } else {
          say((j && j.message) || 'Could not send the code. Please try again.', 'error');
          sendBtn.disabled = false; sendBtn.textContent = 'Verify email'; resend.disabled = false;
        }
      }).catch(function () { say('Network error. Please try again.', 'error'); sendBtn.disabled = false; sendBtn.textContent = 'Verify email'; resend.disabled = false; });
    }

    function confirm() {
      var c = code.value.replace(/\D/g, '');
      if (c.length !== 6) { say('Enter the 6-digit code from the email.', 'error'); code.focus(); return; }
      busy(okBtn, true, 'Checking…');
      opts.request('verify', email(), c).then(function (j) {
        okBtn.disabled = false; okBtn.textContent = 'Confirm';
        if (j && j.success) {
          verified = true; verifiedFor = email();
          input.readOnly = true; input.classList.add('bg-body-tertiary');
          codeRow.classList.add('d-none'); sendBtn.classList.add('d-none');
          badge.classList.remove('d-none'); changeBtn.classList.remove('d-none');
          say('Email verified. It will be permanent once your registration is complete.', 'ok');
          if (opts.onChange) opts.onChange(true);
        } else {
          say((j && j.message) || 'That code was not accepted.', 'error'); code.select();
        }
      }).catch(function () { okBtn.disabled = false; okBtn.textContent = 'Confirm'; say('Network error. Please try again.', 'error'); });
    }

    function reset() {
      verified = false; verifiedFor = '';
      input.readOnly = false; input.classList.remove('bg-body-tertiary');
      badge.classList.add('d-none'); changeBtn.classList.add('d-none');
      sendBtn.classList.remove('d-none'); sendBtn.disabled = false; sendBtn.textContent = 'Verify email';
      codeRow.classList.add('d-none'); clearInterval(cooldownTimer); resend.disabled = false; resend.textContent = 'Send a new code';
      say('', 'info');
      if (opts.onChange) opts.onChange(false);
    }

    sendBtn.addEventListener('click', send);
    resend.addEventListener('click', send);
    okBtn.addEventListener('click', confirm);
    code.addEventListener('input', function () { code.value = code.value.replace(/\D/g, '').slice(0, 6); });
    code.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); confirm(); } });
    changeBtn.addEventListener('click', function () { reset(); input.focus(); input.select(); });
    // typing a different address after a code was sent starts over
    input.addEventListener('input', function () { if (!verified && !codeRow.classList.contains('d-none')) reset(); });

    // the server says this session already verified the address shown (e.g. the page was re-shown after another error)
    if (opts.verifiedEmail && opts.verifiedEmail === email()) {
      verified = true; verifiedFor = email();
      input.readOnly = true; input.classList.add('bg-body-tertiary');
      sendBtn.classList.add('d-none'); badge.classList.remove('d-none'); changeBtn.classList.remove('d-none');
    }

    return {
      isVerified: function () { return verified && verifiedFor === email(); },
      focus: function () { say('Please verify your email address with the 6-digit code before continuing.', 'error'); (sendBtn.classList.contains('d-none') ? code : sendBtn).focus(); }
    };
  }

  w.EmailVerify = { attach: attach };
})(window);

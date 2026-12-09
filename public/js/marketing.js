// JentricPharma marketing site — shared JS for Home/Features/Pricing/About/Contact.
// Extracted from the old single-file landing.php inline <script> blocks (unchanged
// behavior), loaded with `defer` so it never blocks first paint, and cached once by
// the browser across all marketing pages (see public/.htaccess 1-year cache header).
(function () {
  // Mobile menu
  var menuBtn = document.getElementById('menuBtn'), navLinks = document.getElementById('navLinks');
  menuBtn && menuBtn.addEventListener('click', function () {
    var open = navLinks.classList.toggle('open');
    menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
  navLinks && navLinks.querySelectorAll('a').forEach(function (a) {
    a.addEventListener('click', function () { navLinks.classList.remove('open'); menuBtn.setAttribute('aria-expanded', 'false'); });
  });

  // Product showcase tabs (Home page)
  (function () {
    var btns = document.querySelectorAll('.tab-btn');
    btns.forEach(function (btn) {
      btn.addEventListener('click', function () {
        btns.forEach(function (b) { b.setAttribute('aria-selected', 'false'); });
        document.querySelectorAll('.tab-panel').forEach(function (p) { p.classList.remove('active'); });
        btn.setAttribute('aria-selected', 'true');
        var panel = document.getElementById(btn.getAttribute('data-tab'));
        if (panel) panel.classList.add('active');
      });
    });
  })();

  // Pricing: Monthly / Yearly billing toggle (Pricing page)
  (function () {
    var grid = document.getElementById('pricingGrid');
    var switcher = document.getElementById('billingSwitch');
    if (!grid || !switcher) return;
    var opts = switcher.querySelectorAll('.bill-opt');
    opts.forEach(function (opt) {
      opt.addEventListener('click', function () {
        var mode = opt.getAttribute('data-billing');
        grid.setAttribute('data-billing', mode);
        opts.forEach(function (o) { o.setAttribute('aria-selected', o === opt ? 'true' : 'false'); });
      });
    });
  })();

  // Demo video click-to-load facade (Home page) — the real YouTube <iframe>
  // (and everything it pulls in) only loads once the visitor clicks play,
  // instead of being fetched unconditionally on every page load. The facade is a real <button>, so
  // Enter / Space start the video as well as a click or tap.
  (function () {
    document.querySelectorAll('.video-facade[data-embed-src]').forEach(function (facade) {
      facade.addEventListener('click', function () {
        var iframe = document.createElement('iframe');
        iframe.src = facade.getAttribute('data-embed-src');
        iframe.title = facade.getAttribute('data-embed-title') || 'Video';
        iframe.frameBorder = '0';
        iframe.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share';
        iframe.referrerPolicy = 'strict-origin-when-cross-origin';
        iframe.allowFullscreen = true;
        facade.replaceWith(iframe);
      });
    });
  })();

  // Scroll reveal
  var io = new IntersectionObserver(function (entries) {
    entries.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } });
  }, { threshold: .12 });
  document.querySelectorAll('.reveal').forEach(function (el) { io.observe(el); });
})();

// ============================================================
// CHAT HELPER — a simple, free, rule-based assistant.
// No AI service, no API key, no data leaves the page. It matches the
// visitor's question to the closest prepared answer. Called from
// views/marketing/_chatwidget.php with the few PHP-side dynamic values
// (WhatsApp link, email, login URL, refund window, live pricing summary).
// ============================================================
window.initChatWidget = function (cfg) {
  var WA = cfg.wa, EMAIL = cfg.email, LOGIN = cfg.login, REFUND_DAYS = cfg.refundDays, PRICING_HTML = cfg.pricingHtml;

  // Knowledge base: each entry has keywords + an answer. First match wins.
  // Order matters — more specific phrases are placed before broader/overlapping keywords.
  var KB = [
    { k: ['how it works', 'how does it work', 'how does this work', 'how this works', 'workflow', 'the process', 'getting started guide'],
      a: 'It’s four simple steps:<br>1. <b>Set up</b> — create your account and add medicines (one by one or via CSV import)<br>2. <b>Run daily operations</b> — purchases, sales, suppliers, and stock<br>3. <b>Monitor</b> — stock levels, expiry dates, and reports update in real time<br>4. <b>Decide</b> — use sales &amp; profit data to know what to reorder or discount<br>Most pharmacies are billing the same day.' },
    { k: ['price', 'cost', 'how much', 'plan', 'pricing', 'rate', 'charge', 'fee', 'rupee', '₹'],
      a: PRICING_HTML },
    { k: ['what is', 'about', 'do', 'feature', 'offer', 'help me', 'can it', 'able'],
      a: 'JentricPharma runs your whole pharmacy online: medicine &amp; batch inventory with expiry alerts, POS billing with GST, purchases and suppliers, barcode scanning, sales &amp; profit reports, and staff control — on any device.' },
    { k: ['sign up', 'signup', 'register', 'start', 'join', 'buy', 'subscribe', 'get started'],
      a: 'Getting started is easy — visit our <a href="/pricing">Pricing page</a>, choose a plan, and pay securely online. Your account activates immediately, no waiting.' },
    { k: ['demo', 'walkthrough', 'book a demo', 'free trial', 'try it free'],
      a: 'You can start a free, no-payment-required trial right now — tap "Start Demo" on our <a href="/pricing">Pricing page</a>. You can also watch the demo video on our Home page, or tap "Book a Demo" to message us on WhatsApp for a live walkthrough.' },
    { k: ['login', 'log in', 'sign in', 'account', 'dashboard'],
      a: 'You can log in here: <a href="' + LOGIN + '">' + location.host + LOGIN + '</a>. If you don’t have an account yet, visit our Pricing page to sign up.' },
    { k: ['mobile', 'phone', 'tablet', 'device', 'android', 'ios', 'app'],
      a: 'Yes! JentricPharma works on phone, tablet and desktop — the screen adapts to any size, with light and dark themes.' },
    { k: ['barcode', 'scan', 'scanner', 'camera'],
      a: 'Yes — you can scan with a USB/Bluetooth scanner or your phone’s camera, both for adding medicines and for quick billing. You can also generate your own barcode for medicines that don’t have one.' },
    { k: ['gst', 'tax', 'invoice', 'bill', 'billing', 'receipt'],
      a: 'Every sale makes a proper GST invoice. You can download it as a PDF or share it with the customer on WhatsApp in one tap.' },
    { k: ['stock', 'inventory', 'expiry', 'expire', 'batch', 'low stock'],
      a: 'You track stock with batch and expiry dates, and get alerts for low stock and medicines about to expire — so you never lose money on expired items.' },
    { k: ['supplier', 'purchase', 'purchasing', 'vendor'],
      a: 'You can record purchases against a supplier, track each purchase\'s payment status, and see a supplier\'s full purchase history — stock updates automatically as purchases are received.' },
    { k: ['report', 'profit', 'sales report', 'analytics'],
      a: 'JentricPharma gives you daily and monthly sales and profit reports, plus your top medicines by profit — with cost captured at the time of sale for accurate margins.' },
    { k: ['staff', 'employee', 'worker', 'permission', 'team'],
      a: 'You can add staff and control exactly what each one can access — for example billing only, while reports stay owner-only.' },
    { k: ['contact', 'support', 'reach', 'talk', 'help', 'phone number', 'call', 'email'],
      a: 'We’re happy to help — email us at <a href="mailto:' + EMAIL + '">' + EMAIL + '</a>, or use the "Chat with us" button below to WhatsApp us directly.' },
    { k: ['secure', 'safe', 'privacy', 'data', 'private'],
      a: 'Each pharmacy’s data is fully private and isolated, with secure login and email verification. Your data is only yours.' },
    { k: ['multi', 'branch', 'chain', 'multiple', 'many'],
      a: 'JentricPharma works for a single shop or a multi-branch chain — each pharmacy’s data stays separate and secure.' },
    { k: ['refund', 'money back', 'cancel', 'cancellation', 'money-back'],
      a: 'We offer a ' + REFUND_DAYS + '-day refund window from your first payment, no questions asked. After that, subscriptions are non-refundable for the current period but you can cancel any time to stop future renewals. See our <a href="/pricing#refund">Refund Policy</a> for full details, or email <a href="mailto:' + EMAIL + '">' + EMAIL + '</a>.' },
    { k: ['trial', 'try before'],
      a: 'Yes — tap "Start Demo" on our <a href="/pricing">Pricing page</a> for a free, no-payment-required trial. And if you go ahead with a paid plan afterwards, our ' + REFUND_DAYS + '-day refund policy means you can still try it risk-free.' },
    { k: ['payment method', 'pay by', 'card', 'upi', 'netbanking', 'razorpay'],
      a: 'You can pay securely by card, UPI, or netbanking through Razorpay — a trusted, secure payment gateway. Your card details are never stored on our servers.' },
    { k: ['data export', 'export data', 'my data', 'delete account', 'close account'],
      a: 'Your data belongs to you. For data export or account closure requests, email <a href="mailto:' + EMAIL + '">' + EMAIL + '</a> and we’ll help you promptly.' },
    { k: ['prescription', 'doctor'],
      a: 'Yes — you can attach and securely store a prescription against a sale or a customer record.' },
    { k: ['upgrade', 'downgrade', 'change plan'],
      a: 'You can switch between Monthly and Yearly any time from your Subscription page after logging in — the change applies from your next renewal.' },
    { k: ['language', 'hindi', 'regional'],
      a: 'The app interface is currently in English. If regional language support matters to you, let us know at <a href="mailto:' + EMAIL + '">' + EMAIL + '</a> — we’re always listening to feedback.' }
  ];

  var FALLBACK = 'I’m a simple assistant, so I might not have caught that. You can ask about <b>pricing</b>, <b>features</b>, <b>how to sign up</b>, or <b>contact</b> — or <a href="' + WA + '" target="_blank">message a human on WhatsApp</a>.';
  var GREETING = 'Hi! 👋 I can help with questions about JentricPharma. Try the buttons below, or type your question.';
  var CHIPS = ['Features', 'Pricing & plans', 'How it works', 'Getting started', 'Support', 'Billing & GST', 'Security'];

  var panel = document.getElementById('cbotPanel'), btn = document.getElementById('cbotBtn'),
      closeBtn = document.getElementById('cbotClose'), body = document.getElementById('cbotBody'),
      input = document.getElementById('cbotInput'), send = document.getElementById('cbotSend'),
      chipsBox = document.getElementById('cbotChips'), started = false;

  if (!panel || !btn) return;

  function add(text, who) {
    var d = document.createElement('div');
    d.className = 'cbot-msg ' + (who === 'user' ? 'cbot-user' : 'cbot-bot');
    // Bot answers are our own trusted HTML strings (links/bold from KB above);
    // user-typed text is untrusted, so render it as plain text, not HTML.
    if (who === 'user') { d.textContent = text; } else { d.innerHTML = text; }
    body.appendChild(d); body.scrollTop = body.scrollHeight;
  }
  function answer(q) {
    var t = q.toLowerCase();
    for (var i = 0; i < KB.length; i++) {
      for (var j = 0; j < KB[i].k.length; j++) { if (t.indexOf(KB[i].k[j]) !== -1) return KB[i].a; }
    }
    return FALLBACK;
  }
  function ask(q) { add(q, 'user'); setTimeout(function () { add(answer(q), 'bot'); }, 250); }

  function start() {
    if (started) return; started = true;
    add(GREETING, 'bot');
    CHIPS.forEach(function (c) {
      var s = document.createElement('button'); s.className = 'cbot-chip'; s.textContent = c;
      s.onclick = function () { ask(c); }; chipsBox.appendChild(s);
    });
  }
  function open() { panel.classList.add('open'); start(); setTimeout(function () { input.focus(); }, 100); }
  function close() { panel.classList.remove('open'); }

  btn.onclick = function () { panel.classList.contains('open') ? close() : open(); };
  closeBtn.onclick = close;
  send.onclick = function () { var v = input.value.trim(); if (v) { ask(v); input.value = ''; } };
  input.addEventListener('keydown', function (e) { if (e.key === 'Enter') { var v = input.value.trim(); if (v) { ask(v); input.value = ''; } } });
};

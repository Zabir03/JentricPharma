/**
 * JentricPharma — offline billing engine.
 *
 * IndexedDB-backed (never localStorage — this holds transactional data, not a
 * preference). Loaded on every customer-panel page for a POS-capable user so
 * the top-bar connection dot and "N Pending Sync" badge work wherever the
 * pharmacist is; the billing screen itself is public/js/billing-ui.js.
 *
 * A bill saved while offline is stored as a complete server payload plus a
 * snapshot of the bill as the cashier saw it, under its own transaction id.
 * Sync sends each pending bill to POST /api/pos/sync, which runs the SAME
 * Sale::checkout() as an online bill and treats the transaction id as an
 * idempotency key — so a duplicated, retried or interrupted sync can never
 * create a second invoice.
 *
 * Bill states:
 *   pending   waiting for a connection / its next attempt
 *   syncing   being sent right now
 *   failed    the server was busy or unreachable — retried automatically, with backoff
 *   conflict  the server REFUSED it (stock changed, batch expired, plan changed…).
 *             Never auto-retried and never deleted: the cashier reopens it, fixes
 *             it and saves again, or retries it as-is.
 *   synced    saved on the server (kept a couple of days so the invoice can be found)
 *   blocked   queued under a different pharmacy login on this device
 */
(function (global) {
  'use strict';

  var DB_NAME = 'jentricpharma_offline_pos';
  var DB_VERSION = 1;
  var dbPromise = null;
  var SYNCED_KEEP_MS = 2 * 24 * 3600 * 1000;
  var CATALOG_TTL_MS = 12 * 3600 * 1000;

  function openDb() {
    if (dbPromise) return dbPromise;
    dbPromise = new Promise(function (resolve, reject) {
      if (!('indexedDB' in global)) { reject(new Error('IndexedDB not supported')); return; }
      var req = indexedDB.open(DB_NAME, DB_VERSION);
      req.onupgradeneeded = function (e) {
        var db = e.target.result;
        if (!db.objectStoreNames.contains('medicines')) db.createObjectStore('medicines', { keyPath: 'id' });
        if (!db.objectStoreNames.contains('pendingSales')) db.createObjectStore('pendingSales', { keyPath: 'clientId' });
        if (!db.objectStoreNames.contains('meta')) db.createObjectStore('meta', { keyPath: 'key' });
      };
      req.onsuccess = function (e) { resolve(e.target.result); };
      req.onerror = function () { reject(req.error); };
    });
    return dbPromise;
  }

  function tx(storeName, mode) {
    return openDb().then(function (db) { return db.transaction(storeName, mode).objectStore(storeName); });
  }

  function reqToPromise(req) {
    return new Promise(function (resolve, reject) {
      req.onsuccess = function () { resolve(req.result); };
      req.onerror = function () { reject(req.error); };
    });
  }

  function uuid() {
    if (global.crypto && global.crypto.randomUUID) return global.crypto.randomUUID();
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
      var r = Math.random() * 16 | 0, v = c === 'x' ? r : (r & 0x3 | 0x8);
      return v.toString(16);
    });
  }

  function getMeta(key) {
    return tx('meta', 'readonly').then(function (s) { return reqToPromise(s.get(key)); })
      .then(function (row) { return row ? row.value : null; }).catch(function () { return null; });
  }
  function setMeta(key, value) {
    return tx('meta', 'readwrite').then(function (s) { return reqToPromise(s.put({ key: key, value: value, savedAt: Date.now() })); });
  }

  // ---- medicines cache (populated from search results and the catalog prefetch) ----
  function cacheMedicines(list) {
    if (!list || !list.length) return Promise.resolve();
    return tx('medicines', 'readwrite').then(function (store) {
      return new Promise(function (resolve) {
        var tr = store.transaction;
        list.forEach(function (m) {
          if (!m || m.master_id || !m.id) return; // never cache "not in inventory" master rows — no price/stock
          store.put(Object.assign({}, m, { cachedAt: Date.now() }));
        });
        tr.oncomplete = function () { resolve(); };
        tr.onerror = function () { resolve(); }; // never let a cache failure break the page
      });
    }).catch(function () {});
  }

  /** Search the device's medicine cache — name, generic, brand, manufacturer, HSN and barcodes. */
  function searchCachedMedicines(q) {
    q = (q || '').trim().toLowerCase();
    return tx('medicines', 'readonly').then(function (store) { return reqToPromise(store.getAll()); })
      .then(function (all) {
        if (!q) return [];
        function hit(m) {
          return ['name', 'generic_name', 'brand_name', 'manufacturer', 'hsn_code', 'barcode', 'custom_barcode'].some(function (k) {
            return m[k] && String(m[k]).toLowerCase().indexOf(q) !== -1;
          });
        }
        var res = all.filter(hit);
        res.sort(function (a, b) {
          var ea = (a.barcode === q || a.custom_barcode === q) ? 0 : 1, eb = (b.barcode === q || b.custom_barcode === q) ? 0 : 1;
          if (ea !== eb) return ea - eb;
          var sa = String(a.name).toLowerCase().indexOf(q) === 0 ? 0 : 1, sb = String(b.name).toLowerCase().indexOf(q) === 0 ? 0 : 1;
          return sa !== sb ? sa - sb : String(a.name).localeCompare(String(b.name));
        });
        return res.slice(0, 15);
      }).catch(function () { return []; });
  }

  /**
   * Pull the whole sellable catalogue (with batches) onto the device, page by
   * page, so ANY medicine is searchable offline — not just ones searched today.
   * Cheap: skipped if done in the last 12 hours, runs in small pages while idle.
   */
  function syncCatalog(force) {
    if (!global.navigator.onLine) return Promise.resolve(false);
    return getMeta('catalog_synced_at').then(function (at) {
      if (!force && at && Date.now() - at < CATALOG_TTL_MS) return false;
      function page(after) {
        // 20 s per page: on a stalled connection give up (the sync is retried later) instead of staying pending forever
        var ctl = global.AbortController ? new AbortController() : null, timer = ctl && setTimeout(function () { ctl.abort(); }, 20000);
        return fetch('/api/pos/catalog?after=' + after + '&limit=400', { headers: { 'X-Requested-With': 'fetch' }, signal: ctl ? ctl.signal : undefined })
          .then(function (r) {
            clearTimeout(timer);
            if (!r.ok || (r.headers.get('content-type') || '').indexOf('application/json') === -1) throw new Error('catalog');
            return r.json();
          }, function (e) { clearTimeout(timer); throw e; })
          .then(function (d) {
            return cacheMedicines(d.results || []).then(function () {
              return d.next ? page(d.next) : true;
            });
          });
      }
      return page(0).then(function () { return setMeta('catalog_synced_at', Date.now()).then(function () { return true; }); });
    }).catch(function () { return false; });
  }

  // ---- bill queue ----
  function currentPharmacyId() {
    var b = document.body;
    return b ? (b.getAttribute('data-pharmacy-id') || '') : '';
  }

  /** Save a finished bill for later sync. `payload` is exactly what /api/pos/sync expects. */
  function enqueue(payload, billState, summary) {
    var record = {
      clientId: payload.client_id, payload: payload, billState: billState || null, summary: summary || {},
      status: 'pending', attempts: 0, nextTryAt: 0, createdAt: Date.now(), ownerPharmacyId: currentPharmacyId()
    };
    return tx('pendingSales', 'readwrite').then(function (store) { return reqToPromise(store.put(record)); })
      .then(function () { notify(); return record; });
  }

  function getPendingSales() {
    return tx('pendingSales', 'readonly').then(function (store) { return reqToPromise(store.getAll()); }).catch(function () { return []; });
  }
  function needsAttention(r) { return r.status === 'pending' || r.status === 'failed' || r.status === 'conflict' || r.status === 'syncing'; }
  function getPendingCount() {
    return getPendingSales().then(function (rows) { return rows.filter(needsAttention).length; });
  }
  function updateSale(record) {
    return tx('pendingSales', 'readwrite').then(function (store) { return reqToPromise(store.put(record)); });
  }
  function removeSale(clientId) {
    return tx('pendingSales', 'readwrite').then(function (store) { return reqToPromise(store.delete(clientId)); }).then(notify);
  }
  function getSale(clientId) {
    return tx('pendingSales', 'readonly').then(function (store) { return reqToPromise(store.get(clientId)); });
  }

  // ---- current-bill draft (autosave: survives a refresh, crash, or closed tab) ----
  function saveBillDraft(bill) { return setMeta('draft_bill', bill); }
  function loadBillDraft() { return getMeta('draft_bill'); }
  function clearBillDraft() { return tx('meta', 'readwrite').then(function (s) { return reqToPromise(s.delete('draft_bill')); }).catch(function () {}); }

  // ---- sync ----
  var syncing = false;
  var listeners = [];
  function onChange(fn) { listeners.push(fn); }
  function notify() { listeners.forEach(function (fn) { try { fn(); } catch (e) {} }); }

  function fetchCsrf() {
    return fetch('/api/csrf-token', { headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) {
        var ct = r.headers.get('content-type') || '';
        if (!r.ok || ct.indexOf('application/json') === -1) throw new Error('auth'); // redirected to /login HTML — session expired
        return r.json();
      })
      .then(function (data) { return data.csrf; });
  }

  /** POST one bill. Resolves {network:true} only when the server could not be reached at all. */
  function postBill(csrf, record) {
    return fetch('/api/pos/sync', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'fetch', 'X-CSRF-Token': csrf },
      body: JSON.stringify(record.payload)
    }).then(function (r) {
      var ct = r.headers.get('content-type') || '';
      if (ct.indexOf('application/json') === -1) return { ok: false, kind: 'auth', message: 'Your session has expired — log in again to sync this bill.' };
      return r.json();
    }).catch(function () { return { network: true }; });
  }

  function backoffMs(attempts) { return Math.min(15 * 60 * 1000, 30000 * Math.pow(2, Math.max(0, attempts - 1))); }

  function runSync(force, holdsLock) {
    var myPid = currentPharmacyId();
    return getPendingSales().then(function (rows) {
      var now = Date.now();
      var queue = rows.filter(function (r) {
        if (r.status === 'pending') return true;
        if (r.status === 'failed') return force || (r.nextTryAt || 0) <= now;
        // A record still flagged 'syncing' was left mid-flight by a closed/crashed tab. While we hold the
        // device-wide sync lock nobody else can be syncing it, so it is stale at once; without the Web Locks
        // API fall back to a 60s timeout. Re-sending is safe: the server treats the transaction id as idempotent.
        if (r.status === 'syncing') return holdsLock || now - (r.syncStartedAt || 0) > 60000;
        return false;
      }).sort(function (a, b) { return a.createdAt - b.createdAt; });
      // Housekeeping: expire old synced entries.
      rows.forEach(function (r) { if (r.status === 'synced' && now - (r.syncedAt || 0) > SYNCED_KEEP_MS) removeSale(r.clientId); });
      if (!queue.length) return { synced: 0, failed: 0, conflicts: 0 };

      return fetchCsrf().then(function (csrf) {
        var out = { synced: 0, failed: 0, conflicts: 0 };
        function next(i) {
          if (i >= queue.length) return Promise.resolve();
          var record = queue[i];
          if (record.ownerPharmacyId && myPid && record.ownerPharmacyId !== myPid) {
            record.status = 'blocked';
            record.message = 'Queued under a different pharmacy login on this device — log in as that pharmacy to sync it.';
            return updateSale(record).then(function () { return next(i + 1); });
          }
          record.status = 'syncing'; record.syncStartedAt = Date.now();
          return updateSale(record).then(function () { return postBill(csrf, record); }).then(function (res) {
            if (res.network) {                       // no answer: leave it pending, stop this run, try again later
              record.status = 'pending'; return updateSale(record).then(function () { out.stopped = 'network'; });
            }
            if (res.ok) {
              out.synced++;
              record.status = 'synced'; record.saleId = res.sale_id; record.invoiceNo = res.invoice_no;
              record.totalMismatch = !!res.total_mismatch; record.finalTotal = res.grand_total; record.syncedAt = Date.now();
              record.message = res.already_processed ? 'Already saved earlier — same invoice returned.' : '';
              return updateSale(record).then(function () { return next(i + 1); });
            }
            if (res.kind === 'auth') {               // session problem: not the bill's fault — keep it pending
              record.status = 'pending'; record.message = res.message;
              return updateSale(record).then(function () { out.stopped = 'auth'; });
            }
            record.message = res.message || 'Sync failed — please review.';
            if (res.kind === 'server') {             // transient: retry with backoff
              out.failed++; record.status = 'failed'; record.attempts = (record.attempts || 0) + 1;
              record.nextTryAt = Date.now() + backoffMs(record.attempts);
            } else {                                 // the server said no: needs a person, never auto-retried
              out.conflicts++; record.status = 'conflict'; record.kind = res.kind;
            }
            return updateSale(record).then(function () { return next(i + 1); });
          });
        }
        return next(0).then(function () { return setMeta('last_synced', Date.now()); }).then(function () { return out; });
      }).catch(function () { return { synced: 0, failed: 0, conflicts: 0, authError: true }; });
    });
  }

  function syncNow(force) {
    if (syncing) return Promise.resolve({ skipped: true });
    if (!global.navigator.onLine) return Promise.resolve({ offline: true });
    syncing = true; notify();
    // One sync loop per device: Web Locks stop two open tabs from flushing the same queue at once
    // (harmless thanks to idempotency, but wasteful and it makes the statuses flicker).
    var p = (global.navigator.locks && global.navigator.locks.request)
      ? global.navigator.locks.request('jentric-pos-sync', { ifAvailable: true }, function (lock) { return lock ? runSync(force, true) : { skipped: true }; })
      : runSync(force, false);
    return Promise.resolve(p).finally(function () { syncing = false; notify(); });
  }
  function isSyncing() { return syncing; }

  /** Put a failed/conflicting bill back in the queue for another automatic attempt. */
  function retry(clientId) {
    return getSale(clientId).then(function (r) {
      if (!r) return null;
      r.status = 'pending'; r.nextTryAt = 0; r.message = '';
      return updateSale(r).then(function () { notify(); return syncNow(true); });
    });
  }

  function lastSyncedAt() { return getMeta('last_synced'); }

  global.OfflinePOS = {
    openDb: openDb, cacheMedicines: cacheMedicines, searchCachedMedicines: searchCachedMedicines, syncCatalog: syncCatalog,
    enqueue: enqueue, getPendingSales: getPendingSales, getPendingCount: getPendingCount, getSale: getSale,
    updateSale: updateSale, removeSale: removeSale, retry: retry,
    saveBillDraft: saveBillDraft, loadBillDraft: loadBillDraft, clearBillDraft: clearBillDraft,
    syncNow: syncNow, isSyncing: isSyncing, lastSyncedAt: lastSyncedAt, onChange: onChange, uuid: uuid
  };

  // ---- topbar wiring: online/offline dot + "N Pending Sync" badge ----
  // Runs on every customer-panel page (not just the billing screen) so the
  // indicator is always visible and a reconnect anywhere triggers auto-sync.
  document.addEventListener('DOMContentLoaded', function () {
    var dot = document.getElementById('connDot');
    var label = document.getElementById('connLabel');
    var syncBtn = document.getElementById('syncNowBtn');
    var countEl = document.getElementById('pendingSyncCount');
    if (!dot && !syncBtn) return; // topbar indicator not present on this page/role

    function paintConn() {
      var on = global.navigator.onLine;
      if (dot) dot.className = 'conn-dot ' + (on ? 'conn-online' : 'conn-offline');
      if (label) label.textContent = on ? 'Online' : 'Offline';
    }
    function paintBadge() {
      getPendingCount().then(function (n) {
        if (!syncBtn) return;
        if (n > 0) { if (countEl) countEl.textContent = n + ' Pending Sync'; syncBtn.classList.remove('d-none'); }
        else { syncBtn.classList.add('d-none'); }
      });
    }
    paintConn();
    paintBadge();
    onChange(paintBadge);
    global.addEventListener('online', function () { paintConn(); syncNow().then(paintBadge); });
    global.addEventListener('offline', paintConn);
    if (syncBtn) syncBtn.addEventListener('click', function () { syncNow(true).then(paintBadge); });
    // Light heartbeat: catches the case where the browser fires no 'online'
    // event (some OS/network stacks are unreliable about it) but the
    // connection is actually back.
    setInterval(function () { paintBadge(); if (global.navigator.onLine) syncNow(); }, 45000);
    if (global.navigator.onLine) setTimeout(function () { syncNow(); }, 1500);
  });
})(window);

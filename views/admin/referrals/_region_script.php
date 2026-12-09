<script>
/**
 * Dependent State -> District (+ parent State Admin) dropdowns for the owner's administrator forms.
 * refRegion({state, district?, parent?, parents?, msg, selectedDistrict?, selectedParent?})
 *  - district: reloaded from /admin/referrals/districts when the state changes (with loading / empty / error text)
 *  - parent:   rebuilt from `parents` ([{id, name, state}]) to only the State Admins of the chosen state
 * The server re-validates every combination; this only stops the owner from choosing an impossible one.
 */
window.refRegion = function (c) {
  var seq = 0;
  // a field hidden for the current role is left alone (it stays disabled, so it is never submitted)
  function visible(el) { return el && el.offsetParent !== null; }
  function say(text, kind) {
    if (!c.msg) return;
    c.msg.textContent = text || '';
    c.msg.className = 'small mt-1 ' + (kind === 'error' ? 'text-danger' : 'text-secondary');
  }
  function fill(sel, items, placeholder, selected) {
    sel.innerHTML = '';
    var o0 = document.createElement('option'); o0.value = ''; o0.textContent = placeholder; sel.appendChild(o0);
    items.forEach(function (x) {
      var o = document.createElement('option'); o.value = x.id; o.textContent = x.name;
      if (String(x.id) === String(selected || '')) o.selected = true;
      sel.appendChild(o);
    });
  }
  function stateName() { var o = c.state.options[c.state.selectedIndex]; return o && o.value ? o.textContent : ''; }
  function parents() {
    if (!c.parent || !c.parents || !visible(c.parent)) return;
    var sid = c.state.value, list = c.parents.filter(function (p) { return String(p.state) === String(sid); });
    fill(c.parent, list, sid ? (list.length ? 'Choose the State Administrator…' : 'None in this state') : 'Choose a state first', c.selectedParent);
    if (list.length === 1) c.parent.value = String(list[0].id);
    c.parent.disabled = !list.length;
    if (sid && !list.length) say('There is no approved State Administrator in ' + stateName() + ' yet. Approve or create one first.', 'error');
  }
  function districts() {
    if (!visible(c.district)) return;
    var sid = c.state.value, mine = ++seq;
    if (!sid) { fill(c.district, [], 'Choose a state first'); c.district.disabled = true; return; }
    fill(c.district, [], 'Loading districts…'); c.district.disabled = true;
    fetch('/admin/referrals/districts?state_id=' + encodeURIComponent(sid), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) {
        if (r.redirected || !(r.headers.get('content-type') || '').includes('application/json')) throw new Error('session');
        return r.json().then(function (j) { if (!r.ok) throw new Error(j.error || 'failed'); return j; });
      })
      .then(function (list) {
        if (mine !== seq) return; // an older request finished after a newer one
        fill(c.district, list, list.length ? 'Choose the district…' : 'No districts', c.selectedDistrict);
        c.district.disabled = !list.length;
        if (!list.length) say('No active districts are set up for ' + stateName() + '. Add them under Geography.', 'error');
      })
      .catch(function (e) {
        if (mine !== seq) return;
        fill(c.district, [], 'Could not load districts');
        say(e.message === 'session' ? 'Your session has expired. Refresh the page and sign in again.' : 'Districts could not be loaded. Check your connection and choose the state again.', 'error');
      });
  }
  function changed() { say(''); parents(); districts(); c.selectedDistrict = null; c.selectedParent = null; }
  c.state.addEventListener('change', changed);
  c.refresh = function () { say(''); parents(); if (c.district && c.district.options.length <= 1) districts(); };
  c.refresh();
  return c;
};
</script>

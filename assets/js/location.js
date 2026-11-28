/* Rapido-style location picker: the pin stays in the middle, you move the map under it.
   The address and the saved latitude / longitude follow the pin. */
(function () {
  var wrap = document.getElementById('loc-field');
  if (!wrap || typeof L === 'undefined') return;

  var input = document.getElementById('location');
  var list = document.getElementById('loc-suggest');
  var gpsBtn = document.getElementById('loc-gps');
  var statusEl = document.getElementById('loc-status');
  var latEl = document.getElementById('lat'), lngEl = document.getElementById('lng');
  var mapEl = document.getElementById('loc-map');
  var searchWrap = wrap.querySelector('.loc-search'), actions = wrap.querySelector('.loc-actions');
  var NOMINATIM = 'https://nominatim.openstreetmap.org/';
  var INDIA = [22.9734, 78.6569], MIN_ZOOM = 12;

  /* ---------- map, layers, controls ---------- */
  var street = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
  });
  var sat = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', { maxZoom: 19, attribution: 'Tiles &copy; Esri' });
  var map = L.map('loc-map', { scrollWheelZoom: false, touchZoom: 'center', doubleClickZoom: 'center', zoomControl: false, layers: [street] }).setView(INDIA, 5);
  L.control.zoom({ position: 'topleft' }).addTo(map);
  L.control.layers({ 'Street': street, 'Satellite': sat }, null, { collapsed: true }).addTo(map);
  L.control.scale({ imperial: false, position: 'bottomleft' }).addTo(map);
  map.on('baselayerchange', function (e) { mapEl.classList.toggle('is-sat', e.name === 'Satellite'); });

  function button(pos, cls, html, title, fn) {
    var C = L.Control.extend({ options: { position: pos }, onAdd: function () {
      var a = L.DomUtil.create('a', cls + ' leaflet-bar'); a.href = '#'; a.title = title; a.setAttribute('role', 'button'); a.innerHTML = html;
      L.DomEvent.disableClickPropagation(a);
      L.DomEvent.on(a, 'click', function (e) { L.DomEvent.preventDefault(e); fn(); });
      return a;
    } });
    map.addControl(new C());
  }
  button('topleft', 'loc-fs', '&#x26F6;', 'Full screen', function () { toggleFull(); });
  button('bottomright', 'loc-locate', '&#x1F3AF;', 'Use my current location', function () { gpsBtn.click(); });

  /* The fixed centre pin and the address card */
  var cp = document.createElement('div');
  cp.className = 'loc-center'; cp.setAttribute('aria-hidden', 'true');
  cp.innerHTML = '<span class="loc-center-dot"></span><span class="loc-center-pin"></span>';
  mapEl.appendChild(cp);
  var chip = document.createElement('div');
  chip.className = 'loc-chip';
  chip.innerHTML = '<div class="loc-chip-text"><small>Pin location</small><strong>Move the map to place the pin</strong></div><button type="button" class="btn btn-small loc-confirm">Confirm</button>';
  mapEl.appendChild(chip);
  L.DomEvent.disableClickPropagation(chip); L.DomEvent.disableScrollPropagation(chip);
  var chipText = chip.querySelector('strong');
  chip.querySelector('.loc-confirm').addEventListener('click', function () { toggleFull(false); });
  function setChip(t) { chipText.textContent = t || 'Move the map to place the pin'; }
  function setStatus(t) { statusEl.textContent = t || ''; }

  function toggleFull(force) {
    var on = typeof force === 'boolean' ? force : !mapEl.classList.contains('full');
    if (on === mapEl.classList.contains('full')) return;
    mapEl.classList.toggle('full', on);
    document.documentElement.style.overflow = on ? 'hidden' : '';
    if (on) { mapEl.insertBefore(searchWrap, mapEl.firstChild); map.scrollWheelZoom.enable(); }
    else { wrap.insertBefore(searchWrap, actions); map.scrollWheelZoom.disable(); }
    L.DomEvent.disableClickPropagation(searchWrap);
    setTimeout(function () { map.invalidateSize(); }, 60);
  }
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && mapEl.classList.contains('full') && list.hidden) toggleFull(false); });

  /* ---------- coordinates + address follow the pin ---------- */
  function setCoords(lat, lng) { latEl.value = lat.toFixed(6); lngEl.value = lng.toFixed(6); }
  function clearCoords() { latEl.value = ''; lngEl.value = ''; }

  function labelFrom(item) {
    var a = item.address || {};
    var place = a.neighbourhood || a.suburb || a.city_district || '';
    var city = a.city || a.town || a.village || a.municipality || a.county || '';
    var state = a.state || a.state_district || '';
    var parts = [];
    [place, city, state].forEach(function (p) { if (p && parts.indexOf(p) === -1) parts.push(p); });
    var label = parts.join(', ');
    if (!label) label = (item.display_name || '').split(',').slice(0, 3).join(',').trim();
    return label.slice(0, 120);
  }

  var seq = 0, revTimer = null, suppress = false;
  function reverse(lat, lng) {
    var my = ++seq;
    setStatus('Finding address…');
    fetch(NOMINATIM + 'reverse?format=jsonv2&addressdetails=1&zoom=18&accept-language=en&lat=' + lat + '&lon=' + lng)
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (my !== seq) return;                       // the pin moved again: ignore this old answer
        if (d && d.address) { input.value = labelFrom(d); setChip(d.display_name); setStatus('Location set'); }
        else { setChip('No address here'); setStatus('No address found here. Move the pin a little.'); }
      })
      .catch(function () { if (my === seq) setStatus('Could not look up the address. Check your connection.'); });
  }

  map.on('movestart', function () { cp.classList.add('moving'); clearTimeout(revTimer); });
  map.on('moveend', function () {
    cp.classList.remove('moving');
    var c = map.getCenter();
    if (map.getZoom() < MIN_ZOOM) { clearCoords(); setChip('Zoom in to choose your exact spot'); setStatus('Zoom in to place the pin on your exact spot.'); return; }
    setCoords(c.lat, c.lng);
    if (suppress) { suppress = false; return; }       // address already known (search result or saved pin)
    clearTimeout(revTimer);
    revTimer = setTimeout(function () { reverse(c.lat, c.lng); }, 350);
  });

  /** Move the map so the pin sits on lat/lng. keepLabel = the text box already has the right address. */
  function goTo(lat, lng, zoom, keepLabel, instant) {
    suppress = !!keepLabel;
    setTimeout(function () { suppress = false; }, 1800);
    if (instant) map.setView([lat, lng], zoom, { animate: false });
    else map.flyTo([lat, lng], zoom, { duration: .8 });
  }

  /* ---------- search with suggestions ---------- */
  var searchTimer = null, searchCtl = null, active = -1, results = [];
  function closeList() { list.hidden = true; list.innerHTML = ''; active = -1; results = []; input.setAttribute('aria-expanded', 'false'); }
  function showList(items) {
    results = items; active = -1; list.innerHTML = '';
    if (!items.length) { closeList(); return; }
    items.forEach(function (it, i) {
      var li = document.createElement('li'); li.setAttribute('role', 'option');
      var main = document.createElement('strong'); main.textContent = labelFrom(it);
      var sub = document.createElement('span'); sub.textContent = it.display_name;
      li.appendChild(main); li.appendChild(sub);
      li.addEventListener('mousedown', function (e) { e.preventDefault(); choose(i); });
      list.appendChild(li);
    });
    list.hidden = false; input.setAttribute('aria-expanded', 'true');
  }
  function choose(i) {
    var it = results[i]; if (!it) return;
    input.value = labelFrom(it); setChip(it.display_name); setStatus('Move the map to fine-tune the pin');
    goTo(parseFloat(it.lat), parseFloat(it.lon), 17, true);
    closeList();
  }
  function search(q) {
    if (searchCtl) searchCtl.abort();
    searchCtl = window.AbortController ? new AbortController() : null;
    fetch(NOMINATIM + 'search?format=jsonv2&addressdetails=1&limit=5&accept-language=en&q=' + encodeURIComponent(q), searchCtl ? { signal: searchCtl.signal } : {})
      .then(function (r) { return r.json(); }).then(showList)
      .catch(function (e) { if (!e || e.name !== 'AbortError') setStatus('Search is not available right now. Move the map instead.'); });
  }
  input.addEventListener('input', function () {
    clearTimeout(searchTimer); clearCoords();
    var q = input.value.trim();
    if (q.length < 3) { closeList(); return; }
    searchTimer = setTimeout(function () { search(q); }, 450);
  });
  input.addEventListener('keydown', function (e) {
    var open = !list.hidden;
    if (e.key === 'ArrowDown' && open) { e.preventDefault(); active = Math.min(active + 1, results.length - 1); mark(); }
    else if (e.key === 'ArrowUp' && open) { e.preventDefault(); active = Math.max(active - 1, 0); mark(); }
    else if (e.key === 'Enter' && open) { e.preventDefault(); choose(active >= 0 ? active : 0); }
    else if (e.key === 'Escape') closeList();
  });
  function mark() { Array.prototype.forEach.call(list.children, function (li, i) { li.classList.toggle('on', i === active); }); }
  input.addEventListener('blur', function () { setTimeout(closeList, 120); });

  /* ---------- current location: blue dot + accuracy circle, pin jumps there ---------- */
  var accCircle = null, dot = null;
  gpsBtn.addEventListener('click', function () {
    if (!navigator.geolocation) { setStatus('Your browser cannot share its location.'); return; }
    if (window.isSecureContext === false) { setStatus('Current location needs a secure (https) page. Search or move the map instead.'); return; }
    setStatus('Getting your location…'); gpsBtn.disabled = true;
    navigator.geolocation.getCurrentPosition(function (pos) {
      gpsBtn.disabled = false;
      var lat = pos.coords.latitude, lng = pos.coords.longitude, acc = Math.round(pos.coords.accuracy || 0);
      if (accCircle) map.removeLayer(accCircle); if (dot) map.removeLayer(dot);
      accCircle = L.circle([lat, lng], { radius: acc, color: '#2563eb', weight: 1, fillOpacity: .12, interactive: false }).addTo(map);
      dot = L.marker([lat, lng], { interactive: false, icon: L.divIcon({ className: '', html: '<div class="loc-gps-dot"></div>', iconSize: [16, 16], iconAnchor: [8, 8] }) }).addTo(map);
      goTo(lat, lng, acc > 1000 ? 14 : 17, false);
      setTimeout(function () {
        setStatus(acc > 1000 ? 'Only an approximate position (about ' + acc + ' m). Move the map until the pin is on your exact spot.'
                             : 'Location set (accurate to about ' + acc + ' m). Move the map to adjust.');
      }, 1500);
    }, function (err) {
      gpsBtn.disabled = false;
      setStatus(err.code === 1 ? 'Location permission was denied. Search or move the map instead.' : 'Could not get your location. Search or move the map instead.');
    }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
  });

  /* ---------- start ---------- */
  var sLat = parseFloat(latEl.value), sLng = parseFloat(lngEl.value);
  if (isFinite(sLat) && isFinite(sLng)) {
    setChip(input.value); goTo(sLat, sLng, 16, true, true);
  } else if (input.value.trim()) {
    fetch(NOMINATIM + 'search?format=jsonv2&limit=1&accept-language=en&q=' + encodeURIComponent(input.value.trim()))
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d && d[0]) { setChip(input.value); goTo(parseFloat(d[0].lat), parseFloat(d[0].lon), 15, true, true); setStatus('Approximate spot. Move the map until the pin is on your exact location.'); }
      }).catch(function () {});
  } else if (navigator.permissions && navigator.permissions.query) {
    navigator.permissions.query({ name: 'geolocation' }).then(function (p) { if (p.state === 'granted') gpsBtn.click(); }).catch(function () {});
  }
  setTimeout(function () { map.invalidateSize(); }, 200);
})();

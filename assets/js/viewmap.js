/* Read-only map on the profile page: the exact saved pin, street / satellite switch. */
(function () {
  var el = document.getElementById('view-map');
  if (!el || typeof L === 'undefined') return;
  var lat = parseFloat(el.getAttribute('data-lat')), lng = parseFloat(el.getAttribute('data-lng'));
  if (!isFinite(lat) || !isFinite(lng)) return;
  var street = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>' });
  var sat = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', { maxZoom: 19, attribution: 'Tiles &copy; Esri' });
  var map = L.map(el, { scrollWheelZoom: false, layers: [street] }).setView([lat, lng], 15);
  L.control.layers({ 'Street': street, 'Satellite': sat }, null, { collapsed: true }).addTo(map);
  L.control.scale({ imperial: false }).addTo(map);
  map.on('baselayerchange', function (e) { el.classList.toggle('is-sat', e.name === 'Satellite'); });
  L.marker([lat, lng], { icon: L.divIcon({ className: 'loc-pin', html: '<span>📍</span>', iconSize: [32, 40], iconAnchor: [16, 38] }) }).addTo(map);
  setTimeout(function () { map.invalidateSize(); }, 250);
})();

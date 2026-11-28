<?php
/* Map location picker (Rapido style: fixed centre pin, move the map): search box with suggestions, "use my
   current location" button, and a map with a draggable pin.
   Expects $val (closure from profile.php). Needs assets/js/location.js. */
?>
<div class="loc-field" id="loc-field">
  <label for="location">Location (city, state)</label>
  <input type="hidden" name="lat" id="lat" value="<?= $val('lat') ?>">
  <input type="hidden" name="lng" id="lng" value="<?= $val('lng') ?>">
  <div class="loc-search">
    <span class="loc-icon" aria-hidden="true">📍</span>
    <input type="text" id="location" name="location" maxlength="120" value="<?= $val('location') ?>"
           placeholder="Search your city or area" autocomplete="off" required minlength="2" data-label="your location"
           role="combobox" aria-expanded="false" aria-controls="loc-suggest">
    <ul class="loc-suggest" id="loc-suggest" role="listbox" hidden></ul>
  </div>
  <div class="loc-actions">
    <button type="button" class="btn btn-ghost btn-small" id="loc-gps">🎯 Use my current location</button>
    <span class="muted small" id="loc-status" aria-live="polite"></span>
  </div>
  <div class="loc-map" id="loc-map" aria-label="Map"></div>
  <p class="muted small loc-help">Move the map so the pin sits on your exact spot. The address updates by itself.</p>
</div>

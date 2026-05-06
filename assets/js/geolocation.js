/* ===================================================
 * geolocation.js
 * Wraps the browser's Geolocation API + Haversine
 * distance calculator from the office.
 * =================================================== */

const Geo = (() => {

  /* Returns distance in METERS between two lat/lng points */
  function haversine(lat1, lng1, lat2, lng2) {
    const R = 6371000; // earth radius (m)
    const toRad = (d) => d * Math.PI / 180;
    const dLat = toRad(lat2 - lat1);
    const dLng = toRad(lng2 - lng1);
    const a = Math.sin(dLat/2)**2 +
              Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) *
              Math.sin(dLng/2)**2;
    return Math.round(2 * R * Math.asin(Math.sqrt(a)));
  }

  /* Get current GPS position with timeout fallback */
  function getPosition(opts = {}) {
    return new Promise((resolve, reject) => {
      if (!('geolocation' in navigator)) {
        reject(new Error('Geolocation not supported'));
        return;
      }
      navigator.geolocation.getCurrentPosition(
        (pos) => resolve({
          lat: pos.coords.latitude,
          lng: pos.coords.longitude,
          accuracy: pos.coords.accuracy
        }),
        (err) => reject(err),
        Object.assign({
          enableHighAccuracy: true,
          timeout: 15000,
          maximumAge: 0
        }, opts)
      );
    });
  }

  return { haversine, getPosition };
})();

/* ===================================================
 * camera.js
 * Front-camera selfie helper.
 *
 * Mobile browsers ONLY expose `navigator.mediaDevices`
 * in a secure context — i.e. https:// or http://localhost.
 * Plain http:// over a LAN IP (e.g. 192.168.x.x) returns
 * `undefined`, which is the "Cannot read properties of
 * undefined (reading 'getUserMedia')" error.
 * =================================================== */

const Cam = (() => {
  let stream = null;

  /* Returns null if camera should work, or a human-readable string
   * explaining why it won't. */
  function diagnose() {
    if (!('mediaDevices' in navigator) || !navigator.mediaDevices ||
        typeof navigator.mediaDevices.getUserMedia !== 'function') {
      const isSecure = window.isSecureContext;
      const isLocal  = ['localhost', '127.0.0.1', '::1'].includes(location.hostname);
      const proto    = location.protocol;
      if (proto === 'http:' && !isLocal && !isSecure) {
        return 'Camera blocked: this page is loaded over HTTP from a network ' +
               'address (' + location.host + '). Mobile browsers only allow ' +
               'the camera on https:// or on localhost. Please open this URL ' +
               'over HTTPS (see README for setup).';
      }
      if (proto === 'file:') {
        return 'Camera blocked: cannot use the camera when the page is ' +
               'opened directly from a file. Open the page through a web server.';
      }
      return 'Camera not available in this browser. Please use a recent ' +
             'version of Chrome, Edge, Safari, or Firefox.';
    }
    return null;
  }

  function _legacyGetUserMedia(constraints) {
    const legacy = navigator.getUserMedia ||
                   navigator.webkitGetUserMedia ||
                   navigator.mozGetUserMedia ||
                   navigator.msGetUserMedia;
    if (!legacy) return Promise.reject(new Error('getUserMedia not supported'));
    return new Promise((resolve, reject) =>
      legacy.call(navigator, constraints, resolve, reject));
  }

  async function start(videoEl) {
    stop();
    const why = diagnose();
    if (why) throw new Error(why);

    const constraints = {
      video: {
        facingMode: 'user',
        width:  { ideal: 640 },
        height: { ideal: 480 }
      },
      audio: false
    };

    try {
      stream = await navigator.mediaDevices.getUserMedia(constraints);
    } catch (err) {
      try {
        stream = await _legacyGetUserMedia(constraints);
      } catch (e2) {
        const name = err && err.name;
        if (name === 'NotAllowedError' || name === 'PermissionDeniedError') {
          throw new Error('Camera permission denied. Please allow camera access in your browser settings.');
        }
        if (name === 'NotFoundError' || name === 'DevicesNotFoundError') {
          throw new Error('No camera found on this device.');
        }
        if (name === 'NotReadableError' || name === 'TrackStartError') {
          throw new Error('Camera is in use by another app. Please close the other app and retry.');
        }
        if (name === 'OverconstrainedError') {
          throw new Error('No camera matches the required settings.');
        }
        throw err;
      }
    }

    videoEl.srcObject = stream;
    await videoEl.play();
    return true;
  }

  function stop() {
    if (stream) {
      stream.getTracks().forEach((t) => t.stop());
      stream = null;
    }
  }

  function snap(videoEl, canvasEl, mirror = true) {
    const w = videoEl.videoWidth  || 640;
    const h = videoEl.videoHeight || 480;
    canvasEl.width  = w;
    canvasEl.height = h;
    const ctx = canvasEl.getContext('2d');
    if (mirror) {
      ctx.translate(w, 0);
      ctx.scale(-1, 1);
    }
    ctx.drawImage(videoEl, 0, 0, w, h);
    return canvasEl.toDataURL('image/jpeg', 0.78);
  }

  return { start, stop, snap, diagnose };
})();

/* ===================================================
 * offline-store.js
 * IndexedDB-backed queue for offline clock records.
 * Each item:
 *  { id, payload (object including base64 photo), createdAt, tries }
 * =================================================== */

const Store = (() => {
  const DB_NAME = 'miro_attendance_db';
  const STORE   = 'queue';
  let dbp = null;

  function open() {
    if (dbp) return dbp;
    dbp = new Promise((resolve, reject) => {
      const req = indexedDB.open(DB_NAME, 1);
      req.onupgradeneeded = (e) => {
        const db = e.target.result;
        if (!db.objectStoreNames.contains(STORE)) {
          db.createObjectStore(STORE, { keyPath: 'id', autoIncrement: true });
        }
      };
      req.onsuccess = () => resolve(req.result);
      req.onerror   = () => reject(req.error);
    });
    return dbp;
  }

  async function add(payload) {
    const db = await open();
    return new Promise((resolve, reject) => {
      const tx = db.transaction(STORE, 'readwrite');
      tx.objectStore(STORE).add({ payload, createdAt: Date.now(), tries: 0 });
      tx.oncomplete = () => resolve();
      tx.onerror    = () => reject(tx.error);
    });
  }

  async function all() {
    const db = await open();
    return new Promise((resolve, reject) => {
      const out = [];
      const tx  = db.transaction(STORE, 'readonly');
      tx.objectStore(STORE).openCursor().onsuccess = (e) => {
        const cur = e.target.result;
        if (cur) { out.push(cur.value); cur.continue(); }
        else      resolve(out);
      };
      tx.onerror = () => reject(tx.error);
    });
  }

  async function remove(id) {
    const db = await open();
    return new Promise((resolve, reject) => {
      const tx = db.transaction(STORE, 'readwrite');
      tx.objectStore(STORE).delete(id);
      tx.oncomplete = () => resolve();
      tx.onerror    = () => reject(tx.error);
    });
  }

  async function bumpTries(id) {
    const db = await open();
    return new Promise((resolve) => {
      const tx = db.transaction(STORE, 'readwrite');
      const os = tx.objectStore(STORE);
      const r  = os.get(id);
      r.onsuccess = () => {
        const item = r.result;
        if (item) { item.tries++; os.put(item); }
        resolve();
      };
    });
  }

  async function count() {
    return (await all()).length;
  }

  return { add, all, remove, bumpTries, count };
})();

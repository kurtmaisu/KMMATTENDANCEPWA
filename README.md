# MIRO KEMAMAN — Attendance System

Staff attendance system with GPS geofencing, mandatory selfie, offline support (PWA), and admin dashboard.

**Tech stack:** PHP 7.4+ / MySQL / Bootstrap 5 / Vanilla JS PWA (Service Worker + IndexedDB)

---

## Folder Structure

```
MIRO KEMAMAN - ATTENDANCE SYSTEM/
├── index.html              ← staff PWA (clock in/out + leave application)
├── manifest.json           ← PWA manifest
├── service-worker.js       ← offline cache + background sync
├── offline.html            ← offline fallback page
├── database.sql            ← MySQL schema + seed data (run first)
├── migration_leave.sql     ← leave + supervisor migration (run after)
├── README.md
├── icons/
│   ├── icon-192.png
│   └── icon-512.png
├── assets/
│   ├── css/style.css
│   └── js/
│       ├── app.js          ← main staff app
│       ├── camera.js       ← selfie helper
│       ├── geolocation.js  ← GPS + Haversine distance
│       ├── offline-store.js← IndexedDB queue
│       └── leave.js        ← staff leave application screen
├── api/                    ← PHP REST endpoints (called by PWA)
│   ├── config.php          ← DB credentials + helpers
│   ├── login.php           ← Staff ID lookup
│   ├── settings.php        ← serves company GPS/radius/working hours
│   ├── clock.php           ← receives IN/OUT records (live & queued)
│   ├── leave_helpers.php   ← shared leave-balance / MC upload helpers
│   ├── leave_apply.php     ← staff submit a leave request
│   ├── leave_balance.php   ← compute remaining balance
│   └── leave_my.php        ← list own applications + status
├── admin/                  ← Admin dashboard (PHP/Bootstrap)
│   ├── index.php           ← admin login
│   ├── dashboard.php       ← stats + recent activity + on-leave today
│   ├── attendance.php      ← attendance records + CSV export + photo viewer
│   ├── leave.php           ← all leave requests + filters + admin override
│   ├── entitlements.php    ← per-staff yearly entitlements + bulk set
│   ├── staff.php           ← add/edit/delete staff + supervisor + PIN reset
│   ├── settings.php        ← company GPS, radius, working hours, change password
│   ├── logout.php
│   └── includes/
│       ├── auth.php
│       ├── header.php
│       └── footer.php
├── supervisor/             ← Supervisor portal (separate login)
│   ├── index.php           ← Staff ID + PIN login
│   ├── dashboard.php       ← pending approvals (their team only)
│   ├── history.php         ← team leave history with filters
│   ├── logout.php
│   └── includes/
│       ├── auth.php
│       ├── header.php
│       └── footer.php
└── uploads/
    ├── .htaccess           ← blocks PHP execution
    ├── photos/             ← selfie JPGs (created on first upload)
    └── mc/                 ← Medical Certificate uploads (created on first upload)
```

---

## Setup with XAMPP

1. **Copy** the whole `MIRO KEMAMAN - ATTENDANCE SYSTEM` folder into XAMPP's web root:

   ```
   C:\xampp\htdocs\miro-attendance\
   ```

   (Rename to `miro-attendance` to avoid spaces in the URL.)

2. **Start Apache + MySQL** in the XAMPP Control Panel.

3. **Create the database**: open <http://localhost/phpmyadmin> →
   Import → choose `database.sql` → Go.

   Then **import `migration_leave.sql`** the same way (this adds supervisor
   columns, leave tables, and default entitlements).

   This creates the `miro_attendance` database, all tables, the default admin
   account, sample staff, and default settings (including your company GPS:
   `3.81897, 103.31242`, radius 100 m, work hours 08:00–17:00, default
   entitlements: 14 annual / 14 sick / 60 hospitalisation days per year).

4. **(Optional)** Edit `api/config.php` if your MySQL user/password aren't the
   XAMPP defaults (`root` / blank).

5. **Open the apps**:
   - Staff PWA:    <http://localhost/miro-attendance/>
   - Admin:        <http://localhost/miro-attendance/admin/>
   - Supervisor:   <http://localhost/miro-attendance/supervisor/>

   Default admin login: **`admin` / `admin123`** — change this immediately
   in *Settings → Change My Password*.

---

## Mobile Use — IMPORTANT (camera + GPS need HTTPS)

If you open the app on a phone over plain `http://192.168.x.x/...` you will
see this error:

> Camera blocked: this page is loaded over HTTP from a network address.
> Mobile browsers only allow the camera on https:// or on localhost.

This is enforced by Chrome / Safari / Firefox on every modern phone — there
is no way around it without HTTPS. Pick **ONE** of the three options below.

### Option A — Easiest: ngrok tunnel (5 minutes, no XAMPP changes)

1. Download ngrok: <https://ngrok.com/download>, unzip, sign up for the free
   account, copy your auth token.
2. In a terminal:
   ```
   ngrok config add-authtoken YOUR_TOKEN_HERE
   ngrok http 80
   ```
3. ngrok prints something like `https://ab12-cd34.ngrok-free.app` — open
   THAT URL on the phone (it ends in `/miro-attendance/`). Camera + GPS work
   immediately.

Use this for quick demos and remote testing. The URL changes every time
unless you have a paid plan.

### Option B — Best for daily office use: enable HTTPS in XAMPP (one-time, ~10 minutes)

XAMPP ships with HTTPS pre-configured on port **443**, you only need to
generate a fresh certificate that includes your PC's LAN IP.

#### B.1 — XAMPP on Linux (Debian/Ubuntu)

1. **Find your PC's LAN IP**:
   ```bash
   hostname -I | awk '{print $1}'
   ```
   (e.g. `192.168.1.50`)

2. **Create a SAN config**:
   ```bash
   sudo tee /opt/lampp/etc/san.cnf > /dev/null << 'EOF'
   [req]
   distinguished_name = req_distinguished_name
   x509_extensions    = v3_req
   prompt             = no

   [req_distinguished_name]
   CN = 192.168.1.50

   [v3_req]
   basicConstraints = critical, CA:FALSE
   keyUsage         = critical, digitalSignature, keyEncipherment
   extendedKeyUsage = serverAuth
   subjectAltName   = @alt_names

   [alt_names]
   IP.1  = 192.168.1.50
   DNS.1 = localhost
   EOF
   ```
   **Note:** the `basicConstraints = critical, CA:FALSE` line is REQUIRED.
   Without it OpenSSL marks the cert as a CA certificate (CA:TRUE), and modern
   mobile browsers reject CA certs as server certs with "this site can't
   provide a secure connection".

3. **Auto-replace the IP placeholder with your real IP**:
   ```bash
   sudo sed -i "s/192.168.1.50/$(hostname -I | awk '{print $1}')/g" /opt/lampp/etc/san.cnf
   ```

4. **Back up the existing cert and generate a new one**:
   ```bash
   sudo cp /opt/lampp/etc/ssl.crt/server.crt /opt/lampp/etc/ssl.crt/server.crt.bak
   sudo cp /opt/lampp/etc/ssl.key/server.key /opt/lampp/etc/ssl.key/server.key.bak

   sudo /opt/lampp/bin/openssl req -x509 -nodes -newkey rsa:2048 \
        -keyout /opt/lampp/etc/ssl.key/server.key \
        -out    /opt/lampp/etc/ssl.crt/server.crt \
        -days 3650 \
        -config /opt/lampp/etc/san.cnf -extensions v3_req
   ```

5. **Restart XAMPP**:
   ```bash
   sudo /opt/lampp/lampp restart
   ```

6. **Open firewall port 443** if `ufw` is active:
   ```bash
   sudo ufw allow 443/tcp
   ```

7. **Verify**:
   ```bash
   sudo /opt/lampp/lampp status      # Apache should be "running"
   ss -ltn | grep ':443'              # should show LISTEN on 0.0.0.0:443
   ```

8. On the phone: <https://YOUR_LAN_IP/miro-attendance/>
   First-time warning → *Advanced* → *Proceed to ... (unsafe)*. From then on,
   camera + GPS work normally.

#### B.2 — XAMPP on Windows

1. **Find your PC's LAN IP**: open Command Prompt → `ipconfig` → "IPv4 Address".

2. **Create** `C:\xampp\apache\conf\san.cnf`:
   ```
   [req]
   distinguished_name = req_distinguished_name
   x509_extensions    = v3_req
   prompt             = no

   [req_distinguished_name]
   CN = 192.168.1.50

   [v3_req]
   basicConstraints = critical, CA:FALSE
   keyUsage         = critical, digitalSignature, keyEncipherment
   extendedKeyUsage = serverAuth
   subjectAltName   = @alt_names

   [alt_names]
   IP.1  = 192.168.1.50
   DNS.1 = localhost
   ```
   (Replace `192.168.1.50` with YOUR IP, both lines. The `CA:FALSE` line is
   REQUIRED — without it mobile browsers reject the cert.)

3. **Generate the certificate** (Command Prompt as Administrator):
   ```
   cd C:\xampp\apache
   bin\openssl req -x509 -nodes -newkey rsa:2048 ^
     -keyout conf\ssl.key\server.key ^
     -out    conf\ssl.crt\server.crt ^
     -days 3650 -config conf\san.cnf -extensions v3_req
   ```

4. **Restart Apache** in the XAMPP Control Panel.

5. On the phone: `https://YOUR_LAN_IP/miro-attendance/` → tap *Advanced → Proceed*.

#### Optional — make the warning go away

Install the generated `server.crt` on each phone:
- **Android**: Settings → Security → Encryption & credentials → Install a certificate → CA certificate → pick `server.crt`.
- **iOS**: AirDrop / email the `.crt` to the phone, open it, install profile, then Settings → General → About → Certificate Trust Settings → enable for that cert.

### Option C — Single-device testing only: Chrome flag

On the phone's Chrome browser, open
`chrome://flags/#unsafely-treat-insecure-origin-as-secure`, add your URL
(e.g. `http://192.168.1.50/miro-attendance`), enable, restart Chrome.
This works for one device at a time — fine for testing, not for staff rollout.

---

## Install as PWA (on phone)

1. Open the staff URL in Chrome on the phone.
2. Menu → **Add to Home screen**.
3. Launch from the home screen — it runs full-screen and works **offline**.

---

## How it Works

### Clock In / Out flow (staff)

1. Staff types their **Staff ID** → fetches their record from `api/login.php`.
2. PWA opens the **front camera** and waits for a selfie (mandatory).
3. PWA reads **GPS** with `navigator.geolocation`.
   - If inside the radius (Haversine < 100 m): location label = `MIRO COMPANY`
   - If outside: label = `OUTSIDE OFFICE (lat, lng)`
   - If GPS fails / denied: label = `GPS COORDINATE NOT AVAILABLE`
4. Staff optionally enters **remarks** and taps **CLOCK IN** or **CLOCK OUT**.
5. Record posted to `api/clock.php`. If the network is down, it's stored in
   **IndexedDB** and replayed when `online` event fires (or the user reopens the
   app, or the browser fires a background sync).

### Late detection

`is_late` is set automatically on `IN` records when the clock time exceeds
`work_start_time + late_grace_min` from the settings table.

### Admin dashboard

- **Dashboard** — counts of: active staff, in office now, outside office,
  late, clocked out, not clocked in yet (today), pending leave requests,
  on leave today. Plus a live feed and an "On Leave Today" list.
- **Attendance** — full searchable table with date / staff / type / status
  filters, CSV export, and a photo modal viewer.
- **Leave Requests** — see every request, filter by staff/type/status/date,
  view the MC, and override (approve/reject/cancel/reopen) any request.
- **Leave Entitlements** — per-year per-staff entitlement grid (annual /
  sick / hospitalisation), with a bulk-set form to apply the same numbers
  to all active staff in one click.
- **Staff** — add / edit / delete / search staff (CRUD), assign supervisor,
  toggle "is supervisor" (auto-generates a 6-digit PIN), reset PIN.
- **Settings** — company name, lat/lng, radius, work start/finish, late grace,
  and admin password change.

### Leave Module

**Workflow**

1. Staff opens the PWA → *Leave Application* button.
2. Staff sees their balance (Annual / Sick / Hospitalisation for the year).
3. Staff picks **type** (Annual / Emergency / Sick / Hospitalisation),
   **day type** (Full / Half-AM / Half-PM), **dates**, and **reason**.
4. For **Sick Leave**, an MC file (image or PDF, ≤ 5 MB) is **mandatory**.
5. Submit → status `PENDING`, the request is routed to the staff's
   assigned supervisor (snapshot at submission time).
6. Supervisor logs into `/supervisor/` with their Staff ID + PIN, sees
   only their team's pending requests, approves or rejects with optional
   remarks.
7. Admin can override any decision in `admin/leave.php`.
8. Staff sees the updated status (and supervisor remarks) on the same
   *Leave Application* screen.

**Balance rules**

- Annual + Emergency leave both deduct from the **annual** bucket.
- Sick leave deducts from the **sick** bucket; MC always required.
- Hospitalisation leave deducts from the **hospitalisation** bucket.
- Both `APPROVED` and `PENDING` requests count as "used" — staff cannot
  over-book the same balance with overlapping pending requests.
- Half-day = 0.5 days. Full-day uses inclusive calendar-day count
  (weekend handling can be added later if needed).
- If no per-staff entitlement row exists for the year, system falls back
  to the defaults set in *Settings* (14 / 14 / 60).

**Supervisor PIN**

When admin toggles "Make this person a supervisor" or clicks the *Reset PIN*
key icon, a fresh 6-digit PIN is generated and shown **once** in a yellow
banner — write it down and pass it to the supervisor. The hashed PIN is
stored in `staff.pin_hash`. Demoting a supervisor clears the PIN.

---

## Security Notes

- The `uploads/` folder ships with an `.htaccess` that blocks PHP execution.
- All admin forms include CSRF tokens. Admin passwords are hashed with bcrypt.
- Photos are saved as `STAFFID_YYYYMMDD_HHMMSS_random.jpg`.
- Staff log in by ID only (per requirement). Mandatory selfie + GPS act as
  proof-of-attendance and prevent buddy punching. If you ever want to
  upgrade to ID + PIN, add a `pin_hash` column to `staff` and check it in
  `api/login.php`.

---

## Quick Test Without a Phone

1. Browse to `http://localhost/miro-attendance/` in **desktop Chrome**.
2. Use one of the seeded staff IDs: **`1001`**, **`1002`**, or **`1003`**.
3. Allow camera + location prompts.
4. To simulate "Outside office": Chrome DevTools → ⋮ → More tools →
   Sensors → Location → "Other..." and set lat/lng far from the company.
5. To simulate offline: DevTools → Network → throttling → Offline. Clock in;
   the record queues. Switch back to "No throttling" and watch it sync.

---

## License

Internal use for MIRO KEMAMAN. © 2026.

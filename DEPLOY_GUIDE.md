# Deploy WMS Online (Access From Mobile Anywhere — No PC / No XAMPP)

This guide gets WMS live on a permanent HTTPS URL so you and your supervisors can open it on any phone (4G/5G/Wi-Fi) 24/7.

---

## Step 1: Push This Project to GitHub

1. Create a new **private** repository on https://github.com/new (for example `wms-wages`). Do **not** check "Add a README".
2. Open PowerShell in `C:\xampp\htdocs\sitewage-laravel` and push your code:
   ```powershell
   git remote add origin https://github.com/<YOUR-USERNAME>/wms-wages.git
   git branch -M main
   git push -u origin main
   ```
   *(If `git` asks for your name/email first, run `git config --global user.name "Your Name"` and `git config --global user.email "you@example.com"`.)*

---

## Step 2A: Deploy on Railway (Recommended — Persistent Volume Included on Starter)

1. Go to https://railway.app and sign in with GitHub.
2. Click **New Project → Deploy from GitHub repo** and select your `wms-wages` repository (Railway detects `Dockerfile` and `railway.json` automatically).
3. Open your service → **Variables** tab and add:
   - `APP_NAME` = `WMS`
   - `APP_ENV` = `production`
   - `APP_DEBUG` = `false`
   - `APP_KEY` = *(paste a generated key from running `php artisan key:generate --show` on your PC)*
   - `APP_TIMEZONE` = `Asia/Kuala_Lumpur`
   - `DB_CONNECTION` = `sqlite`
   - `SESSION_SECURE_COOKIE` = `true`
   - `WMS_ADMIN_NAME` = `Administrator`
   - `WMS_ADMIN_EMAIL` = *(your admin login email)*
   - `WMS_ADMIN_PASSWORD` = *(your admin password, minimum 12 characters)*
   - *(Optional)* `WMS_SUPERVISOR_NAME`, `WMS_SUPERVISOR_EMAIL`, `WMS_SUPERVISOR_PASSWORD`
4. Open the **Volumes** tab (or click **+ Add Volume**) and mount a volume at:
   - Mount Path: **`/data`**
   - WMS automatically stores both `database.sqlite` and uploaded worker/activity photos in `/data` so nothing is ever lost on redeploy.
5. Open **Settings → Networking → Generate Domain** to get your permanent HTTPS link (e.g. `https://wms-wages-production.up.railway.app`).

---

## Step 2B: Deploy on Render (Blueprint One-Click)

1. Go to https://render.com and sign in with GitHub.
2. Click **New → Blueprint**, select your `wms-wages` repository, and Render will load `render.yaml` automatically.
3. Fill in the prompted environment variables:
   - `WMS_ADMIN_EMAIL` = *(your admin login email)*
   - `WMS_ADMIN_PASSWORD` = *(minimum 12 characters)*
4. Click **Apply**. Render builds the Docker image and gives you a live `https://wms-wages-management.onrender.com` URL.
5. **For permanent production data on Render:** Attach a Render **Persistent Disk** mounted at `/data` (paid web service plan), or attach a managed database and set `DB_CONNECTION=pgsql` + `DATABASE_URL` (or `DB_CONNECTION=mysql` + `DB_URL`).

---

## Step 3: Install on Mobile Phone

1. Open your live `https://...` URL on Android Chrome or iPhone Safari and sign in with `WMS_ADMIN_EMAIL` / `WMS_ADMIN_PASSWORD`.
2. Tap **Add to Home Screen** (Android: **⋮ → Install app / Add to Home screen**; iPhone: **Share → Add to Home Screen**).
3. For native/custom mobile apps, your Mobile API Base URL is `https://<YOUR-DOMAIN>/api/v1` (see `MOBILE_API_GUIDE.md`).

### Creating Additional Supervisor Accounts Later
In your Railway/Render service shell, run:
```sh
php artisan sitewage:create-user supervisor@company.com --role=supervisor
```

# WMS Mobile API & Standalone Access Guide

This system can run **without XAMPP** (using standalone SQLite + PHP's built-in server or Docker) and provides a full Bearer-token REST API under `/api/v1` for mobile apps.

---

## 1. Run Without XAMPP (Local PC + Mobile on Same Wi-Fi)

XAMPP Apache and MySQL are **no longer required**. The database now lives in `database/database.sqlite`.

1. Double-click **`start-wms.bat`** (or run `powershell -ExecutionPolicy Bypass -File start-wms.ps1`).
2. The script automatically runs migrations and prints:
   - **This PC:** `http://127.0.0.1:8000`
   - **Mobile (Wi-Fi):** `http://<YOUR-PC-IP>:8000`
   - **Mobile API Base URL:** `http://<YOUR-PC-IP>:8000/api/v1`
3. Open the **Mobile (Wi-Fi)** URL in Chrome (Android) or Safari (iPhone) and tap **Add to Home Screen** to install WMS as a full-screen mobile app.

> **Windows Firewall tip:** If your phone cannot reach port `8000` on Wi-Fi (especially if Windows marked your Wi-Fi as a **Public** network), run PowerShell as Administrator:
> ```powershell
> New-NetFirewallRule -DisplayName "WMS Server 8000" -Direction Inbound -Protocol TCP -LocalPort 8000 -Action Allow -Profile Private,Public
> ```

---

## 2. Access From Mobile Anywhere (4G / 5G / Outside Wi-Fi)

### Option A — Instant public HTTPS link with Cloudflare Tunnel
With `start-wms.bat` running on port `8000`, run:
```powershell
cloudflared tunnel --url http://127.0.0.1:8000
```
Cloudflare outputs an HTTPS URL you can open directly on any mobile phone or use as your mobile API base URL.

### Option B — Always-online cloud hosting (Docker / Render / Railway / Fly.io)
A ready-to-use `Dockerfile`, `docker/start.sh`, and `render.yaml` are included. Deploy the repository as a Docker web service (mount persistent storage at `/var/www/html/database` and `/var/www/html/storage/app/private` for production data retention).

---

## 3. Mobile REST API (`/api/v1`)

All protected endpoints expect:
- `Accept: application/json`
- `Content-Type: application/json`
- `Authorization: Bearer <token>`

### Authentication
| Method | Endpoint | Auth | Description |
| --- | --- | --- | --- |
| `GET` | `/api/v1/health` | Public | Health check |
| `POST` | `/api/v1/login` | Public | Exchange `{ email, password, device_name? }` for a 30-day Bearer token |
| `GET` | `/api/v1/me` | Bearer | Current authenticated user |
| `POST` | `/api/v1/logout` | Bearer | Revoke current device token |
| `POST` | `/api/v1/logout-all` | Bearer | Revoke all tokens for this user |

### Workspace, Projects, Workers & Reports
| Method | Endpoint | Role | Description |
| --- | --- | --- | --- |
| `GET` | `/api/v1/meta` | Any | Valid work categories, regular time slots, today's date, user |
| `GET` | `/api/v1/workspace` | Any | Full bootstrap payload (`workers`, `reports`, `projects`, `categories`, `slots`) |
| `GET` | `/api/v1/projects` | Any | List projects with worker counts |
| `POST` | `/api/v1/projects` | Admin | Create a project `{ "name": "..." }` |
| `GET` | `/api/v1/workers` | Any | List workers (optional `?project=Site%20Office`) |
| `POST` | `/api/v1/workers` | Admin | Register worker (`id`, `name`, `role`, `project`, `rate`, `ot`, optional `profilePhoto` base64 data URI) |
| `PUT` | `/api/v1/workers/{id}` | Admin | Update worker details / optional `profilePhoto` or `removePhoto: true` |
| `PUT` | `/api/v1/workers/{worker}/photo` | Admin | Update or remove only the worker's profile picture |
| `GET` | `/api/v1/workers/{worker}/photo` | Any | Fetch worker profile picture image |
| `GET` | `/api/v1/reports` | Any | List visible reports (`?date=`, `?month=`, `?project=`, `?worker=`, `?category=`, `?search=`) |
| `GET` | `/api/v1/reports/{id}` | Any | Single report details |
| `POST` | `/api/v1/reports` | Any | Submit daily report with tasks and required slot photos |
| `PUT` | `/api/v1/reports/{id}` | Any | Update existing report |
| `DELETE` | `/api/v1/reports/{id}` | Any | Delete report |
| `GET` | `/api/v1/monthly-summary` | Admin | Monthly wages & work breakdown (`?month=2026-12&project=Site%20Office&worker=W005`) |
| `GET` | `/api/v1/photos/{photo}` | Any | Fetch work activity evidence image |

### Example: Login & Load Workspace
```bash
curl -X POST http://127.0.0.1:8000/api/v1/login \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"email":"admin@sitewage.test","password":"YOUR_PASSWORD","device_name":"My Phone"}'
```

```bash
curl http://127.0.0.1:8000/api/v1/workspace \
  -H "Accept: application/json" \
  -H "Authorization: Bearer wms_YOUR_TOKEN_HERE"
```

### Example: Submit Daily Work Report
```json
{
  "worker": "W001",
  "project": "Hospital Pulau Pinang",
  "date": "2026-12-24",
  "pic": "Supervisor Name",
  "photos": [],
  "tasks": [
    {
      "start": "08:00",
      "end": "10:00",
      "category": "Housekeeping",
      "detail": "Cleared site walkways and waste bins",
      "remarks": "Completed",
      "ot": false,
      "photos": [
        {
          "name": "slot1.jpg",
          "data": "data:image/jpeg;base64,..."
        }
      ]
    }
  ]
}
```

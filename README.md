# Smart Flood Detection and Early Warning System CMS

A PHP 8+ / MySQL content management and monitoring system for real-time water level tracking, threshold-based flood alerts, and automated email notifications.

---

## 1. Project Overview & Tech Stack

- **Backend**: PHP 8+ (PDO, Sessions, cURL)
- **Database**: MySQL / MariaDB (XAMPP, default port `3307`)
- **Frontend**: HTML5, External CSS3 (`assets/css/styles.css`), Vanilla JavaScript (`assets/js/dashboard.js`)
- **Hardware Support**:
  - **ESP32 / Arduino Nano ESP32**: Sends readings directly over Wi-Fi via HTTP `POST` to `api/ingest.php`.
  - **Arduino UNO (Local Testing)**: Streams `LEVEL:<meters>` over USB Serial (`9600` baud) to `bridge/uno_serial_bridge.js`, which forwards readings to `api/ingest.php`.

---

## 2. Folder & Page Map

### Directories
- `api/` — JSON endpoints (`ingest.php`, `dashboard_data.php`, `device_action.php`)
- `assets/css/` — External stylesheet (`styles.css`)
- `assets/js/` — Dashboard 5-second polling script (`dashboard.js`)
- `bridge/` — Arduino UNO test sketch (`uno_test_sketch.ino`) and Node.js Serial bridge (`uno_serial_bridge.js`)
- `config/` — `.env` loader (`env.php`) and PDO/auth helpers (`db.php`)
- `database/` — MySQL schema and seed data (`schema.sql`)
- `images/` — Dashboard icons, logo, and user avatar placeholders
- `includes/` — Email notification helper (`mailer.php`)

### Pages & Flood Categories
- `login.php` / `logout.php` — Session authentication
- `index.php` — Live dashboard (connection status, current water level, alert summary, visual gauge, 12-hour chart, alert feed)
- `monitoring.php` — Live sensor feed, Arduino device controls, status override (`auto` / `normal` / `warning` / `danger`), threshold editor, and email alert settings
- `history.php` — Filterable reading/alert history (`daily` / `weekly` / `monthly`) with summary stats and CSV export (`?export=csv`)
- `settings.php` — User profile/password updates and CMS user management

**Flood Level Categories** (configurable in `monitoring.php`):
- `NORMAL` (Green) — Below `warning_level_m` (default `0.00 m – 1.99 m`)
- `WARNING` (Yellow/Amber) — `>= warning_level_m` (default `2.00 m – 3.49 m`)
- `DANGER` (Red) — `>= danger_level_m` (default `3.50 m` and above)

---

## 3. Local Setup (XAMPP + MySQL + `.env`)

1. **Place the project in XAMPP**:
   Ensure the project folder is located at:
   ```text
   C:\xampp\htdocs\smart-flood-detector
   ```
2. **Start XAMPP Services**:
   Open the **XAMPP Control Panel** and start **Apache** and **MySQL** (configured for port `3307` in `config/db.php` and `.env.example`).
3. **Import the Database**:
   - Open `http://localhost/phpmyadmin`
   - Click **Import**, select `database/schema.sql`, and click **Go** (this creates `smart_flood_cms` with seeded users, device `ARD-UNO-01`, default thresholds, and sample readings/alerts).
4. **Configure `.env`**:
   In the project root, copy `.env.example` to `.env` if not already present:
   ```powershell
   Copy-Item .env.example .env
   ```
   Edit `.env` for your database and email driver:
   ```dotenv
   DB_HOST=127.0.0.1
   DB_PORT=3307
   DB_NAME=smart_flood_cms
   DB_USER=root
   DB_PASS=

   # Choose 'smtp' or 'brevo_api'
   MAIL_DRIVER=smtp
   MAIL_FROM_ADDRESS=your-sender@gmail.com
   MAIL_FROM_NAME="Smart Flood CMS"

   # For MAIL_DRIVER=smtp (e.g., Gmail App Password)
   SMTP_HOST=smtp.gmail.com
   SMTP_PORT=587
   SMTP_ENCRYPTION=tls
   SMTP_USERNAME=your-sender@gmail.com
   SMTP_PASSWORD=your-app-password

   # For MAIL_DRIVER=brevo_api
   BREVO_API_KEY=
   ```
5. **Log In**:
   Open `http://localhost/smart-flood-detector/login.php` and sign in with the seeded admin account:
   - **Username**: `admin`
   - **Password**: `admin123`

---

## 4. Hardware Integration — Option A: ESP32 / Nano ESP32 (Wi-Fi HTTP POST)

The ESP32 / Arduino Nano ESP32 posts directly to `api/ingest.php` over Wi-Fi.

> **Important**: On the ESP32, do **not** use `localhost` or `127.0.0.1` (that points to the microcontroller itself). Run `ipconfig` on the XAMPP PC and use its **IPv4 Address** (e.g., `192.168.1.15`).

- **Endpoint**:
  ```text
  POST http://<SERVER_IP>/smart-flood-detector/api/ingest.php
  ```
- **JSON Payload**:
  ```json
  {
    "device_code": "ESP32-NANO-01",
    "water_level_m": 2.35,
    "connection_type": "Wi-Fi"
  }
  ```
  *(Optional: include `"api_key": "..."` or an `X-API-Key` header if `INGEST_API_KEY` is set in the server environment.)*

### Minimal ESP32 `HTTPClient` Example
```cpp
#include <WiFi.h>
#include <HTTPClient.h>

const char* WIFI_SSID = "YOUR_WIFI_SSID";
const char* WIFI_PASS = "YOUR_WIFI_PASSWORD";
const char* INGEST_URL = "http://192.168.1.15/smart-flood-detector/api/ingest.php";

void sendReading(float waterLevelM) {
  if (WiFi.status() != WL_CONNECTED) return;

  HTTPClient http;
  http.begin(INGEST_URL);
  http.addHeader("Content-Type", "application/json");

  String payload = "{\"device_code\":\"ESP32-NANO-01\",\"water_level_m\":" +
                   String(waterLevelM, 2) + ",\"connection_type\":\"Wi-Fi\"}";

  int httpCode = http.POST(payload);
  Serial.println("HTTP " + String(httpCode) + ": " + http.getString());
  http.end();
}
```

---

## 5. Hardware Integration — Option B: Arduino UNO USB Serial Bridge (Local Testing)

1. **Upload the Sketch**:
   Open `bridge/uno_test_sketch.ino` in the Arduino IDE, select your **Arduino UNO** and COM port, and upload it. It reads `A0` and prints `LEVEL:<meters>` every 3 seconds at `9600` baud.
2. **Close Arduino Serial Monitor**:
   Make sure the Arduino IDE Serial Monitor is **closed** before starting the Node.js bridge (only one program can hold the COM port at a time).
3. **Install Dependencies & Run the Bridge (PowerShell)**:
   ```powershell
   cd C:\xampp\htdocs\smart-flood-detector\bridge
   npm install
   $env:COM_PORT="COM3"; node uno_serial_bridge.js
   ```
   *(If `node_modules` is not present yet and you are starting fresh, run `npm init -y; npm install serialport` first. Replace `COM3` with your UNO's actual port.)*

---

## 6. Quick Troubleshooting Checklist

- **Database connection error**: Confirm MySQL is running in XAMPP on port `3307` and matches `DB_PORT=3307` in `.env` (and `config/db.php`).
- **`COM` port access denied / busy**: Close the Arduino IDE Serial Monitor or any other terminal using the port, then re-run `node uno_serial_bridge.js`.
- **ESP32 `connection refused` / `-1` error**: Verify the ESP32 is on the same Wi-Fi network as the PC, use the PC's IPv4 address from `ipconfig` instead of `localhost`, and allow Apache (`httpd.exe`) through Windows Defender Firewall.
- **Testing email alerts**: Go to `monitoring.php`, enter a valid recipient address under **Alert & Notification Settings**, click **Save Settings**, then click **Send Test Email** to verify your `.env` `smtp` or `brevo_api` configuration. (Live `WARNING`/`DANGER` emails have a 5-minute cooldown per device and alert level.)

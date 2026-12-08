/**
 * Local Arduino UNO USB Serial -> CMS API Bridge
 *
 * Setup (run inside bridge/ folder):
 *   npm init -y
 *   npm install serialport
 *
 * Run:
 *   set COM_PORT=COM5
 *   node uno_serial_bridge.js
 *
 * Note for Nano ESP32:
 *   The Nano ESP32 does NOT need this bridge. It can send HTTP POST requests
 *   directly over Wi-Fi to the exact same endpoint:
 *     POST http://<SERVER_IP>/smart-flood-detector/api/ingest.php
 *     (or http://localhost/flood-cms/api/ingest.php if aliased)
 *     Body: { "device_code": "ESP32-NANO-01", "water_level_m": 1.45, "connection_type": "Wi-Fi" }
 */

const { SerialPort } = require('serialport');
const { ReadlineParser } = require('@serialport/parser-readline');

const COM_PORT = process.env.COM_PORT || 'COM5';
const BAUD_RATE = Number(process.env.BAUD_RATE || 9600);
const DEVICE_CODE = process.env.DEVICE_CODE || 'ARD-UNO-01';
const INGEST_URL = process.env.INGEST_URL || 'http://localhost/smart-flood-detector/api/ingest.php';

const port = new SerialPort({ path: COM_PORT, baudRate: BAUD_RATE });
const parser = port.pipe(new ReadlineParser({ delimiter: '\r\n' }));

port.on('open', () => {
  console.log(`[Bridge] Listening on ${COM_PORT} @ ${BAUD_RATE} baud -> ${INGEST_URL}`);
});

port.on('error', (err) => {
  console.error(`[Bridge] Serial error on ${COM_PORT}:`, err.message);
});

parser.on('data', async (line) => {
  const match = line.trim().match(/^LEVEL:\s*([0-9]+(?:\.[0-9]+)?)$/i);
  if (!match) {
    return;
  }

  const waterLevelM = parseFloat(match[1]);

  try {
    const res = await fetch(INGEST_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        device_code: DEVICE_CODE,
        water_level_m: waterLevelM,
        connection_type: 'USB Serial',
      }),
    });

    const data = await res.json();
    console.log(`[Ingest] ${waterLevelM.toFixed(2)} m ->`, data);
  } catch (err) {
    console.error('[Ingest] Failed to POST reading:', err.message);
  }
});

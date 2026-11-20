"use strict";

const http = require("node:http");
const https = require("node:https");
const fs = require("node:fs");
const path = require("node:path");
const crypto = require("node:crypto");
const { DatabaseSync } = require("node:sqlite");
const nodemailer = require("nodemailer");

const ROOT = __dirname;

function loadEnvFile() {
  const file = path.join(ROOT, ".env");
  if (!fs.existsSync(file)) return;
  for (const line of fs.readFileSync(file, "utf8").split(/\r?\n/)) {
    const match = line.match(/^\s*([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*?)\s*$/);
    if (!match || Object.hasOwn(process.env, match[1])) continue;
    const value = match[2].replace(/^(['"])(.*)\1$/, "$2");
    process.env[match[1]] = value;
  }
}

loadEnvFile();
const DATA_DIR = path.resolve(process.env.DATA_DIR || path.join(ROOT, "data"));
const DB_PATH = path.join(DATA_DIR, "reports.sqlite");
const HOST = process.env.HOST || "127.0.0.1";
const PORT = Number(process.env.PORT || 3000);
const TLS_KEY_FILE = process.env.HTTPS_KEY_FILE;
const TLS_CERT_FILE = process.env.HTTPS_CERT_FILE;
const USE_HTTPS = Boolean(TLS_KEY_FILE || TLS_CERT_FILE);
if (!Number.isInteger(PORT) || PORT < 1 || PORT > 65535) throw new Error("PORT must be an integer from 1 to 65535.");
if (Boolean(TLS_KEY_FILE) !== Boolean(TLS_CERT_FILE)) {
  throw new Error("Set both HTTPS_KEY_FILE and HTTPS_CERT_FILE to enable HTTPS.");
}
const SESSION_TTL_MS = 12 * 60 * 60 * 1000;
const LOGIN_WINDOW_MS = 15 * 60 * 1000;
const LOGIN_LIMIT = 10;
const MAX_LOGIN_BUCKETS = 10000;
const MAX_REQUEST_BYTES = 1024 * 1024;
const BACKUP_RETENTION_DAYS = Number(process.env.BACKUP_RETENTION_DAYS || 30);
const APP_TIMEZONE = process.env.APP_TIMEZONE || "Africa/Nairobi";
if (!Number.isInteger(BACKUP_RETENTION_DAYS) || BACKUP_RETENTION_DAYS < 1 || BACKUP_RETENTION_DAYS > 3650) {
  throw new Error("BACKUP_RETENTION_DAYS must be an integer from 1 to 3650.");
}
const BRANCH_TARGETS = Object.freeze({
  BOU: 30000, VIL: 60000, CHE: 30000, CHS: 30000, JEE: 30000,
  IKI: 15000, KWA: 15000, MOM: 30000, NAK: 30000, eCOM: 30000
});
const loginAttempts = new Map();
fs.mkdirSync(DATA_DIR, { recursive: true });
const db = new DatabaseSync(DB_PATH);
db.exec(`
  PRAGMA foreign_keys = ON;
  PRAGMA journal_mode = WAL;
  CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY,
    username TEXT NOT NULL UNIQUE COLLATE NOCASE,
    email TEXT,
    password_hash TEXT NOT NULL,
    role TEXT NOT NULL CHECK (role IN ('director', 'branch')),
    branch TEXT,
    active INTEGER NOT NULL DEFAULT 1 CHECK (active IN (0, 1)),
    created_at TEXT NOT NULL,
    CHECK ((role = 'director' AND branch IS NULL) OR (role = 'branch' AND branch IS NOT NULL))
  );
  CREATE TABLE IF NOT EXISTS reports (
    id INTEGER PRIMARY KEY,
    branch TEXT NOT NULL,
    date TEXT NOT NULL,
    gp REAL NOT NULL,
    grand REAL NOT NULL,
    banked REAL NOT NULL,
    devices_json TEXT NOT NULL,
    created_by INTEGER NOT NULL REFERENCES users(id),
    updated_at TEXT NOT NULL,
    UNIQUE (branch, date)
  );
  CREATE INDEX IF NOT EXISTS reports_date_idx ON reports(date);
  CREATE TABLE IF NOT EXISTS report_history (
    id INTEGER PRIMARY KEY,
    branch TEXT NOT NULL,
    date TEXT NOT NULL,
    previous_gp REAL NOT NULL,
    previous_grand REAL NOT NULL,
    previous_banked REAL NOT NULL,
    previous_devices_json TEXT NOT NULL,
    changed_by INTEGER NOT NULL REFERENCES users(id),
    changed_at TEXT NOT NULL
  );
  CREATE INDEX IF NOT EXISTS report_history_date_idx ON report_history(date, branch, changed_at);
  CREATE TABLE IF NOT EXISTS sessions (
    token_hash TEXT PRIMARY KEY,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    expires_at INTEGER NOT NULL
  );
`);
if (!db.prepare("PRAGMA table_info(users)").all().some(column => column.name === "email")) {
  db.exec("ALTER TABLE users ADD COLUMN email TEXT");
}
db.exec("PRAGMA busy_timeout = 5000; PRAGMA synchronous = FULL;");

function fail(status, message) {
  const error = new Error(message);
  error.status = status;
  throw error;
}

function isoDate(value) {
  if (typeof value !== "string" || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
  const date = new Date(`${value}T00:00:00.000Z`);
  return Number.isFinite(date.getTime()) && date.toISOString().slice(0, 10) === value;
}

function isEmail(value) {
  return typeof value === "string" && value.length <= 254 &&
    /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value);
}

function hashPassword(password, salt = crypto.randomBytes(16)) {
  return `${salt.toString("hex")}:${crypto.scryptSync(password, salt, 64).toString("hex")}`;
}

function verifyPassword(password, encoded) {
  const [saltHex, hashHex] = encoded.split(":");
  const salt = Buffer.from(saltHex, "hex");
  const expected = Buffer.from(hashHex, "hex");
  if (salt.length !== 16 || expected.length !== 64) return false;
  const actual = crypto.scryptSync(password, salt, 64);
  return crypto.timingSafeEqual(actual, expected);
}

function initializeDirector() {
  if (db.prepare("SELECT COUNT(*) AS count FROM users").get().count) return;
  const username = process.env.INITIAL_ADMIN_USERNAME;
  const password = process.env.INITIAL_ADMIN_PASSWORD;
  if (!username || !password) {
    throw new Error(
      "No accounts exist. Set INITIAL_ADMIN_USERNAME and INITIAL_ADMIN_PASSWORD, then start the server again."
    );
  }
  if (!/^[A-Za-z0-9_.-]{3,40}$/.test(username) || password.length < 12) {
    throw new Error("Initial director username must be 3-40 letters/numbers/._- and password must be at least 12 characters.");
  }
  const email = process.env.INITIAL_ADMIN_EMAIL || null;
  if (email && !isEmail(email)) throw new Error("INITIAL_ADMIN_EMAIL must be a valid email address.");
  db.prepare("INSERT INTO users (username, email, password_hash, role, branch, created_at) VALUES (?, ?, ?, 'director', NULL, ?)")
    .run(username, email, hashPassword(password), new Date().toISOString());
  console.log(`Created initial director account "${username}".`);
}

initializeDirector();

const smtpHost = process.env.SMTP_HOST;
const smtpPort = Number(process.env.SMTP_PORT || 587);
if (smtpHost && (!Number.isInteger(smtpPort) || smtpPort < 1 || smtpPort > 65535)) {
  throw new Error("SMTP_PORT must be an integer from 1 to 65535.");
}
const mailFrom = process.env.MAIL_FROM || process.env.SMTP_USER;
const smtpUser = process.env.SMTP_USER || "";
const smtpPassword = process.env.SMTP_PASSWORD || "";
if (smtpHost && !mailFrom) throw new Error("Set MAIL_FROM or SMTP_USER when SMTP_HOST is configured.");
if (Boolean(smtpUser) !== Boolean(smtpPassword)) {
  throw new Error("Set both SMTP_USER and SMTP_PASSWORD, or leave both empty for an unauthenticated relay.");
}
const mailer = smtpHost
  ? nodemailer.createTransport({
    host: smtpHost,
    port: smtpPort,
    secure: process.env.SMTP_SECURE === "true" || smtpPort === 465,
    requireTLS: process.env.SMTP_REQUIRE_TLS !== "false" && smtpPort !== 465,
    tls: { minVersion: "TLSv1.2" },
    auth: smtpUser
      ? { user: smtpUser, pass: smtpPassword }
      : undefined,
    connectionTimeout: 10000,
    greetingTimeout: 10000,
    socketTimeout: 15000
  })
  : null;

db.prepare("DELETE FROM sessions WHERE expires_at <= ?").run(Date.now());
const maintenanceTimer = setInterval(() => {
  const now = Date.now();
  for (const [ip, attempts] of loginAttempts) {
    if (attempts.reset <= now) loginAttempts.delete(ip);
  }
  db.prepare("DELETE FROM sessions WHERE expires_at <= ?").run(now);
}, 15 * 60 * 1000);
maintenanceTimer.unref();

function appDate() {
  return new Intl.DateTimeFormat("en-CA", {
    timeZone: APP_TIMEZONE, year: "numeric", month: "2-digit", day: "2-digit"
  }).format(new Date());
}

function createDatabaseBackup(destination) {
  fs.mkdirSync(path.dirname(destination), { recursive: true });
  db.prepare("VACUUM INTO ?").run(destination);
}

function createScheduledBackup() {
  const backupDirectory = path.join(DATA_DIR, "backups");
  const backupPath = path.join(backupDirectory, `DSR-backup-${appDate()}.sqlite`);
  if (!fs.existsSync(backupPath)) {
    createDatabaseBackup(backupPath);
    console.log(`Created scheduled database backup: ${backupPath}`);
  }
  const cutoff = Date.now() - BACKUP_RETENTION_DAYS * 86400000;
  for (const name of fs.readdirSync(backupDirectory)) {
    if (!/^DSR-backup-\d{4}-\d{2}-\d{2}\.sqlite$/.test(name)) continue;
    const file = path.join(backupDirectory, name);
    if (fs.statSync(file).mtimeMs < cutoff) fs.rmSync(file);
  }
}

try {
  createScheduledBackup();
} catch (error) {
  console.error("Could not create the scheduled database backup:", error);
}
const backupTimer = setInterval(() => {
  try {
    createScheduledBackup();
  } catch (error) {
    console.error("Could not create the scheduled database backup:", error);
  }
}, 60 * 60 * 1000);
backupTimer.unref();

function sendJson(res, status, value, headers = {}) {
  res.writeHead(status, {
    "Content-Type": "application/json; charset=utf-8",
    "Cache-Control": "no-store",
    "X-Content-Type-Options": "nosniff",
    "X-Frame-Options": "DENY",
    "Referrer-Policy": "no-referrer",
    "Permissions-Policy": "camera=(), microphone=(), geolocation=()",
    ...headers
  });
  res.end(JSON.stringify(value));
}

function parseCookies(req) {
  return Object.fromEntries((req.headers.cookie || "").split(";").map(part => {
    const index = part.indexOf("=");
    return index < 0 ? ["", ""] : [part.slice(0, index).trim(), part.slice(index + 1).trim()];
  }).filter(([key]) => key));
}

function sessionCookie(token, maxAge) {
  const secure = USE_HTTPS || process.env.COOKIE_SECURE === "true" ? "; Secure" : "";
  return `dsr_session=${token}; HttpOnly; SameSite=Strict; Path=/; Max-Age=${maxAge}${secure}`;
}

function currentUser(req) {
  const token = parseCookies(req).dsr_session;
  if (!token || !/^[a-f0-9]{64}$/.test(token)) return null;
  const tokenHash = crypto.createHash("sha256").update(token).digest("hex");
  const row = db.prepare(`
    SELECT users.id, users.username, users.email, users.role, users.branch, users.active, sessions.expires_at
    FROM sessions JOIN users ON users.id = sessions.user_id
    WHERE sessions.token_hash = ?
  `).get(tokenHash);
  if (!row || !row.active || row.expires_at <= Date.now()) {
    db.prepare("DELETE FROM sessions WHERE token_hash = ?").run(tokenHash);
    return null;
  }
  return { id: row.id, username: row.username, email: row.email, role: row.role, branch: row.branch };
}

function requireUser(req) {
  const user = currentUser(req);
  if (!user) fail(401, "Please sign in again.");
  return user;
}

function requireDirector(user) {
  if (user.role !== "director") fail(403, "Director access is required.");
}

function readJson(req) {
  return new Promise((resolve, reject) => {
    const chunks = [];
    let receivedBytes = 0;
    let tooLarge = false;
    req.on("data", chunk => {
      if (tooLarge) return;
      receivedBytes += chunk.length;
      if (receivedBytes > MAX_REQUEST_BYTES) {
        tooLarge = true;
        chunks.length = 0;
        reject(Object.assign(new Error("Request is too large."), { status: 413 }));
        req.resume();
        return;
      }
      chunks.push(chunk);
    });
    req.on("end", () => {
      if (tooLarge) return;
      try {
        const body = Buffer.concat(chunks).toString("utf8");
        const value = body ? JSON.parse(body) : {};
        if (!value || typeof value !== "object" || Array.isArray(value)) {
          throw new Error("Request body must be a JSON object.");
        }
        resolve(value);
      } catch {
        reject(Object.assign(new Error("Request body must be valid JSON."), { status: 400 }));
      }
    });
    req.on("error", reject);
  });
}

function ensureSameOrigin(req) {
  const origin = req.headers.origin;
  if (!origin) {
    if (req.headers["sec-fetch-site"] === "cross-site") fail(403, "Cross-origin request rejected.");
    return;
  }
  try {
    if (new URL(origin).host !== req.headers.host) fail(403, "Cross-origin request rejected.");
  } catch (error) {
    if (error.status) throw error;
    fail(403, "Invalid request origin.");
  }
}

function reportFromRow(row) {
  return {
    branch: row.branch,
    date: row.date,
    gp: row.gp,
    grand: row.grand,
    banked: row.banked,
    devices: JSON.parse(row.devices_json),
    ts: Date.parse(row.updated_at)
  };
}

function validAmount(value) {
  return typeof value === "number" && Number.isFinite(value) && value >= 0 && value <= 1_000_000_000_000;
}

function validateAccount(body) {
  const username = typeof body.username === "string" ? body.username.trim() : "";
  const email = typeof body.email === "string" ? body.email.trim() : "";
  const password = typeof body.password === "string" ? body.password : "";
  if (!/^[A-Za-z0-9_.-]{3,40}$/.test(username)) {
    fail(400, "Username must be 3-40 characters using letters, numbers, dot, underscore or hyphen.");
  }
  if (!isEmail(email)) fail(400, "Enter a valid email address for this account.");
  if (password.length < 12 || password.length > 200) fail(400, "Password must be 12-200 characters.");
  if (body.role !== "director" && body.role !== "branch") fail(400, "Choose director or branch access.");
  if (body.role === "branch" && !Object.hasOwn(BRANCH_TARGETS, body.branch)) fail(400, "Choose a valid branch.");
  return { username, email, password, role: body.role, branch: body.role === "branch" ? body.branch : null };
}

function escapeHtml(value) {
  return String(value).replace(/[&<>"']/g, character => ({
    "&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;", "'": "&#39;"
  })[character]);
}

function formatEmailAmount(value) {
  return `KSh ${value.toLocaleString("en-KE", { maximumFractionDigits: 2 })}`;
}

function reportEmailContent(report, sender) {
  const target = BRANCH_TARGETS[report.branch];
  const rows = [
    ["Branch", report.branch],
    ["Report date", report.date],
    ["Submitted by", sender.username],
    ["GP / profit", formatEmailAmount(report.gp)],
    ["Daily GP target", `${formatEmailAmount(target)} (${Math.round(report.gp / target * 100)}%)`],
    ["Grand total sales", formatEmailAmount(report.grand)],
    ["Total bankings", formatEmailAmount(report.banked)],
    ["Variance (sales less bankings)", formatEmailAmount(report.grand - report.banked)],
    [`Devices sold (${report.devices.length})`, report.devices.length ? report.devices.join(", ") : "None recorded"]
  ];
  const text = [
    `Daily sales report received for ${report.branch}`,
    ...rows.map(([label, value]) => `${label}: ${value}`),
    "",
    "This report has been saved in the Tricom Daily Sales Report System."
  ].join("\n");
  const html = `<div style="font-family:Arial,sans-serif;line-height:1.6"><h2>Daily sales report received</h2><table style="border-collapse:collapse"><tbody>${rows.map(([label, value]) => `<tr><th style="padding:6px 12px 6px 0;text-align:left">${escapeHtml(label)}</th><td style="padding:6px">${escapeHtml(value)}</td></tr>`).join("")}</tbody></table><p>This report has been saved in the Tricom Daily Sales Report System.</p></div>`;
  return { text, html };
}

async function sendReportEmails(report, sender) {
  if (!mailer || !mailFrom) {
    return { sent: false, warning: "Email is not configured. The report was saved; configure the company SMTP settings to send email." };
  }
  const directorEmails = db.prepare(`
    SELECT email FROM users
    WHERE role = 'director' AND active = 1 AND email IS NOT NULL AND email <> ''
  `).all().map(row => row.email);
  if (!directorEmails.length) {
    return { sent: false, warning: "No active director email addresses are configured. The report was saved, but directors were not emailed." };
  }

  const { text, html } = reportEmailContent(report, sender);
  const messages = [{
    name: "directors",
    options: {
      from: mailFrom,
      to: [...new Set(directorEmails)].join(", "),
      subject: `Daily sales report - ${report.branch} - ${report.date}`,
      text,
      html
    }
  }];
  if (sender.email && isEmail(sender.email)) {
    messages.push({
      name: "sender",
      options: {
        from: mailFrom,
        to: sender.email,
        subject: `Report submission confirmation - ${report.branch} - ${report.date}`,
        text: `Your report was submitted successfully. A copy of the report sent to directors follows.\n\n${text}`,
        html: `<p>Your report was submitted successfully. A copy of the report sent to directors follows.</p>${html}`
      }
    });
  }
  const results = await Promise.allSettled(messages.map(message => mailer.sendMail(message.options)));
  const warnings = [];
  results.forEach((result, index) => {
    if (result.status === "rejected") {
      console.error(`Report email delivery to ${messages[index].name} failed for ${report.branch} ${report.date}:`, result.reason.message);
      warnings.push(messages[index].name === "directors"
        ? "The report was saved, but director email delivery failed. Check the SMTP settings and server logs."
        : "Directors were emailed, but the sender confirmation email failed.");
    }
  });
  if (!sender.email || !isEmail(sender.email)) {
    warnings.push("Directors were emailed, but this account has no email address for the submission confirmation.");
  }
  return { sent: results[0].status === "fulfilled", ...(warnings.length ? { warning: warnings.join(" ") } : {}) };
}

function api(req, res, url) {
  if (req.method === "GET" && url.pathname === "/api/health") {
    db.prepare("SELECT 1").get();
    return sendJson(res, 200, { status: "ok" });
  }

  if (req.method === "GET" && url.pathname === "/api/me") {
    const user = currentUser(req);
    if (!user) return sendJson(res, 200, { user: null, timezone: APP_TIMEZONE });
    return sendJson(res, 200, { user, branches: BRANCH_TARGETS, timezone: APP_TIMEZONE });
  }

  if (req.method === "POST") ensureSameOrigin(req);

  if (req.method === "POST" && url.pathname === "/api/admin/backup") {
    const user = requireUser(req);
    requireDirector(user);
    const stamp = new Date().toISOString().replace(/[:.]/g, "-");
    const backupPath = path.join(DATA_DIR, `reports-backup-${stamp}-${crypto.randomBytes(4).toString("hex")}.sqlite`);
    createDatabaseBackup(backupPath);
    const stat = fs.statSync(backupPath);
    res.writeHead(200, {
      "Content-Type": "application/vnd.sqlite3",
      "Content-Length": stat.size,
      "Content-Disposition": `attachment; filename="${path.basename(backupPath)}"`,
      "Cache-Control": "no-store",
      "X-Content-Type-Options": "nosniff",
      "X-Frame-Options": "DENY",
      "Referrer-Policy": "no-referrer"
    });
    const stream = fs.createReadStream(backupPath);
    stream.on("error", error => {
      console.error("Database backup download failed:", error);
      if (!res.headersSent) sendJson(res, 500, { error: "Could not download the database backup." });
      else res.destroy(error);
    });
    stream.on("close", () => fs.rm(backupPath, { force: true }, error => {
      if (error) console.error("Could not remove temporary database backup:", error);
    }));
    stream.pipe(res);
    return;
  }

  if (req.method === "POST" && url.pathname === "/api/login") {
    const ip = req.socket.remoteAddress || "unknown";
    const bodyPromise = readJson(req).then(body => {
      const rawUsername = typeof body.username === "string" ? body.username.trim() : "";
      const validUsername = /^[A-Za-z0-9_.-]{3,40}$/.test(rawUsername);
      const username = validUsername ? rawUsername : "";
      const bucket = `${ip}:${username.toLowerCase() || "invalid"}`;
      const attempts = loginAttempts.get(bucket) || { count: 0, reset: Date.now() + LOGIN_WINDOW_MS };
      if (attempts.reset <= Date.now()) {
        attempts.count = 0;
        attempts.reset = Date.now() + LOGIN_WINDOW_MS;
      }
      if (attempts.count >= LOGIN_LIMIT) fail(429, "Too many sign-in attempts. Try again in 15 minutes.");
      const rawPassword = typeof body.password === "string" ? body.password : "";
      const validPasswordLength = rawPassword.length <= 200;
      const password = validPasswordLength ? rawPassword : "";
      const user = validUsername ? db.prepare("SELECT * FROM users WHERE username = ? COLLATE NOCASE").get(username) : null;
      const dummyHash = "00000000000000000000000000000000:" + "00".repeat(64);
      const passwordMatches = verifyPassword(password, user ? user.password_hash : dummyHash);
      if (!validPasswordLength || !user || !user.active || !passwordMatches) {
        attempts.count++;
        if (loginAttempts.size >= MAX_LOGIN_BUCKETS && !loginAttempts.has(bucket)) {
          const oldestIp = loginAttempts.keys().next().value;
          if (oldestIp) loginAttempts.delete(oldestIp);
        }
        loginAttempts.set(bucket, attempts);
        fail(401, "Username or password is incorrect.");
      }
      loginAttempts.delete(bucket);
      const token = crypto.randomBytes(32).toString("hex");
      const expiresAt = Date.now() + SESSION_TTL_MS;
      const tokenHash = crypto.createHash("sha256").update(token).digest("hex");
      db.prepare("INSERT INTO sessions (token_hash, user_id, expires_at) VALUES (?, ?, ?)")
        .run(tokenHash, user.id, expiresAt);
      const sessionUser = { id: user.id, username: user.username, email: user.email, role: user.role, branch: user.branch };
      return sendJson(res, 200, { user: sessionUser, branches: BRANCH_TARGETS, timezone: APP_TIMEZONE }, {
        "Set-Cookie": sessionCookie(token, SESSION_TTL_MS / 1000)
      });
    });
    return bodyPromise;
  }

  if (req.method === "POST" && url.pathname === "/api/logout") {
    const token = parseCookies(req).dsr_session;
    if (token && /^[a-f0-9]{64}$/.test(token)) {
      const tokenHash = crypto.createHash("sha256").update(token).digest("hex");
      db.prepare("DELETE FROM sessions WHERE token_hash = ?").run(tokenHash);
    }
    return sendJson(res, 200, { ok: true }, { "Set-Cookie": sessionCookie("", 0) });
  }

  if (req.method === "GET" && url.pathname === "/api/reports") {
    const user = requireUser(req);
    const from = url.searchParams.get("from");
    const to = url.searchParams.get("to");
    if (!isoDate(from) || !isoDate(to) || from > to) fail(400, "Provide a valid report date range.");
    if (Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`) > 366 * 10 * 86400000) {
      fail(400, "Report date range cannot exceed 10 years.");
    }
    const rows = user.role === "director"
      ? db.prepare("SELECT * FROM reports WHERE date BETWEEN ? AND ? ORDER BY date, branch").all(from, to)
      : db.prepare("SELECT * FROM reports WHERE branch = ? AND date BETWEEN ? AND ? ORDER BY date, branch")
        .all(user.branch, from, to);
    return sendJson(res, 200, { reports: rows.map(reportFromRow) });
  }

  if (req.method === "GET" && url.pathname === "/api/report-history") {
    const user = requireUser(req);
    requireDirector(user);
    const from = url.searchParams.get("from");
    const to = url.searchParams.get("to");
    if (!isoDate(from) || !isoDate(to) || from > to) fail(400, "Provide a valid history date range.");
    const rows = db.prepare(`
      SELECT report_history.*, users.username AS changed_by_username
      FROM report_history JOIN users ON users.id = report_history.changed_by
      WHERE report_history.date BETWEEN ? AND ?
      ORDER BY report_history.changed_at DESC LIMIT 500
    `).all(from, to);
    return sendJson(res, 200, { history: rows.map(row => ({
      branch: row.branch,
      date: row.date,
      previous: {
        gp: row.previous_gp,
        grand: row.previous_grand,
        banked: row.previous_banked,
        devices: JSON.parse(row.previous_devices_json)
      },
      changedBy: row.changed_by_username,
      changedAt: Date.parse(row.changed_at)
    })) });
  }

  if (req.method === "POST" && url.pathname === "/api/reports") {
    const user = requireUser(req);
    const bodyPromise = readJson(req).then(body => {
      const branch = user.role === "director" ? body.branch : user.branch;
      if (!Object.hasOwn(BRANCH_TARGETS, branch)) fail(400, "Choose a valid branch.");
      if (!isoDate(body.date)) fail(400, "Choose a valid report date.");
      if (![body.gp, body.grand, body.banked].every(validAmount)) {
        fail(400, "Enter valid, non-negative amounts for GP, grand total and bankings.");
      }
      if (!Array.isArray(body.devices) || body.devices.length > 1000 ||
          body.devices.some(device => typeof device !== "string" || device.length > 200)) {
        fail(400, "Device list is invalid or too long.");
      }
      const updatedAt = new Date().toISOString();
      db.exec("BEGIN IMMEDIATE");
      let replaced = false;
      try {
        const previous = db.prepare("SELECT gp, grand, banked, devices_json FROM reports WHERE branch = ? AND date = ?")
          .get(branch, body.date);
        if (previous) {
          replaced = true;
          db.prepare(`
            INSERT INTO report_history (branch, date, previous_gp, previous_grand, previous_banked, previous_devices_json, changed_by, changed_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
          `).run(branch, body.date, previous.gp, previous.grand, previous.banked, previous.devices_json, user.id, updatedAt);
        }
        db.prepare(`
          INSERT INTO reports (branch, date, gp, grand, banked, devices_json, created_by, updated_at)
          VALUES (?, ?, ?, ?, ?, ?, ?, ?)
          ON CONFLICT(branch, date) DO UPDATE SET
            gp = excluded.gp, grand = excluded.grand, banked = excluded.banked,
            devices_json = excluded.devices_json, created_by = excluded.created_by, updated_at = excluded.updated_at
        `).run(branch, body.date, body.gp, body.grand, body.banked, JSON.stringify(body.devices), user.id, updatedAt);
        db.exec("COMMIT");
      } catch (error) {
        db.exec("ROLLBACK");
        throw error;
      }
      const report = { branch, date: body.date, gp: body.gp, grand: body.grand, banked: body.banked, devices: body.devices, ts: Date.parse(updatedAt) };
      return sendReportEmails(report, user).then(email =>
        sendJson(res, 200, { report, replaced, email })
      );
    });
    return bodyPromise;
  }

  if (url.pathname === "/api/users") {
    const user = requireUser(req);
    requireDirector(user);
    if (req.method === "GET") {
      const users = db.prepare("SELECT id, username, email, role, branch, active, created_at FROM users ORDER BY role, username").all();
      return sendJson(res, 200, { users });
    }
    if (req.method === "POST") {
      return readJson(req).then(body => {
        const account = validateAccount(body);
        try {
          db.prepare("INSERT INTO users (username, email, password_hash, role, branch, created_at) VALUES (?, ?, ?, ?, ?, ?)")
            .run(account.username, account.email, hashPassword(account.password), account.role, account.branch, new Date().toISOString());
        } catch (error) {
          if (error.errcode === 2067 || /UNIQUE constraint failed: users\.username/i.test(error.message)) {
            fail(409, "That username already exists.");
          }
          throw error;
        }
        return sendJson(res, 201, { ok: true });
      });
    }
  }

  const userAction = url.pathname.match(/^\/api\/users\/(\d+)$/);
  if (userAction && req.method === "PATCH") {
    const user = requireUser(req);
    requireDirector(user);
    return readJson(req).then(body => {
      const id = Number(userAction[1]);
      const target = db.prepare("SELECT id, role FROM users WHERE id = ?").get(id);
      if (!target) fail(404, "Account not found.");
      const hasEmail = body.email !== undefined;
      const hasActive = body.active !== undefined;
      const hasPassword = body.password !== undefined;
      if (!hasEmail && !hasActive && !hasPassword) fail(400, "Provide an account change.");
      if (hasActive && typeof body.active !== "boolean") fail(400, "Account status must be true or false.");
      if (hasEmail) {
        body.email = typeof body.email === "string" ? body.email.trim() : "";
        if (!isEmail(body.email)) fail(400, "Enter a valid email address.");
      }
      if (hasPassword && (typeof body.password !== "string" || body.password.length < 12 || body.password.length > 200)) {
        fail(400, "Replacement password must be 12-200 characters.");
      }
      if (id === user.id && body.active === false) fail(400, "You cannot deactivate your own account.");
      if (target.role === "director" && body.active === false) {
        const activeDirectors = db.prepare("SELECT COUNT(*) AS count FROM users WHERE role = 'director' AND active = 1").get().count;
        if (activeDirectors <= 1) fail(400, "You cannot deactivate the last active director account.");
      }
      db.exec("BEGIN IMMEDIATE");
      try {
        if (hasEmail) db.prepare("UPDATE users SET email = ? WHERE id = ?").run(body.email, id);
        if (hasActive) db.prepare("UPDATE users SET active = ? WHERE id = ?").run(body.active ? 1 : 0, id);
        if (hasPassword) db.prepare("UPDATE users SET password_hash = ? WHERE id = ?").run(hashPassword(body.password), id);
        if (body.active === false || (hasPassword && id !== user.id)) {
          db.prepare("DELETE FROM sessions WHERE user_id = ?").run(id);
        }
        db.exec("COMMIT");
      } catch (error) {
        db.exec("ROLLBACK");
        throw error;
      }
      return sendJson(res, 200, { ok: true });
    });
  }

  return sendJson(res, 404, { error: "API endpoint not found." });
}

const requestHandler = (req, res) => {
  Promise.resolve().then(async () => {
    const url = new URL(req.url, `http://${req.headers.host || "localhost"}`);
    if (url.pathname === "/healthz" && (req.method === "GET" || req.method === "HEAD")) {
      db.prepare("SELECT 1").get();
      res.writeHead(200, {
        "Content-Type": "text/plain; charset=utf-8",
        "Cache-Control": "no-store",
        "X-Content-Type-Options": "nosniff",
        "X-Frame-Options": "DENY",
        "Referrer-Policy": "no-referrer"
      });
      return res.end(req.method === "HEAD" ? undefined : "ok\n");
    }
    if (url.pathname.startsWith("/api/")) return api(req, res, url);
    if (req.method !== "GET" && req.method !== "HEAD") {
      res.writeHead(405, { Allow: "GET, HEAD" });
      return res.end();
    }
    if (url.pathname !== "/" && url.pathname !== "/index.html") {
      res.writeHead(404);
      return res.end("Not found");
    }
    const html = fs.readFileSync(path.join(ROOT, "index.html"));
    res.writeHead(200, {
      "Content-Type": "text/html; charset=utf-8",
      "Cache-Control": "no-cache",
      "X-Content-Type-Options": "nosniff",
      "X-Frame-Options": "DENY",
      "Referrer-Policy": "no-referrer",
      "Permissions-Policy": "camera=(), microphone=(), geolocation=()",
      ...(USE_HTTPS ? { "Strict-Transport-Security": "max-age=31536000" } : {}),
      "Content-Security-Policy": "default-src 'self' https://cdnjs.cloudflare.com; script-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; style-src 'self' 'unsafe-inline'; connect-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'"
    });
    return res.end(req.method === "HEAD" ? undefined : html);
  }).catch(error => {
    if (res.headersSent) return res.destroy();
    const status = Number.isInteger(error.status) ? error.status : 500;
    if (status >= 500) console.error(error);
    sendJson(res, status, { error: status >= 500 ? "The server could not complete the request." : error.message });
  });
};
const server = USE_HTTPS
  ? https.createServer({
    key: fs.readFileSync(path.resolve(TLS_KEY_FILE)),
    cert: fs.readFileSync(path.resolve(TLS_CERT_FILE))
  }, requestHandler)
  : http.createServer(requestHandler);
server.headersTimeout = 15_000;
server.requestTimeout = 30_000;
server.keepAliveTimeout = 5_000;

server.listen(PORT, HOST, () => {
  console.log(`DSR server listening on ${USE_HTTPS ? "https" : "http"}://${HOST}:${PORT}`);
  console.log(`SQLite database: ${DB_PATH}`);
  if (!USE_HTTPS && process.env.COOKIE_SECURE !== "true" && !["127.0.0.1", "localhost", "::1"].includes(HOST)) {
    console.warn("WARNING: HTTP is enabled. Use HTTPS or a trusted VPN/reverse proxy and set COOKIE_SECURE=true before serving staff credentials over a network.");
  }
});

let shuttingDown = false;
function shutdown() {
  if (shuttingDown) return;
  shuttingDown = true;
  clearInterval(maintenanceTimer);
  clearInterval(backupTimer);
  const forceCloseTimer = setTimeout(() => {
    server.closeAllConnections();
    if (mailer) mailer.close();
    db.close();
    process.exit(1);
  }, 10_000);
  forceCloseTimer.unref();
  server.close(() => {
    clearTimeout(forceCloseTimer);
    if (mailer) mailer.close();
    db.close();
    process.exit(0);
  });
  server.closeIdleConnections();
}

process.on("SIGINT", shutdown);
process.on("SIGTERM", shutdown);

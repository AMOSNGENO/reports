"use strict";

const assert = require("node:assert/strict");
const { spawn } = require("node:child_process");
const fs = require("node:fs");
const net = require("node:net");
const os = require("node:os");
const path = require("node:path");
const { once } = require("node:events");
const { test } = require("node:test");

const ROOT = path.resolve(__dirname, "..");

async function availablePort() {
  const probe = net.createServer();
  probe.listen(0, "127.0.0.1");
  await once(probe, "listening");
  const { port } = probe.address();
  await new Promise((resolve, reject) => probe.close(error => error ? reject(error) : resolve()));
  return port;
}

async function startFakeSmtpServer() {
  const messages = [];
  const server = net.createServer(socket => {
    socket.setEncoding("utf8");
    socket.write("220 localhost ESMTP\r\n");
    let buffer = "";
    let message = "";
    let readingMessage = false;
    socket.on("data", chunk => {
      buffer += chunk;
      let end;
      while ((end = buffer.indexOf("\r\n")) >= 0) {
        const line = buffer.slice(0, end);
        buffer = buffer.slice(end + 2);
        if (readingMessage) {
          if (line === ".") {
            readingMessage = false;
            messages.push(message);
            message = "";
            socket.write("250 Message accepted\r\n");
          } else {
            message += `${line.startsWith("..") ? line.slice(1) : line}\r\n`;
          }
        } else if (/^(EHLO|HELO)\s/i.test(line)) {
          socket.write("250-localhost\r\n250 SIZE 35882577\r\n");
        } else if (/^(MAIL FROM|RCPT TO):/i.test(line)) {
          socket.write("250 OK\r\n");
        } else if (line === "DATA") {
          readingMessage = true;
          socket.write("354 End data with <CR><LF>.<CR><LF>\r\n");
        } else if (line === "QUIT") {
          socket.write("221 Bye\r\n");
        } else {
          socket.write("250 OK\r\n");
        }
      }
    });
  });
  server.listen(0, "127.0.0.1");
  await once(server, "listening");
  return { server, messages, port: server.address().port };
}

async function waitForServer(child, baseUrl) {
  const deadline = Date.now() + 12000;
  while (Date.now() < deadline) {
    if (child.exitCode !== null) throw new Error(`Server exited during startup (${child.exitCode}).`);
    try {
      const response = await fetch(`${baseUrl}/healthz`);
      if (response.ok && (await response.text()).trim() === "ok") return;
    } catch {}
    await new Promise(resolve => setTimeout(resolve, 100));
  }
  throw new Error("Server did not become healthy within 12 seconds.");
}

function cookieFrom(response) {
  const value = response.headers.get("set-cookie");
  assert.ok(value, "login response should set a session cookie");
  return value.split(";", 1)[0];
}

async function jsonRequest(baseUrl, route, { method = "GET", cookie, body } = {}) {
  const headers = { Origin: baseUrl };
  if (cookie) headers.Cookie = cookie;
  if (body !== undefined) headers["Content-Type"] = "application/json";
  const response = await fetch(`${baseUrl}${route}`, {
    method,
    headers,
    body: body === undefined ? undefined : JSON.stringify(body)
  });
  const contentType = response.headers.get("content-type") || "";
  const value = contentType.includes("application/json") ? await response.json() : await response.text();
  return { response, value };
}

test("production flow: login, report revisions, branch isolation and safe backups", async () => {
  const dataDir = fs.mkdtempSync(path.join(os.tmpdir(), "tricom-dsr-test-"));
  const port = await availablePort();
  const smtp = await startFakeSmtpServer();
  const baseUrl = `http://127.0.0.1:${port}`;
  const child = spawn(process.execPath, [path.join(ROOT, "server.js")], {
    cwd: ROOT,
    env: {
      ...process.env,
      DATA_DIR: dataDir,
      HOST: "127.0.0.1",
      PORT: String(port),
      INITIAL_ADMIN_USERNAME: "director",
      INITIAL_ADMIN_PASSWORD: "temporary-test-password-123",
      INITIAL_ADMIN_EMAIL: "director@example.test",
      SMTP_HOST: "127.0.0.1",
      SMTP_PORT: String(smtp.port),
      SMTP_SECURE: "false",
      SMTP_REQUIRE_TLS: "false",
      SMTP_USER: "",
      SMTP_PASSWORD: "",
      MAIL_FROM: "reports@example.test"
    },
    stdio: "ignore"
  });

  try {
    await waitForServer(child, baseUrl);
    const page = await fetch(baseUrl);
    assert.equal(page.status, 200);
    assert.match(page.headers.get("content-security-policy"), /frame-ancestors 'none'/);
    assert.equal(page.headers.get("x-frame-options"), "DENY");
    assert.match(await page.text(), /Daily Sales Report/);

    const denied = await jsonRequest(baseUrl, "/api/reports?from=2026-11-01&to=2026-11-30");
    assert.equal(denied.response.status, 401);

    const login = await jsonRequest(baseUrl, "/api/login", {
      method: "POST",
      body: { username: "director", password: "temporary-test-password-123" }
    });
    assert.equal(login.response.status, 200);
    const directorCookie = cookieFrom(login.response);
    assert.equal(login.value.timezone, "Africa/Nairobi");
    assert.equal(login.value.user.email, "director@example.test");
    const crossOrigin = await fetch(`${baseUrl}/api/logout`, {
      method: "POST",
      headers: { Origin: "https://attacker.invalid", "Content-Type": "application/json" },
      body: "{}"
    });
    assert.equal(crossOrigin.status, 403);
    const partialAccountUpdate = await jsonRequest(baseUrl, "/api/users/1", {
      method: "PATCH",
      cookie: directorCookie,
      body: { email: "changed@example.test", password: "too-short" }
    });
    assert.equal(partialAccountUpdate.response.status, 400);
    const usersAfterRejectedUpdate = await jsonRequest(baseUrl, "/api/users", { cookie: directorCookie });
    assert.equal(usersAfterRejectedUpdate.value.users.find(user => user.id === 1).email, "director@example.test");

    const firstReport = await jsonRequest(baseUrl, "/api/reports", {
      method: "POST",
      cookie: directorCookie,
      body: { branch: "BOU", date: "2026-11-17", gp: 42000.5, grand: 160000, banked: 150000, devices: ["Galaxy A17 4/128"] }
    });
    assert.equal(firstReport.response.status, 200);
    const replacement = await jsonRequest(baseUrl, "/api/reports", {
      method: "POST",
      cookie: directorCookie,
      body: { branch: "BOU", date: "2026-11-17", gp: 44000, grand: 170000, banked: 165000, devices: ["Galaxy A17 4/128", "Nokia 105"] }
    });
    assert.equal(replacement.response.status, 200);

    const reports = await jsonRequest(baseUrl, "/api/reports?from=2026-11-01&to=2026-11-30", { cookie: directorCookie });
    assert.equal(reports.response.status, 200);
    assert.equal(reports.value.reports.length, 1);
    assert.equal(reports.value.reports[0].gp, 44000);
    const history = await jsonRequest(baseUrl, "/api/report-history?from=2026-11-01&to=2026-11-30", { cookie: directorCookie });
    assert.equal(history.response.status, 200);
    assert.equal(history.value.history.length, 1);
    assert.equal(history.value.history[0].previous.gp, 42000.5);

    const secondBranchReport = await jsonRequest(baseUrl, "/api/reports", {
      method: "POST",
      cookie: directorCookie,
      body: { branch: "VIL", date: "2026-11-17", gp: 1000, grand: 5000, banked: 4000, devices: [] }
    });
    assert.equal(secondBranchReport.response.status, 200);
    const account = await jsonRequest(baseUrl, "/api/users", {
      method: "POST",
      cookie: directorCookie,
      body: { username: "bou-staff", email: "bou.manager@example.test", password: "temporary-branch-password-123", role: "branch", branch: "BOU" }
    });
    assert.equal(account.response.status, 201);
    const duplicateAccount = await jsonRequest(baseUrl, "/api/users", {
      method: "POST",
      cookie: directorCookie,
      body: { username: "bou-staff", email: "bou.manager@example.test", password: "temporary-branch-password-123", role: "branch", branch: "BOU" }
    });
    assert.equal(duplicateAccount.response.status, 409);
    const branchLogin = await jsonRequest(baseUrl, "/api/login", {
      method: "POST",
      body: { username: "bou-staff", password: "temporary-branch-password-123" }
    });
    const branchCookie = cookieFrom(branchLogin.response);
    assert.equal(branchLogin.value.user.email, "bou.manager@example.test");
    const isolated = await jsonRequest(baseUrl, "/api/reports?from=2026-11-01&to=2026-11-30", { cookie: branchCookie });
    assert.deepEqual(isolated.value.reports.map(report => report.branch), ["BOU"]);
    smtp.messages.length = 0;
    const spoofedBranch = await jsonRequest(baseUrl, "/api/reports", {
      method: "POST",
      cookie: branchCookie,
      body: { branch: "VIL", date: "2026-11-16", gp: 2000, grand: 3000, banked: 3000, devices: ["Test device"] }
    });
    assert.equal(spoofedBranch.response.status, 200);
    assert.deepEqual(spoofedBranch.value.email, { sent: true });
    assert.equal(smtp.messages.length, 2, "one email should go to directors and one to the submitting manager");
    assert.match(smtp.messages[0], /to: director@example\.test/i);
    assert.match(smtp.messages[1], /to: bou\.manager@example\.test/i);
    assert.match(smtp.messages[0], /daily sales report/i);
    assert.match(smtp.messages[0], /test device/i);
    const forbiddenHistory = await jsonRequest(baseUrl, "/api/report-history?from=2026-11-01&to=2026-11-30", { cookie: branchCookie });
    assert.equal(forbiddenHistory.response.status, 403);

    const lastDirector = await jsonRequest(baseUrl, "/api/users/1", {
      method: "PATCH",
      cookie: directorCookie,
      body: { active: false }
    });
    assert.equal(lastDirector.response.status, 400);

    const backupResponse = await fetch(`${baseUrl}/api/admin/backup`, {
      method: "POST",
      headers: { Origin: baseUrl, Cookie: directorCookie, "Content-Type": "application/json" },
      body: "{}"
    });
    assert.equal(backupResponse.status, 200);
    assert.equal(backupResponse.headers.get("content-type"), "application/vnd.sqlite3");
    assert.equal(Buffer.from(await backupResponse.arrayBuffer()).subarray(0, 15).toString("ascii"), "SQLite format 3");
    const scheduledBackup = path.join(dataDir, "backups", `DSR-backup-${new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Nairobi", year: "numeric", month: "2-digit", day: "2-digit" }).format(new Date())}.sqlite`);
    assert.equal(fs.existsSync(scheduledBackup), true);
    assert.equal(fs.readFileSync(scheduledBackup).subarray(0, 15).toString("ascii"), "SQLite format 3");
    const backupCleanupDeadline = Date.now() + 1000;
    while (Date.now() < backupCleanupDeadline && fs.readdirSync(dataDir).some(name => name.startsWith("reports-backup-"))) {
      await new Promise(resolve => setTimeout(resolve, 20));
    }
    assert.equal(fs.readdirSync(dataDir).filter(name => name.startsWith("reports-backup-")).length, 0);
  } finally {
    if (child.exitCode === null) {
      const exited = once(child, "exit");
      child.kill("SIGTERM");
      await Promise.race([exited, new Promise(resolve => setTimeout(resolve, 2000))]);
      if (child.exitCode === null) child.kill();
    }
    const smtpClosed = once(smtp.server, "close");
    smtp.server.close();
    await smtpClosed;
    fs.rmSync(dataDir, { recursive: true, force: true });
  }
});

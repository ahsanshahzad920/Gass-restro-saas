#!/usr/bin/env node
// Dine In print agent: polls the restaurant's print queue and prints tickets on network
// ESC/POS printers (raw TCP, usually port 9100). Node 18+, no dependencies.
import net from 'node:net';

const VERSION = '1.0.0';
const args = Object.fromEntries(process.argv.slice(2).map((a) => a.replace(/^--/, '').split('=')).map(([k, ...v]) => [k, v.join('=') || true]));
const SERVER = String(args.server ?? process.env.DINEIN_SERVER ?? '').replace(/\/+$/, '');
const TOKEN = String(args.token ?? process.env.DINEIN_AGENT_TOKEN ?? '');
const INTERVAL = Number(args.interval ?? process.env.DINEIN_POLL_SECONDS ?? 3) * 1000;
const RETRIES = Number(args.retries ?? 3);
const ONCE = Boolean(args.once);

if (!SERVER || !TOKEN) {
  console.error('Usage: node agent.mjs --server=https://your-dine-in-domain --token=pa_xxx [--interval=3] [--retries=3] [--once]');
  process.exit(1);
}

const log = (...m) => console.log(new Date().toISOString(), ...m);
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function api(path, init = {}) {
  const res = await fetch(SERVER + '/api/v1/print-agent' + path, {
    ...init,
    headers: { Authorization: `Bearer ${TOKEN}`, Accept: 'application/json', 'Content-Type': 'application/json', 'X-Agent-Version': VERSION, ...(init.headers ?? {}) },
  });
  if (res.status === 401 || res.status === 403) throw Object.assign(new Error('Token rejected. Check the agent token in Printing settings.'), { fatal: true });
  if (!res.ok) throw new Error(`Server answered ${res.status}`);
  return res.json();
}

// ESC @ (reset), the text, feed 4 lines, GS V 66 0 (partial cut after feed).
function escpos(text) {
  const body = Buffer.from(String(text ?? '').replace(/\r?\n/g, '\n') + '\n', 'latin1');
  return Buffer.concat([Buffer.from([0x1b, 0x40]), body, Buffer.from([0x1b, 0x64, 4, 0x1d, 0x56, 66, 0])]);
}

function send(host, port, data) {
  return new Promise((resolve, reject) => {
    const socket = net.createConnection({ host, port: port || 9100, timeout: 8000 }, () => socket.end(data));
    socket.on('timeout', () => socket.destroy(new Error(`Printer ${host}:${port || 9100} timed out`)));
    socket.on('error', reject);
    socket.on('close', (hadError) => !hadError && resolve());
  });
}

async function printJob(job) {
  const p = job.printer ?? {};
  if (p.connection && p.connection !== 'network') throw new Error(`Connection "${p.connection}" is not supported by this agent (network only)`);
  if (!p.host) throw new Error('Printer has no IP address');
  let lastError;
  for (let attempt = 1; attempt <= RETRIES; attempt++) {
    try {
      await send(p.host, Number(p.port) || 9100, escpos(job.content));
      return;
    } catch (e) {
      lastError = e;
      log(`job ${job.id}: attempt ${attempt}/${RETRIES} failed: ${e.message}`);
      if (attempt < RETRIES) await sleep(1000 * 2 ** (attempt - 1));
    }
  }
  throw lastError;
}

async function report(id, status, error) {
  for (let attempt = 1; attempt <= RETRIES; attempt++) {
    try {
      return await api(`/jobs/${id}`, { method: 'POST', body: JSON.stringify({ status, error: error ? String(error).slice(0, 255) : null }) });
    } catch (e) {
      if (e.fatal || attempt === RETRIES) throw e;
      await sleep(1000 * attempt);
    }
  }
}

async function tick() {
  const { jobs = [] } = await api('/jobs');
  for (const job of jobs) {
    try {
      await printJob(job);
      await report(job.id, 'done');
      log(`job ${job.id} (${job.kind}) printed on ${job.printer?.name ?? job.printer?.host}`);
    } catch (e) {
      if (e.fatal) throw e;
      log(`job ${job.id} failed: ${e.message}`);
      await report(job.id, 'failed', e.message).catch((err) => log(`could not report job ${job.id}: ${err.message}`));
    }
  }
}

log(`Dine In print agent ${VERSION} → ${SERVER} (every ${INTERVAL / 1000}s)`);
let backoff = INTERVAL;
for (;;) {
  try {
    await tick();
    backoff = INTERVAL;
  } catch (e) {
    log(`poll failed: ${e.message}`);
    if (e.fatal) process.exit(2);
    backoff = Math.min(backoff * 2, 60000);
  }
  if (ONCE) break;
  await sleep(backoff);
}

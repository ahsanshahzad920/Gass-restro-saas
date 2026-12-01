# Dine In print agent

A small program that runs on a computer inside the restaurant (same network as the printers).
It picks up kitchen tickets and receipts from Dine In and prints them on ESC/POS network printers.

## Needs

- Node.js 18 or newer. No packages to install.
- Printers reachable on the network at `IP:9100` (raw / JetDirect). USB printers are not supported.

## Set up

1. In Dine In, go to **Settings → Printing**, add a print agent and copy its token (`pa_…`). It is shown once.
2. Add each printer with connection **Network**, its IP address and port (normally 9100), and assign it to that agent.
3. Run the agent:

```sh
node agent.mjs --server=https://your-dine-in-address --token=pa_xxxxxxxx
```

Or with environment variables: `DINEIN_SERVER`, `DINEIN_AGENT_TOKEN`, `DINEIN_POLL_SECONDS`.

| Option | Default | What it does |
|---|---|---|
| `--interval` | 3 | Seconds between checks for new jobs |
| `--retries` | 3 | Tries per job before it is reported as failed (waits 1s, 2s between tries) |
| `--once` | off | Check once and exit (useful for testing) |

## How it works

1. Every few seconds it calls `GET /api/v1/print-agent/jobs` with the token. This also marks the agent online in Dine In.
2. Each job is sent to its printer over TCP: reset, the ticket text, feed, cut.
3. It reports `POST /api/v1/print-agent/jobs/{id}` with `done`, or `failed` and the error, which shows in Printing settings, where the job can be sent again.

If the server can't be reached it keeps trying, waiting longer each time (up to one minute). A rejected token stops the agent.

## Keep it running

- Windows: create a Task Scheduler task "At startup" running `node C:\dinein\print-agent\agent.mjs --server=… --token=…`.
- Linux / Raspberry Pi: a systemd service with `Restart=always`.

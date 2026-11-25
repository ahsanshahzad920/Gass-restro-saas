# Custom domains

A restaurant is always reachable at `slug.APP_CENTRAL_DOMAIN`. Owners can add their own domain under **Dashboard > Domains**.

## How a domain is verified

1. The owner adds `menu.example.com` and gets two records to create.
2. A TXT record at `_site-verify.menu.example.com` proves they control the domain. The value is a random token, unique to that restaurant.
3. A CNAME to `CUSTOM_DOMAIN_CNAME`, or A/AAAA records that are all in `CUSTOM_DOMAIN_IPS`, points it to us.
4. Both must match. The domain then becomes live, and the first one becomes the main address.

| Rule | Reason |
|---|---|
| An unverified claim reserves nothing | Nobody can block a domain they do not own |
| If two restaurants claim a domain, the one publishing its TXT record wins | Supports moving a domain between accounts |
| Live domains are rechecked daily and dropped after three failures in a row | A lapsed domain may belong to someone else |
| Platform hosts, IP addresses and special-use names are refused | They are not public customer domains |

`domains:recheck` runs every ten minutes from the scheduler and queues `CheckCustomDomain` jobs. It needs the scheduler and a queue worker. A pending domain is checked every ten minutes on its first day, then hourly for up to seven days. After that, the owner can still press **Check now**.

## Settings

| Variable | Meaning |
|---|---|
| `APP_CENTRAL_DOMAIN` | Platform host. Changing it moves every subdomain |
| `CUSTOM_DOMAIN_CNAME` | CNAME target. Defaults to `sites.` plus the platform host |
| `CUSTOM_DOMAIN_IPS` | Public IPs of the edge servers, comma separated |
| `CUSTOM_DOMAIN_TXT_PREFIX` | Defaults to `_site-verify` |
| `TLS_ASK_TOKEN` | Secret for the certificate check. The check is off while empty |
| `TRUSTED_PROXIES` | Addresses allowed to set forwarded headers. Forwarded hosts are never trusted |

## TLS in production

**Production uses Caddy with on-demand TLS.** Cloudflare for SaaS is kept below as a possible future option.

Platform DNS needs `A` records for the platform host, for `*.` the platform host, and for the CNAME target.

### Caddy with on-demand TLS

Caddy asks the app before it requests a certificate, so nobody can make it issue certificates for unknown names. Use a wildcard certificate (DNS challenge) for subdomains, so they do not count against issuance limits.

```caddyfile
{
    on_demand_tls {
        ask https://PLATFORM_HOST/internal/tls-check?token=YOUR_TLS_ASK_TOKEN
    }
}

PLATFORM_HOST, *.PLATFORM_HOST {
    tls {
        dns YOUR_DNS_PROVIDER API_TOKEN
    }
    reverse_proxy 127.0.0.1:8080
}

https:// {
    tls {
        on_demand
    }
    reverse_proxy 127.0.0.1:8080
}
```

### Future option: Cloudflare for SaaS

Cloudflare issues the certificates, and the app must register each domain through its Custom Hostnames API. That call is **not built yet**. It is in [BACKLOG.md](BACKLOG.md) without a date. It would need `CUSTOM_DOMAIN_CNAME` set to the fallback origin, and `TRUSTED_PROXIES` set to Cloudflare's published ranges.

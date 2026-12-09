<?php

declare(strict_types=1);

namespace App\Support\Website;

use App\Models\Branch;
use App\Models\TenantSite;

/**
 * Where the restaurant is and how to reach it: the website settings first, then the default branch.
 * Several sections and the phone's action bar all need the same three answers, so they ask here.
 */
final class Venue
{
    public function __construct(private readonly Website $website) {}

    public function branch(): ?Branch
    {
        return app(Catalog::class)->branch();
    }

    public function phone(?TenantSite $site = null): ?string
    {
        return $this->website->setting('phone', $site) ?? ($this->branch()?->phone ?: null);
    }

    /** The phone number as a tel: href, digits and a leading plus only. */
    public function tel(?TenantSite $site = null): ?string
    {
        $phone = $this->phone($site);

        return $phone === null ? null : 'tel:'.preg_replace('/[^\d+]/', '', $phone);
    }

    public function email(?TenantSite $site = null): ?string
    {
        return $this->website->setting('email', $site) ?? ($this->branch()?->email ?: null);
    }

    /** One line: the owner's own address when set, else the branch's street, city and postcode. */
    public function address(?TenantSite $site = null): ?string
    {
        $own = $this->website->setting('address', $site);
        if ($own !== null) {
            return $own;
        }

        $branch = $this->branch();
        $line = trim(implode(', ', array_filter([$branch?->address_line1, $branch?->city, $branch?->postal_code])));

        return $line !== '' ? $line : null;
    }

    /** Google Maps directions to the branch coordinates when it has them, else to its address. */
    public function directions(?TenantSite $site = null): ?string
    {
        $branch = $this->branch();
        if ($branch !== null && $branch->latitude !== null && $branch->longitude !== null) {
            return 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($branch->latitude.','.$branch->longitude);
        }

        $address = $this->address($site);

        return $address === null ? null : 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode(trim(tenant()?->name.' '.$address));
    }
}

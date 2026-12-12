<?php
namespace App\Services\Registrars;

final class PublicDns
{
    public function addresses(string $name): ?string
    {
        // Read DNS only, never connect to the domain or returned IPs.
        try { $records = @dns_get_record($name.'.', DNS_A | DNS_AAAA); }
        catch (\Throwable) { return null; }
        if ($records === false) return null;
        $ips = [];
        foreach ($records as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;
            if (is_string($ip) && filter_var($ip,FILTER_VALIDATE_IP)) $ips[] = $ip;
        }
        return implode("\n",array_unique($ips));
    }
}

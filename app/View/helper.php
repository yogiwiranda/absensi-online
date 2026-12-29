<?php

declare(strict_types=1);

if (!function_exists("e")) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ""), ENT_QUOTES, "UTF-8");
    }
}

if (!function_exists("absIcon")) {
    function absIcon(string $name, string $class = "h-5 w-5"): string
    {
        $paths = [
            "home" => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M9 21v-6h6v6"/>',
            "camera" => '<path d="M4 7h3l2-3h6l2 3h3a1 1 0 0 1 1 1v11a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V8a1 1 0 0 1 1-1Z"/><circle cx="12" cy="13" r="4"/>',
            "send" => '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
            "receipt" => '<path d="M4 2v20l3-2 3 2 2-2 2 2 3-2 3 2V2l-3 2-2-2-2 2-3-2-3 2Z"/><path d="M8 9h8"/><path d="M8 13h8"/><path d="M8 17h5"/>',
            "user" => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
            "users" => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
            "building" => '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4"/><path d="M8 6h.01"/><path d="M12 6h.01"/><path d="M16 6h.01"/><path d="M8 10h.01"/><path d="M12 10h.01"/><path d="M16 10h.01"/><path d="M8 14h.01"/><path d="M12 14h.01"/><path d="M16 14h.01"/>',
            "menu" => '<path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h16"/>',
            "x" => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
            "plus" => '<path d="M5 12h14"/><path d="M12 5v14"/>',
            "edit" => '<path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/>',
            "trash" => '<path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
            "download" => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/>',
            "check" => '<path d="M20 6 9 17l-5-5"/>',
            "alert" => '<circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/>',
            "info" => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
            "key" => '<path d="M2.6 17.4A2 2 0 0 0 2 18.8V21h4v-2h2v-2h2l1.4-1.4a6.5 6.5 0 1 0-4-4Z"/><circle cx="16.5" cy="7.5" r=".5" fill="currentColor"/>',
            "book" => '<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2Z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7Z"/>',
            "logout" => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
            "shield" => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/>',
            "clock" => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
            "map" => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
            "wallet" => '<path d="M21 12V7H5a2 2 0 0 1 0-4h14v4"/><path d="M3 5v14a2 2 0 0 0 2 2h16v-5"/><path d="M18 12a2 2 0 0 0 0 4h4v-4Z"/>',
            "chart" => '<path d="M3 3v18h18"/><path d="M7 15v3"/><path d="M12 10v8"/><path d="M17 6v12"/>',
            "database" => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>',
            "list" => '<path d="M8 6h13"/><path d="M8 12h13"/><path d="M8 18h13"/><path d="M3 6h.01"/><path d="M3 12h.01"/><path d="M3 18h.01"/>',
            "chevron" => '<path d="m9 18 6-6-6-6"/>',
            "calendar" => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/>',
            "print" => '<path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 9V3h12v6"/><path d="M6 18h12v4H6z"/>',
            "refresh" => '<path d="M3 12a9 9 0 0 1 15-6.7L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-15 6.7L3 16"/><path d="M3 21v-5h5"/>',
            "eye" => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
            "settings" => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1-1.5 1.7 1.7 0 0 0-1.9.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.9 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1 1.7 1.7 0 0 0-.3-1.9l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.9.3h.1a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.9-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.9v.1a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1Z"/>',
        ];

        $body = $paths[$name] ?? $paths["info"];

        return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" xmlns="http://www.w3.org/2000/svg">' . $body . "</svg>";
    }
}

if (!function_exists("statusBadge")) {
    function statusBadge(string $status): string
    {
        $map = [
            "hadir" => ["badge-green", "Hadir"],
            "terlambat" => ["badge-yellow", "Terlambat"],
            "cuti" => ["badge-blue", "Cuti"],
            "izin" => ["badge-blue", "Izin"],
            "sakit" => ["badge-blue", "Sakit"],
            "alpha" => ["badge-red", "Alpha"],
            "pending" => ["badge-gray", "Pending"],
            "approved" => ["badge-green", "Approved"],
            "rejected" => ["badge-red", "Rejected"],
            "draft" => ["badge-gray", "Draft"],
            "final" => ["badge-green", "Final"],
        ];

        [$class, $label] = $map[$status] ?? ["badge-gray", ucfirst($status)];

        return '<span class="badge ' . $class . '">' . e($label) . "</span>";
    }
}

if (!function_exists("shiftBadge")) {
    function shiftBadge(string $shift): string
    {
        $label = \Programmerkeren\AbsensiOnline\Domain\Attendance::shiftLabel($shift);
        $class = $shift === "wfa" ? "badge-green" : "badge-blue";

        return '<span class="badge ' . $class . '">' . e($label) . "</span>";
    }
}

if (!function_exists("absCompanyLogoUrl")) {
    function absCompanyLogoUrl(): ?string
    {
        try {
            return (new \Programmerkeren\AbsensiOnline\Service\BrandingService())->logoUrl();
        } catch (\Throwable) {
            return null;
        }
    }
}

if (!function_exists("absFaviconUrl")) {
    function absFaviconUrl(): string
    {
        try {
            return (new \Programmerkeren\AbsensiOnline\Service\BrandingService())->faviconUrl();
        } catch (\Throwable) {
            return "/favicon";
        }
    }
}

if (!function_exists("absNavActive")) {
    function absNavActive(string $needle, string $path): bool
    {
        if ($needle === "/") {
            return $path === "/";
        }

        return $path === $needle || str_starts_with($path, $needle . "/");
    }
}

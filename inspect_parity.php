<?php
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$uuid = "d23bf08f-0881-4199-89e3-84ec58bd33ab";
$pkgDir = "C:/laragon/www/ePass-package";
$row = Illuminate\Support\Facades\DB::table("epass_users")->where("uuid", $uuid)->first();

$decode = function (?string $val, $row) {
    if ($val === null || $val === "") return ["kind" => "empty", "data" => null];
    $j = json_decode($val, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($j)) return ["kind" => "json", "data" => $j];
    foreach (["Ghazali\\EPassPackage\\Services\\FieldEncryptionService", "App\\Services\\FieldEncryptionService"] as $cls) {
        if (!class_exists($cls)) continue;
        try {
            $svc = app($cls);
            foreach (["decryptWithDek", "decryptField", "decryptValue", "decrypt"] as $m) {
                if (!method_exists($svc, $m)) continue;
                $out = $svc->$m($val, $row->encrypted_dek ?? null);
                if (is_array($out)) return ["kind" => "$cls::$m", "data" => $out];
                if (is_string($out) && $out !== "") {
                    $jj = json_decode($out, true);
                    return ["kind" => "$cls::$m", "data" => json_last_error() === JSON_ERROR_NONE ? $jj : $out];
                }
            }
        } catch (Throwable $e) {}
    }
    try {
        $plain = Illuminate\Support\Facades\Crypt::decryptString($val);
        $jj = json_decode($plain, true);
        return ["kind" => "Crypt::decryptString", "data" => json_last_error() === JSON_ERROR_NONE ? $jj : $plain];
    } catch (Throwable $e) {}
    return ["kind" => "opaque", "len" => strlen($val), "prefix" => substr($val, 0, 48)];
};

$grepFiles = function (string $root, string $pattern): array {
    $hits = [];
    if (!is_dir($root)) return $hits;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile()) continue;
        $p = str_replace("\\", "/", $f->getPathname());
        if (preg_match("#/(vendor|node_modules|storage/framework|bootstrap/cache|\.git)/#", $p)) continue;
        if (!preg_match("#\.(php|md|json)$#i", $p)) continue;
        $lines = @file($f->getPathname(), FILE_IGNORE_NEW_LINES);
        if (!$lines) continue;
        foreach ($lines as $i => $line) {
            if (preg_match($pattern, $line)) {
                $hits[] = ["file" => $p, "line" => $i + 1, "text" => trim($line)];
                if (count($hits) >= 80) return $hits;
            }
        }
    }
    return $hits;
};

$logHits = [];
$logPath = storage_path("logs/laravel.log");
if (is_file($logPath)) {
    $tail = array_slice(file($logPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), -500);
    foreach ($tail as $line) {
        if (preg_match("/d23bf08f|aa_reason|aa_status|csca_fallback|storeAndVerify|verifyAaSignature|normalizeRsaSpkiDer|AirportLds|OfflineAa/i", $line)) {
            $logHits[] = $line;
        }
    }
    $logHits = array_slice($logHits, -30);
}

$ev = $row ? $decode($row->sod_evidence, $row) : null;
$out = [
    "php_db_row" => $row ? [
        "uuid" => $row->uuid,
        "sod_signature_valid" => $row->sod_signature_valid,
        "csca_outcome" => $row->csca_outcome,
        "aa_status" => $row->aa_status,
        "assurance_level" => $row->assurance_level,
        "evidence_verified_at" => $row->evidence_verified_at,
        "encrypted_dek_present" => !empty($row->encrypted_dek),
        "sod_verification_record" => $decode($row->sod_verification_record, $row),
        "sod_evidence_meta" => is_array($ev["data"] ?? null)
            ? ["version" => $ev["data"]["version"] ?? null, "keys" => array_keys($ev["data"])]
            : $ev,
    ] : "NOT_FOUND",
    "php_package_matches" => $grepFiles($pkgDir . "/src", "/storeAndVerify|verifyAaSignature|normalizeRsaSpkiDer|aa_reason|csca_fallback|sod_verification_record/"),
    "php_app_matches" => $grepFiles(getcwd() . "/app", "/storeAndVerify|AirportLdsEvidenceService|aa_status|csca_outcome/"),
    "php_log_hits" => $logHits,
];

$wslCmd = 'bash -lc ' . escapeshellarg(
    'cd /mnt/d/epassh 2>/dev/null && ' .
    'grep -rnE "epass-airport-lds-v1|aa_signature|aa_challenge|aa_nonce|aa_spki|9796|aa_reason|sod_verification_record" . --exclude-dir=.git --exclude-dir=vendor 2>/dev/null | head -n 60; ' .
    'echo "---GO_LOGS---"; ' .
    'grep -iE "aa_|9796|sod|csca|passport_registered" /var/log/epassh/epassh.log 2>/dev/null | tail -n 25'
);
$wslOut = @shell_exec("wsl " . $wslCmd . " 2>&1");
$out["go_epassh_wsl"] = $wslOut ? preg_split("/\r?\n/", trim($wslOut)) : "WSL_UNAVAILABLE_OR_EMPTY";

echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;

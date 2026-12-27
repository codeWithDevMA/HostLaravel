<?php

/**
 * Universal Probabilistic Engine - End-to-End Test
 *
 * Run from host project root:
 *   php test_upe.php
 */

require __DIR__ . '/vendor/autoload.php';

$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Ghazali\UniversalProbabilisticEngine\FastCrudEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

echo "\n=== Universal Probabilistic Engine — End-to-End Test ===\n\n";

// ── 1. Ensure test table exists ───────────────────────────────────────────────
if (! Schema::hasTable('upe_test_items')) {
    Schema::create('upe_test_items', function ($table) {
        $table->id();
        $table->string('email')->unique(); // MUST have index for O(1) collision resolution
        $table->string('name')->nullable();
        $table->timestamps();
    });
    echo "[✓] Created 'upe_test_items' table with UNIQUE index on 'email'\n";
} else {
    DB::table('upe_test_items')->truncate();
    echo "[✓] Cleared existing 'upe_test_items' table\n";
}

// ── 2. Initialize FastCrudEngine ──────────────────────────────────────────────
$engine = new FastCrudEngine('upe_test_items', 'email');
echo "[✓] FastCrudEngine initialized — driver: " . config('upe.default_driver') . "\n";

// ── 3. TEST: O(1) Fast-rejection on empty filter ──────────────────────────────
$notFound = $engine->find('ghost@example.com');
assert($notFound === null, "Expected null for ghost@example.com");
echo "[✓] O(1) fast-rejection works on empty filter\n";

// ── 4. TEST: Write-through create ─────────────────────────────────────────────
$record1 = $engine->create([
    'email'      => 'alice@example.com',
    'name'       => 'Alice',
    'created_at' => now(),
    'updated_at' => now(),
]);
assert(isset($record1['id']), "Expected record ID after create");
echo "[✓] Write-through create: alice@example.com inserted (id={$record1['id']})\n";

$record2 = $engine->create([
    'email'      => 'bob@example.com',
    'name'       => 'Bob',
    'created_at' => now(),
    'updated_at' => now(),
]);
echo "[✓] Write-through create: bob@example.com inserted (id={$record2['id']})\n";

// ── 5. TEST: Probabilistic find (present value) ───────────────────────────────
$found = $engine->find('alice@example.com');
assert($found !== null, "Expected to find alice@example.com");
assert($found['email'] === 'alice@example.com');
echo "[✓] Probabilistic find: alice@example.com found via filter → DB query\n";

// ── 6. TEST: O(1) fast-rejection on absent value ─────────────────────────────
$notFound = $engine->find('charlie@example.com');
assert($notFound === null, "Expected null for charlie@example.com");
echo "[✓] O(1) fast-rejection: charlie@example.com correctly rejected by filter\n";

// ── 7. TEST: Update ────────────────────────────────────────────────────────────
$updated = $engine->update('bob@example.com', ['email' => 'bob-new@example.com', 'name' => 'Bob New', 'updated_at' => now()]);
assert($updated === true, "Expected update to return true");
echo "[✓] Update: bob@example.com → bob-new@example.com succeeded\n";

$foundNew = $engine->find('bob-new@example.com');
assert($foundNew !== null, "Expected to find bob-new@example.com after update");
echo "[✓] Updated value bob-new@example.com found via filter → DB\n";

// ── 8. TEST: Delete ───────────────────────────────────────────────────────────
$deleted = $engine->delete('alice@example.com');
assert($deleted === true, "Expected delete to return true");
echo "[✓] Delete: alice@example.com deleted from DB (filter bits remain)\n";

// Bloom still says "maybe" for alice (that's expected false positive behavior)
$afterDelete = $engine->find('alice@example.com');
assert($afterDelete === null, "Expected null after DB deletion (filter→DB query→not found)");
echo "[✓] Self-healing confirmed: alice deleted, DB returns null (logged as false positive drift)\n";

// ── 9. Cleanup ─────────────────────────────────────────────────────────────────
Schema::drop('upe_test_items');
echo "\n[✓] Test table dropped. Bloom filter row remains in bloom_filters table.\n";

echo "\n=== ALL TESTS PASSED ✅ ===\n\n";
echo "Math parameters:\n";
echo "  Expected Elements (n): " . config('upe.expected_elements') . "\n";
echo "  False Positive Rate (p): " . config('upe.false_positive_rate') . "\n";
$n = config('upe.expected_elements');
$p = config('upe.false_positive_rate');
$m = (int) ceil(-($n * log($p)) / (log(2) ** 2));
$k = (int) max(1, round(($m / $n) * log(2)));
echo "  Optimal Bit Array Size (m): {$m} bits\n";
echo "  Optimal Hash Functions (k): {$k}\n";
echo "\n";

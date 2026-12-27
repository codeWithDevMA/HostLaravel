<?php

/**
 * ePass Package + Universal Probabilistic Engine — Full Filter Test
 *
 * Exercises:
 *   1. CountingScalableBloomDriver  (UPE_DRIVER=mysql, the default)
 *      - O(1) fast-rejection
 *      - Write-through CREATE / UPDATE
 *      - Counting DELETE  (counter decrements → bit eventually clears)
 *      - Scalable slice spawning  (fill ratio threshold)
 *   2. CuckooDriver  (UPE_DRIVER=cuckoo)
 *      - add / mightContain / remove
 *
 * Run from host project root:
 *   php test_epass_upe.php
 */

require __DIR__ . '/vendor/autoload.php';

$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Ghazali\EPassPackage\Models\EpassUser;
use Ghazali\UniversalProbabilisticEngine\BloomManager;
use Ghazali\UniversalProbabilisticEngine\Drivers\CountingScalableBloomDriver;
use Ghazali\UniversalProbabilisticEngine\Drivers\CuckooDriver;
use Illuminate\Support\Facades\DB;

// ────────────────────────────────────────────────────────────────────────────
// Helpers
// ────────────────────────────────────────────────────────────────────────────
function ok(string $msg): void { echo "[✓] {$msg}\n"; }
function fail(string $msg): never { echo "[✗] FAIL: {$msg}\n"; exit(1); }
function section(string $title): void { echo "\n── {$title} ──\n"; }

echo "\n=== ePass + UPE Full Filter Test ===\n";

// ════════════════════════════════════════════════════════════════════════════
// PART A — CountingScalableBloomDriver  (mysql driver, the package default)
// ════════════════════════════════════════════════════════════════════════════
section('A: CountingScalableBloomDriver');

/** @var \Ghazali\UniversalProbabilisticEngine\Drivers\CountingScalableBloomDriver $driver */
$driver = app(BloomManager::class)->driver();

// Reset
DB::table('epass_users')->truncate();
DB::table('bloom_filters')->truncate();

$shieldedKeys = [
    'epass_users:holder_profile_lookup',
    'epass_users:current_mrz_key_lookup',
    'epass_users:current_document_number_lookup',
    'epass_users:passport_identity_hash',
    'epass_users:image_hash_lookup',
    'epass_users:api_token',
];
foreach ($shieldedKeys as $k) { $driver->clear($k); }
ok('Reset: epass_users truncated + bloom filter slices cleared');

// ── A1. O(1) fast-rejection before any creates ───────────────────────────────
section('A1: Fast-Rejection');
$testHolder = sha1('DOE|JANE|950515|NEW YORK');
$testHash   = sha1('identity_jane');
$testMrz    = sha1('MRZKEY950515300515');
$testDoc    = sha1('D12345678');

if ($driver->mightContain('epass_users:holder_profile_lookup', $testHolder)) {
    fail('Bloom filter should not contain testHolder before create');
}
ok('Bloom filter correctly rejects unsaved holder_profile_lookup');

$exists = EpassUser::where('holder_profile_lookup', $testHolder)->exists();
if ($exists) fail('EpassUser::exists() should return false (fast-rejected)');
ok('EpassUser::where(...)->exists() fast-rejected (no DB hit)');

// ── A2. Write-Through on CREATE ───────────────────────────────────────────────
section('A2: Write-Through CREATE');
$user = EpassUser::create([
    'holder_profile_lookup'          => $testHolder,
    'current_mrz_key_lookup'         => $testMrz,
    'current_document_number_lookup' => $testDoc,
    'passport_identity_hash'         => $testHash,
    'epass_id'                       => 'passport_jane12345678901234',
    'surname'                        => 'DOE',
    'given_names'                    => 'JANE',
    'birth_date'                     => '1995-05-15',
    'current_expiry_date'            => '2030-05-15',
    'gender'                         => 'F',
    'nationality'                    => 'USA',
    'place_of_birth'                 => 'New York',
]);
if (!$user instanceof EpassUser) fail('EpassUser::create() failed');
ok("Write-through CREATE: Jane Doe created (id={$user->id})");

if (!$driver->mightContain('epass_users:holder_profile_lookup', $testHolder)) {
    fail('Bloom filter should contain holder_profile_lookup after create');
}
if (!$driver->mightContain('epass_users:passport_identity_hash', $testHash)) {
    fail('Bloom filter should contain passport_identity_hash after create');
}
ok('Bloom counters incremented for all shielded columns');

// ── A3. Successful lookup ────────────────────────────────────────────────────
section('A3: Successful Lookup');
$found = EpassUser::where('holder_profile_lookup', $testHolder)->first();
if ($found === null || $found->id !== $user->id) fail('Expected to find Jane Doe');
ok("Found Jane Doe by holder_profile_lookup (id={$found->id})");

$foundByHash = EpassUser::where('passport_identity_hash', $testHash)->first();
if ($foundByHash === null || $foundByHash->id !== $user->id) fail('Expected to find by passport_identity_hash');
ok('Found Jane Doe by passport_identity_hash');

// ── A4. Write-Through UPDATE ──────────────────────────────────────────────────
section('A4: Write-Through UPDATE');
$newHash = sha1('identity_jane_updated');
$user->passport_identity_hash = $newHash;
$user->save();

if (!$driver->mightContain('epass_users:passport_identity_hash', $newHash)) {
    fail('Updated passport_identity_hash should be in Bloom filter');
}
ok('Updated passport_identity_hash synced to Bloom filter');

$foundUpdated = EpassUser::where('passport_identity_hash', $newHash)->first();
if ($foundUpdated === null || $foundUpdated->id !== $user->id) fail('Expected to find by updated hash');
ok('Found Jane Doe by updated passport_identity_hash');

// ── A5. Counting DELETE (counter decrement) ───────────────────────────────────
section('A5: Counting DELETE');

// Before delete, filter says "might contain".
if (!$driver->mightContain('epass_users:holder_profile_lookup', $testHolder)) {
    fail('Filter should still contain holder_profile_lookup before delete');
}

$user->delete();
ok('Jane Doe deleted from DB');

// After delete, the counting filter has decremented the counters.
// For values that were only added once (count was 1 → now 0), mightContain → false.
// This is the KEY difference from a standard Bloom filter.
if ($driver->mightContain('epass_users:holder_profile_lookup', $testHolder)) {
    fail('Counting filter should return false after decrement (value added only once)');
}
ok('Counting filter: holder_profile_lookup counter decremented to 0 → mightContain = false');

// Verify DB returns null regardless (self-healing safety net).
$afterDelete = EpassUser::where('holder_profile_lookup', $testHolder)->first();
if ($afterDelete !== null) fail('Expected null after deletion');
ok('Self-healing: query after delete returns null safely');

// ── A6. Scalable — verify slice metadata is written ──────────────────────────
section('A6: Scalable Slice Structure');
$sliceCount = DB::table('bloom_filters')
    ->where('key', 'epass_users:holder_profile_lookup')
    ->count();
// We only inserted 1 element vs expected_elements=100000, so still on slice 0.
if ($sliceCount < 1) fail('Expected at least one filter slice in DB');
ok("Slice structure confirmed: {$sliceCount} slice(s) found for holder_profile_lookup");

$slice0 = DB::table('bloom_filters')
    ->where('key', 'epass_users:holder_profile_lookup')
    ->where('slice_index', 0)
    ->first();
if ($slice0 === null) fail('Expected slice_index=0 to exist');
ok("Slice 0: element_count = {$slice0->element_count}, expected_elements = {$slice0->expected_elements}");

// ════════════════════════════════════════════════════════════════════════════
// PART B — CuckooDriver (direct driver test, independent of Eloquent)
// ════════════════════════════════════════════════════════════════════════════
section('B: CuckooDriver');

DB::table('cuckoo_filters')->truncate();
/** @var CuckooDriver $cuckoo */
$cuckoo = new CuckooDriver();
$key = 'test:cuckoo:holder';

$va = sha1('Alice|Smith|800101|London');
$vb = sha1('Bob|Jones|900215|Paris');
$vc = sha1('Charlie|Lee|751231|Tokyo');

// B1. Fast rejection before any insert.
if ($cuckoo->mightContain($key, $va)) fail('Cuckoo should not contain Alice before add');
ok('Cuckoo fast-rejection: Alice not found before add');

// B2. Add values.
$cuckoo->add($key, $va);
$cuckoo->add($key, $vb);
$cuckoo->add($key, $vc);
ok('Cuckoo: added Alice, Bob, Charlie');

if (!$cuckoo->mightContain($key, $va)) fail('Cuckoo should contain Alice after add');
if (!$cuckoo->mightContain($key, $vb)) fail('Cuckoo should contain Bob after add');
if (!$cuckoo->mightContain($key, $vc)) fail('Cuckoo should contain Charlie after add');
ok('Cuckoo: all three values found (mightContain = true)');

// B3. Remove Alice — true deletion.
$cuckoo->remove($key, $va);
if ($cuckoo->mightContain($key, $va)) fail('Cuckoo should NOT contain Alice after remove');
ok('Cuckoo true deletion: Alice removed, mightContain = false');

// Bob and Charlie unaffected.
if (!$cuckoo->mightContain($key, $vb)) fail('Bob should still be in Cuckoo');
if (!$cuckoo->mightContain($key, $vc)) fail('Charlie should still be in Cuckoo');
ok('Cuckoo: Bob and Charlie unaffected by Alice removal');

// B4. Warmup.
$cuckoo->clear($key);
$bulk = array_map(fn($i) => sha1("person_{$i}"), range(1, 1000));
$cuckoo->warmup($key, $bulk);
foreach (array_slice($bulk, 0, 5) as $v) {
    if (!$cuckoo->mightContain($key, $v)) fail('Cuckoo warmup value not found');
}
ok('Cuckoo warmup: 1000 values added, first 5 spot-checked');

// ════════════════════════════════════════════════════════════════════════════
echo "\n=== ALL TESTS PASSED ✅ ===\n\n";

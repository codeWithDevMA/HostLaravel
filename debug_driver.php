<?php
require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Ghazali\EPassPackage\Models\EpassUser;
use Ghazali\UniversalProbabilisticEngine\BloomManager;
use Illuminate\Support\Facades\DB;

$driver = app(BloomManager::class)->driver();
echo 'Driver class: ' . get_class($driver) . PHP_EOL;
echo 'Driver spl_id: ' . spl_object_id($driver) . PHP_EOL;

// Check what happens inside saved event
EpassUser::saved(function($model) {
    echo '--- SAVED EVENT ---' . PHP_EOL;
    echo 'wasRecentlyCreated: ' . ($model->wasRecentlyCreated ? 'true' : 'false') . PHP_EOL;
    echo 'isDirty(holder_profile_lookup): ' . ($model->isDirty('holder_profile_lookup') ? 'true' : 'false') . PHP_EOL;
    echo 'original holder_profile_lookup: ' . $model->getOriginal('holder_profile_lookup') . PHP_EOL;
    echo 'attribute holder_profile_lookup: ' . $model->holder_profile_lookup . PHP_EOL;
    echo 'getChanges: ';
    print_r($model->getChanges());
    echo '-------------------' . PHP_EOL;
});

EpassUser::deleted(function($model) {
    $d = app(BloomManager::class)->driver();
});

DB::table('epass_users')->truncate();
DB::table('bloom_filters')->truncate();


$user = EpassUser::create([
    'holder_profile_lookup' => 'test_lookup_abc123',
    'epass_id' => 'passport_test123',
    'surname' => 'TEST',
    'given_names' => 'USER',
    'birth_date' => '1990-01-01',
    'current_expiry_date' => '2030-01-01',
    'gender' => 'M',
    'nationality' => 'USA',
    'place_of_birth' => 'TestCity',
]);

echo 'After create — mightContain test: ' . ($driver->mightContain('epass_users:holder_profile_lookup', 'test_lookup_abc123') ? 'true' : 'false') . PHP_EOL;

// Check DB directly
$row = DB::table('bloom_filters')->where('key', 'epass_users:holder_profile_lookup')->first();
echo 'DB row: ' . ($row ? 'found (element_count=' . $row->element_count . ')' : 'NOT FOUND') . PHP_EOL;

$user->surname = 'NEW_SURNAME';
$user->save();

echo 'After update — mightContain test: ' . ($driver->mightContain('epass_users:holder_profile_lookup', 'test_lookup_abc123') ? 'true' : 'false') . PHP_EOL;

$user->delete();
echo 'After delete — mightContain test: ' . ($driver->mightContain('epass_users:holder_profile_lookup', 'test_lookup_abc123') ? 'true' : 'false') . PHP_EOL;


// Check DB directly
$rowAfter = DB::table('bloom_filters')->where('key', 'epass_users:holder_profile_lookup')->first();
echo 'DB row after delete: ' . ($rowAfter ? 'found (element_count=' . $rowAfter->element_count . ')' : 'NOT FOUND') . PHP_EOL;


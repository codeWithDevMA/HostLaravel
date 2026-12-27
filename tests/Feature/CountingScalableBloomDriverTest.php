<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Config;
use Ghazali\UniversalProbabilisticEngine\Drivers\CountingScalableBloomDriver;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for CountingScalableBloomDriver covering:
 *   - Dynamic counter cap via UPE_COUNTER_BITS
 *   - Base-36 alphabet correctness at each bit-width boundary
 *   - Counter overflow capping at configured max
 *   - Add / mightContain / remove lifecycle
 *   - bit_string column absence
 *   - Default driver is mysql (CountingScalableBloomDriver)
 */
class CountingScalableBloomDriverTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'test_counter_bits';

    protected function tearDown(): void
    {
        DB::table('bloom_filters')->where('key', self::KEY)->delete();
        parent::tearDown();
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Helper
    // ──────────────────────────────────────────────────────────────────────────

    private function makeDriver(int $bits): CountingScalableBloomDriver
    {
        Config::set('upe.counter_bits', $bits);
        Config::set('upe.expected_elements', 100);
        Config::set('upe.false_positive_rate', 0.01);
        Config::set('upe.fill_ratio_threshold', 0.99); // don't spawn new slices mid-test
        return new CountingScalableBloomDriver();
    }

    // ──────────────────────────────────────────────────────────────────────────
    // bit_string column must NOT exist
    // ──────────────────────────────────────────────────────────────────────────

    /**
     *
     */
    public function test_bloom_filters_table_has_no_bit_string_column(): void
    {
        $this->assertFalse(
            \Illuminate\Support\Facades\Schema::hasColumn('bloom_filters', 'bit_string'),
            'bit_string column should have been dropped by migration 2026_06_24_000001'
        );
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Default driver is mysql
    // ──────────────────────────────────────────────────────────────────────────

    /**
     *
     */
    public function test_default_upe_driver_is_mysql(): void
    {
        $this->assertSame(
            'mysql',
            config('upe.default_driver'),
            'UPE_DRIVER should default to mysql (CountingScalableBloomDriver)'
        );
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Alphabet boundary tests
    // ──────────────────────────────────────────────────────────────────────────

    #[DataProvider('counterBitsProvider')]
    public function test_add_stores_correct_alphabet_characters(int $bits, int $expectedCap): void
    {
        $driver = $this->makeDriver($bits);
        $driver->add(self::KEY, 'user@example.com');

        $row = DB::table('bloom_filters')->where('key', self::KEY)->first();

        $this->assertNotNull($row, 'A bloom_filters row should be created');
        $this->assertNotNull($row->counter_string, 'counter_string must not be null');

        // Every non-zero character must be within the valid alphabet for this bit-width.
        $alphabetSize = min((int) pow(2, $bits), 36);
        $validAlphabet = substr('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ', 0, $alphabetSize);

        foreach (str_split($row->counter_string) as $char) {
            $this->assertStringContainsString(
                $char,
                $validAlphabet,
                "Character '$char' is outside the valid alphabet '$validAlphabet' for bits=$bits"
            );
        }
    }

    /**
     *
     */
    public function test_bits4_counter_cap_is_15_hex_F(): void
    {
        // bits=4 → alphabet 0-9A-F (16 chars), cap = 15 = 'F'
        $this->counterCapTest(4, 15, 'F');
    }

    /**
     *
     */
    public function test_bits5_counter_cap_is_31_char_V(): void
    {
        // bits=5 → alphabet 0-9A-V (32 chars), cap = 31 = 'V'
        $this->counterCapTest(5, 31, 'V');
    }

    /**
     *
     */
    public function test_bits6_counter_cap_is_35_char_Z_max(): void
    {
        // bits=6 → would be 64 but alphabet only has 36 → clamped to cap=35='Z'
        $this->counterCapTest(6, 35, 'Z');
    }

    /**
     *
     */
    public function test_bits10_still_clamped_to_35_char_Z(): void
    {
        // Any bits >= 6 hits the 36-char alphabet ceiling.
        $this->counterCapTest(10, 35, 'Z');
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Add / mightContain / remove lifecycle
    // ──────────────────────────────────────────────────────────────────────────

    /**
     *
     */
    public function test_add_and_might_contain_returns_true(): void
    {
        $driver = $this->makeDriver(4);
        $driver->add(self::KEY, 'alice@example.com');

        $this->assertTrue($driver->mightContain(self::KEY, 'alice@example.com'));
    }

    /**
     *
     */
    public function test_might_contain_returns_false_for_unknown_value(): void
    {
        $driver = $this->makeDriver(4);
        $driver->add(self::KEY, 'alice@example.com');

        // Very unlikely to be a false positive with our test key.
        $this->assertFalse($driver->mightContain(self::KEY, 'definitely_not_added_zxqwerty'));
    }

    /**
     *
     */
    public function test_remove_decrements_counter_and_clears_membership(): void
    {
        $driver = $this->makeDriver(4);
        $driver->add(self::KEY, 'bob@example.com');
        $this->assertTrue($driver->mightContain(self::KEY, 'bob@example.com'));

        $driver->remove(self::KEY, 'bob@example.com');
        $this->assertFalse($driver->mightContain(self::KEY, 'bob@example.com'));
    }

    /**
     *
     */
    public function test_empty_filter_returns_false_for_any_value(): void
    {
        $driver = $this->makeDriver(4);
        $this->assertFalse($driver->mightContain(self::KEY, 'nobody@example.com'));
    }

    /**
     *
     */
    public function test_counter_does_not_exceed_configured_cap(): void
    {
        $bits = 4;          // cap = 15
        $driver = $this->makeDriver($bits);

        // Add the same value 20 times — well above cap=15.
        for ($i = 0; $i < 20; $i++) {
            $driver->add(self::KEY, 'overflow@example.com');
        }

        $row = DB::table('bloom_filters')->where('key', self::KEY)->first();
        $this->assertNotNull($row);

        $cap = min((int) pow(2, $bits), 36) - 1;  // = 15
        $alphabetSize = $cap + 1;
        $capChar = substr('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ', $cap, 1);

        foreach (str_split($row->counter_string) as $char) {
            $index = strpos('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ', $char);
            $this->assertLessThanOrEqual(
                $cap,
                $index,
                "Counter '$char' (index $index) exceeded cap=$cap (char '$capChar')"
            );
        }
    }

    /**
     *
     */
    public function test_multiple_values_all_retrievable(): void
    {
        $driver = $this->makeDriver(4);
        $values = ['alice@example.com', 'bob@example.com', 'carol@example.com'];

        foreach ($values as $v) {
            $driver->add(self::KEY, $v);
        }

        foreach ($values as $v) {
            $this->assertTrue(
                $driver->mightContain(self::KEY, $v),
                "mightContain should return true for '$v'"
            );
        }
    }

    /**
     *
     */
    public function test_counter_string_is_stored_not_bit_string(): void
    {
        $driver = $this->makeDriver(4);
        $driver->add(self::KEY, 'test@example.com');

        $row = DB::table('bloom_filters')->where('key', self::KEY)->first();
        $this->assertNotNull($row->counter_string, 'counter_string should be populated');

        // bit_string column does not exist at all (schema-level assertion).
        $this->assertFalse(
            property_exists($row, 'bit_string'),
            'bit_string should not exist on the row object (column was dropped)'
        );
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Data providers
    // ──────────────────────────────────────────────────────────────────────────

    public static function counterBitsProvider(): array
    {
        return [
            'bits=4 cap=15' => [4, 15],
            'bits=5 cap=31' => [5, 31],
            'bits=6 cap=35' => [6, 35],
        ];
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Internal helper: cap verification
    // ──────────────────────────────────────────────────────────────────────────

    private function counterCapTest(int $bits, int $expectedCap, string $expectedCapChar): void
    {
        $driver = $this->makeDriver($bits);

        // Add one element — then check that no counter character is beyond the cap.
        $driver->add(self::KEY, 'captest@example.com');

        $row = DB::table('bloom_filters')->where('key', self::KEY)->first();
        $this->assertNotNull($row);

        $fullAlphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

        foreach (str_split($row->counter_string) as $char) {
            $index = strpos($fullAlphabet, $char);
            $this->assertLessThanOrEqual(
                $expectedCap,
                $index,
                "bits=$bits: character '$char' (index $index) should be <= cap $expectedCap ('$expectedCapChar')"
            );
        }

        // Clean up for data-provider reuse
        DB::table('bloom_filters')->where('key', self::KEY)->delete();
    }

    /**
     * Test generic ShieldsWithUpe and UpeShieldedEloquentBuilder end-to-end query shielding.
     */
    public function test_epass_user_bloom_filter_query_shielding_lifecycle(): void
    {
        $lookupValue = 'test_lookup_' . uniqid();

        // 1. Initially, the value is not in the Bloom filter.
        // Querying EpassUser with this value should return null immediately (fast-rejection).
        DB::enableQueryLog();
        DB::flushQueryLog();

        $resultBefore = \Ghazali\EPassPackage\Models\EpassUser::where('holder_profile_lookup', $lookupValue)->first();
        $this->assertNull($resultBefore);
        
        // Assert that NO queries were executed on the epass_users table
        $logBefore = array_filter(DB::getQueryLog(), function ($item) {
            return str_contains($item['query'], 'epass_users');
        });
        $this->assertEmpty($logBefore, 'Query on epass_users table should have been intercepted by the Bloom filter');

        // 2. Create the user. The model's saved hook should auto-register the value in the Bloom filter.
        $user = \Ghazali\EPassPackage\Models\EpassUser::create([
            'holder_profile_lookup' => $lookupValue,
            'current_mrz_key_lookup' => 'mrz_' . uniqid(),
            'current_document_number_lookup' => 'doc_' . uniqid(),
            'passport_identity_hash' => hash('sha256', $lookupValue),
            'image_hash_lookup' => 'img_' . uniqid(),
            'surname' => 'Smith',
            'given_names' => 'John',
            'place_of_birth' => 'New York',
        ]);

        // 3. Query again. Since it might contain the value now, it should proceed to the database.
        DB::flushQueryLog();
        $resultAfter = \Ghazali\EPassPackage\Models\EpassUser::where('holder_profile_lookup', $lookupValue)->first();
        $this->assertNotNull($resultAfter);
        $this->assertEquals($user->id, $resultAfter->id);

        $logAfter = array_filter(DB::getQueryLog(), function ($item) {
            return str_contains($item['query'], 'epass_users');
        });
        $this->assertNotEmpty($logAfter, 'Query should not have been intercepted since the value exists');

        // 4. Delete the user. The model's deleted hook should decrement/remove the value.
        $user->delete();

        // 5. Query again. It should be fast-rejected now because it was removed from the Bloom filter.
        DB::flushQueryLog();
        $resultDeleted = \Ghazali\EPassPackage\Models\EpassUser::where('holder_profile_lookup', $lookupValue)->first();
        $this->assertNull($resultDeleted);

        $logDeleted = array_filter(DB::getQueryLog(), function ($item) {
            return str_contains($item['query'], 'epass_users');
        });
        $this->assertEmpty($logDeleted, 'Query should be intercepted again after deletion');
        
        DB::disableQueryLog();
    }
}

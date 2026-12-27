<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Default Bloom Filter Driver
    |--------------------------------------------------------------------------
    |
    | This option controls the default driver that will be used for the Bloom
    | Filter operations. Supported: "mysql", "redis".
    |
    */
    'default_driver' => env('UPE_DRIVER', 'mysql'),

    /*
    |--------------------------------------------------------------------------
    | Mathematical Math Optimization Parameters
    |--------------------------------------------------------------------------
    |
    | These parameters are used by the Bloom Filter math equations to size the
    | bit array (m) and calculate the optimal number of hashing functions (k).
    |
    */
    'expected_elements' => (int) env('UPE_EXPECTED_ELEMENTS', 100000),

    'false_positive_rate' => (float) env('UPE_FALSE_POSITIVE_RATE', 0.01),
];

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AirportVisa extends Model
{
    use HasFactory;

    protected $table = 'airport_visas';

    protected $fillable = [
        'country',
        'destination_code',
        'visa_number',
        'visa_type',
        'entry_type',
        'status',
        'issuer',
        'issued_at',
        'expires_at',
        'remarks',
    ];

    protected $casts = [
        'issued_at' => 'date',
        'expires_at' => 'date',
    ];
}

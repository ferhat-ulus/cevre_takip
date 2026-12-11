<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccountingFirmTopics extends Model
{
    protected $table = 'accounting_firm_topics';
    protected $primaryKey = 'firm_id';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['permit_topic_keys' => 'array', 'license_topic_keys' => 'array', 'regular_consulting' => 'boolean', 'cdhs_cadence_months' => 'integer', 'approved_at' => 'datetime'];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LogAudit extends Model
{
    protected $table = 'log_audit';
    protected $guarded = [];

    public const UPDATED_AT = null;
}

<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One person dismissed (read) one announcement. */
class AnnouncementRead extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'announcement_id';

    protected $fillable = ['announcement_id', 'user_id', 'tenant_id', 'read_at'];
}

<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\TracksCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['company_id', 'key', 'channel', 'locale', 'subject', 'body', 'active'])]
class NotificationTemplate extends Model
{
    use TracksCompany;

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}

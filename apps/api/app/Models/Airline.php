<?php

namespace App\Models;

use App\Support\Audit\Auditable;
use App\Support\Tenancy\TracksCompany;
use Database\Factories\AirlineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['iata_code', 'icao_code', 'name', 'logo_media_id', 'status', 'company_id'])]
class Airline extends Model
{
    /** @use HasFactory<AirlineFactory> */
    use Auditable, HasFactory, TracksCompany;

    /** @return BelongsTo<MediaFile, $this> */
    public function logo(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class, 'logo_media_id');
    }
}

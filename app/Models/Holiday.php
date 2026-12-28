<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\HolidayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An official day off.
 *
 * @property int $id
 * @property string $date Business date, Y-m-d.
 * @property string $name
 * @property int $created_by
 * @property User $creator
 */
#[Fillable(['date', 'name', 'created_by'])]
class Holiday extends Model
{
    use Auditable;

    /** @use HasFactory<HolidayFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return ['date' => $this->date, 'name' => $this->name];
    }
}

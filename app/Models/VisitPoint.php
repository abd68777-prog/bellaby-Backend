<?php

namespace App\Models;

use App\Enums\VisitPointReviewState;
use App\Enums\VisitPointStatus;
use App\Support\ArabicName;
use Database\Factories\VisitPointFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A place representatives visit, such as a pharmacy or a clinic.
 *
 * @property int $id
 * @property ?string $client_uuid
 * @property int $type_id
 * @property ?int $specialty_id
 * @property string $name
 * @property string $normalized_name
 * @property ?string $phone
 * @property int $governorate_id
 * @property ?string $address
 * @property VisitPointStatus $status
 * @property VisitPointReviewState $review_state
 * @property int $created_by
 * @property ListEntry $type
 * @property User $creator
 * @property ?Customer $customer
 */
#[Fillable(['client_uuid', 'type_id', 'specialty_id', 'name', 'phone', 'governorate_id', 'address', 'lat', 'lng', 'accuracy_m', 'status', 'review_state', 'merged_into_id', 'disabled_reason', 'created_by'])]
class VisitPoint extends Model
{
    /** @use HasFactory<VisitPointFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'ACTIVE', 'review_state' => 'PENDING_REVIEW'];

    protected static function booted(): void
    {
        static::saving(fn (self $point) => $point->normalized_name = ArabicName::normalize($point->name));
    }

    /**
     * @return BelongsTo<ListEntry, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(ListEntry::class, 'type_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasOne<Customer, $this>
     */
    public function customer(): HasOne
    {
        return $this->hasOne(Customer::class);
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['status' => VisitPointStatus::class, 'review_state' => VisitPointReviewState::class];
    }
}

<?php

namespace App\Models;

use App\Auth\DataScope;
use App\Enums\DeliveryStatus;
use App\Enums\LocationType;
use App\Enums\SystemRole;
use App\Models\Concerns\Auditable;
use App\Support\BusinessCalendar;
use Database\Factories\AgentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

/**
 * The commercial file of an agency. Its location is made with it and is active
 * only while it is.
 *
 * @property int $id
 * @property string $name
 * @property string $contact_name
 * @property string $phone
 * @property ?string $address
 * @property bool $is_active
 * @property ?string $deactivation_reason
 * @property bool $show_on_site
 * @property ?string $site_phone
 * @property ?int $stock_total Selected by `withStockTotal()`.
 * @property ?string $unpaid_value Selected by `withSalesTotals()`.
 * @property ?string $overdue_value Selected by `withSalesTotals()`.
 * @property ?string $sales_value_month Selected by `withSalesTotals()`.
 * @property Collection<int, Governorate> $governorates
 * @property ?User $user
 * @property ?Location $location
 */
#[Fillable(['name', 'contact_name', 'phone', 'address', 'is_active', 'show_on_site', 'site_phone', 'deactivation_reason'])]
class Agent extends Model
{
    use Auditable;

    /** @use HasFactory<AgentFactory> */
    use HasFactory;

    /**
     * What `App\Http\Resources\AgentResource` reads, with `withStockTotal()`.
     */
    public const array RELATIONS = ['governorates', 'user', 'location'];

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true, 'show_on_site' => false];

    protected static function booted(): void
    {
        static::created(fn (self $agent) => Location::query()->create(['type' => LocationType::Agent, 'agent_id' => $agent->id, 'is_active' => $agent->is_active]));

        static::updated(function (self $agent): void {
            if ($agent->wasChanged('is_active')) {
                Location::query()->where('agent_id', $agent->id)->update(['is_active' => $agent->is_active]);
            }
        });
    }

    /**
     * An agency's account sees its own file, a user limited to governorates
     * the agencies that work in them.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        $scope = DataScope::of($viewer);

        if (! $scope->isLimited()) {
            return;
        }

        if ($viewer->agent_id !== null || $viewer->hasRole(SystemRole::Agent)) {
            $scope->limitByAgent($query, 'agents.id');
        } else {
            $query->whereHas('governorates', fn (Builder $governorates) => $scope->limitByGovernorate($governorates, 'governorates.id'));
        }
    }

    /**
     * What visitors of the website may see.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOnSite(Builder $query): void
    {
        $query->where(['is_active' => true, 'show_on_site' => true]);
    }

    /**
     * The units available at the agency: on hand, less what is held.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithStockTotal(Builder $query): void
    {
        $query->addSelect(['agents.*', 'stock_total' => DB::table('stock_balances')
            ->join('locations', 'locations.id', 'stock_balances.location_id')
            ->whereColumn('locations.agent_id', 'agents.id')
            ->selectRaw('COALESCE(SUM(stock_balances.on_hand - stock_balances.held), 0)')]);
    }

    /**
     * Its file is active and someone can sign in for it. Otherwise a sales
     * manager acts in its place.
     */
    public function canActForItself(): bool
    {
        return $this->is_active && User::query()->where('agent_id', $this->id)->whereNull('deactivated_at')->exists();
    }

    /**
     * What its customers owe, what of that is late, and what was delivered this
     * month.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithSalesTotals(Builder $query): void
    {
        $month = app(BusinessCalendar::class)->startOfMonth(app(BusinessCalendar::class)->currentMonth());
        $sum = fn (Builder $deliveries) => $deliveries->whereColumn('deliveries.agent_id', 'agents.id')->selectRaw('COALESCE(SUM(estimated_value), 0)');

        $query->addSelect([
            'unpaid_value' => $sum(Delivery::query()->open()),
            'overdue_value' => $sum(Delivery::query()->overdue()),
            'sales_value_month' => $sum(Delivery::query()->where('status', '!=', DeliveryStatus::Cancelled)->where('delivered_at', '>=', $month)),
        ]);
    }

    /**
     * @return HasOne<Location, $this>
     */
    public function location(): HasOne
    {
        return $this->hasOne(Location::class);
    }

    /**
     * The agency's first account, the one its location shows.
     *
     * @return HasOne<User, $this>
     */
    public function user(): HasOne
    {
        return $this->hasOne(User::class)->orderBy('id');
    }

    /**
     * @return BelongsToMany<Governorate, $this>
     */
    public function governorates(): BelongsToMany
    {
        return $this->belongsToMany(Governorate::class)->orderBy('governorates.id');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return [
            ...$this->only(['name', 'contact_name', 'phone', 'address', 'is_active', 'show_on_site', 'site_phone', 'deactivation_reason']),
            'governorate_ids' => $this->governorates()->pluck('governorates.id')->all(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'show_on_site' => 'boolean', 'stock_total' => 'integer'];
    }
}

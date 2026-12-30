<?php

namespace App\Http\Requests\LegalDocuments;

use App\Enums\LegalDocumentCategory;
use App\Enums\LegalDocumentStatus;
use App\Http\Requests\ListRequest;
use App\Models\LegalDocument;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListLegalDocumentsRequest extends ListRequest
{
    /**
     * @param  Builder<LegalDocument>  $query
     * @return Builder<LegalDocument>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();

        return $query
            ->when($filters->has('category'), fn (Builder $query) => $query->where('category', $filters['category']))
            ->when($filters->has('status'), fn (Builder $query) => $query->whereStatus(LegalDocumentStatus::from($filters['status'])))
            ->when($filters->has('expiring_within_days'), fn (Builder $query) => $this->expiringWithin($query, (int) $filters['expiring_within_days']))
            ->when($this->validated('q') !== null, fn (Builder $query) => $query->where(fn (Builder $either) => $this
                ->applySearch($either, ['title'])
                ->orWhereRaw(
                    "EXISTS (SELECT 1 FROM JSON_TABLE(parties, '$[*]' COLUMNS (name VARCHAR(200) COLLATE utf8mb4_unicode_ci PATH '$')) AS party WHERE party.name LIKE ?)",
                    ['%'.addcslashes($this->validated('q'), '%_\\').'%'],
                )));
    }

    /**
     * By the last day: what lapsed and waits for a renewal is on top. What has
     * no last day comes after, and what was left to expire at the end.
     */
    protected function sorts(): array
    {
        return [
            'expires_on' => fn (Builder $query) => $query
                ->orderByRaw('intentionally_expired_at IS NOT NULL')
                ->orderByRaw('expires_on IS NULL')
                ->orderBy('expires_on'),
            'title' => 'title',
            'created_at' => 'created_at',
        ];
    }

    protected function defaultSort(): string
    {
        return 'expires_on';
    }

    protected function filters(): array
    {
        return [
            'category' => [Rule::enum(LegalDocumentCategory::class)],
            'status' => [Rule::enum(LegalDocumentStatus::class)],
            'expiring_within_days' => ['integer', 'between:0,3650'],
        ];
    }

    /**
     * @param  Builder<LegalDocument>  $query
     * @return Builder<LegalDocument>
     */
    private function expiringWithin(Builder $query, int $days): Builder
    {
        $today = app(BusinessCalendar::class)->today();

        return $query
            ->whereNull('intentionally_expired_at')
            ->whereBetween('expires_on', [$today, CarbonImmutable::parse($today)->addDays($days)->toDateString()]);
    }
}

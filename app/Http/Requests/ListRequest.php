<?php

namespace App\Http\Requests;

use App\Support\BusinessCalendar;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

/**
 * The contract's shared list parameters: page, per_page, q, from, to and sort.
 * Each list endpoint extends this and names the sorts it allows.
 */
abstract class ListRequest extends FormRequest
{
    private const int DEFAULT_PER_PAGE = 20;

    private const int MAX_PER_PAGE = 100;

    /**
     * Allowed sorts. A column can be sorted both ways (`name`, `-name`); a
     * closure is a named order such as `pending_first` and takes no prefix.
     *
     * @return array<string, string|Closure(Builder<covariant Model>): mixed>
     */
    abstract protected function sorts(): array;

    /**
     * The `sort` used when the client sends none, such as `-created_at`.
     */
    abstract protected function defaultSort(): string;

    /**
     * Rules for the endpoint's own filters.
     *
     * @return array<string, mixed>
     */
    protected function filters(): array
    {
        return [];
    }

    /**
     * Names of the filters that take several values. The contract's clients
     * repeat the name (`kind=A&kind=B`), of which PHP keeps only the last.
     *
     * @return list<string>
     */
    protected function listFilters(): array
    {
        return [];
    }

    /**
     * Names of the yes-or-no filters. Clients write them as `true` and `false`.
     *
     * @return list<string>
     */
    protected function booleanFilters(): array
    {
        return [];
    }

    protected function prepareForValidation(): void
    {
        $values = [];

        foreach (explode('&', (string) $this->server('QUERY_STRING')) as $pair) {
            [$name, $value] = [...explode('=', $pair, 2), ''];
            $name = preg_replace('/\[\d*\]$/', '', urldecode($name));

            if (in_array($name, $this->listFilters(), true)) {
                $values[$name][] = urldecode($value);
            }
        }

        foreach ($this->booleanFilters() as $name) {
            $value = $this->query($name);

            if ($value === 'true' || $value === 'false') {
                $values[$name] = $value === 'true' ? '1' : '0';
            }
        }

        // Not merge(): that fills the body when the client sends a JSON header.
        $this->query->add($values);
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? self::DEFAULT_PER_PAGE);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->filters(),
            'page' => ['integer', 'min:1'],
            'per_page' => ['integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['date_format:Y-m-d'],
            'to' => ['date_format:Y-m-d', Rule::when($this->filled('from'), 'after_or_equal:from')],
            'sort' => ['string', Rule::in($this->allowedSorts())],
        ];
    }

    /**
     * Matches `q` anywhere in any of the columns.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     * @return Builder<TModel>
     */
    public function applySearch(Builder $query, array $columns): Builder
    {
        $term = $this->validated('q');

        if ($term === null) {
            return $query;
        }

        return $query->whereAny($columns, 'like', '%'.addcslashes($term, '%_\\').'%');
    }

    /**
     * Limits a timestamp column to `from` and `to`, both inclusive business days.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function applyPeriod(Builder $query, string $column): Builder
    {
        $calendar = app(BusinessCalendar::class);
        $from = $this->validated('from');
        $to = $this->validated('to');

        return $query
            ->when($from !== null, fn (Builder $query) => $query->where($column, '>=', $calendar->startOfDay($from)))
            ->when($to !== null, fn (Builder $query) => $query->where($column, '<', $calendar->endOfDay($to)));
    }

    /**
     * Sorts and paginates. The key breaks ties, so no row repeats or goes
     * missing between pages.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return LengthAwarePaginator<int, TModel>
     */
    public function paginate(Builder $query): LengthAwarePaginator
    {
        $sort = $this->validated('sort') ?? $this->defaultSort();
        $order = $this->sorts()[ltrim($sort, '-')];
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        if ($order instanceof Closure) {
            $order($query);
            $direction = 'desc';
        } else {
            $query->orderBy($order, $direction);
        }

        return $query
            ->orderBy($query->getModel()->getQualifiedKeyName(), $direction)
            ->paginate($this->perPage())
            ->appends($this->query());
    }

    /**
     * @return list<string>
     */
    private function allowedSorts(): array
    {
        $allowed = [];

        foreach ($this->sorts() as $name => $order) {
            $allowed[] = $name;

            if (is_string($order)) {
                $allowed[] = '-'.$name;
            }
        }

        return $allowed;
    }
}

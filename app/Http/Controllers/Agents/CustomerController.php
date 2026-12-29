<?php

namespace App\Http\Controllers\Agents;

use App\Actions\SaveCustomer;
use App\Enums\VisitPointReviewState;
use App\Enums\VisitPointStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agents\LinkSuggestionsRequest;
use App\Http\Requests\Agents\ListCustomersRequest;
use App\Http\Requests\Agents\SaveCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Http\Resources\UserRefResource;
use App\Models\Customer;
use App\Models\User;
use App\Models\VisitPoint;
use App\Support\ArabicName;
use Closure;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomerController extends Controller
{
    private const float SIMILAR_FROM = 0.6;

    private const int SUGGESTIONS = 3;

    private const string UNPAID = 'openDeliveries as unpaid_value';

    public function index(ListCustomersRequest $request, #[CurrentUser] User $viewer): AnonymousResourceCollection
    {
        $customers = $request->applyFilters(Customer::query()->visibleTo($viewer))->with(Customer::RELATIONS)->with($this->lastVisit())->withSum(self::UNPAID, 'estimated_value');

        return CustomerResource::collection($request->paginate($customers));
    }

    public function store(SaveCustomerRequest $request, SaveCustomer $customers, #[CurrentUser] User $user): JsonResponse
    {
        $customer = $customers->create($user, $request->validated());

        return (new CustomerResource($this->loaded($customer)))->response()->setStatusCode(201);
    }

    public function show(int $id, #[CurrentUser] User $viewer): CustomerResource
    {
        return new CustomerResource($this->loaded(Customer::query()->visibleTo($viewer)->findOrFail($id)));
    }

    public function update(SaveCustomerRequest $request, SaveCustomer $customers): CustomerResource
    {
        $customer = $customers->update($request->customer(), $request->validated());

        return new CustomerResource($this->loaded($customer));
    }

    /**
     * Visit points of the governorate that may be the pharmacy being added,
     * the closest names first.
     */
    public function linkSuggestions(LinkSuggestionsRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $governorateId = $request->integer('governorate_id');

        // Nothing from outside the agency's governorates.
        if (! in_array($governorateId, $user->agent?->governorates->modelKeys() ?? [], true)) {
            return new JsonResponse(['data' => []]);
        }

        $name = $request->string('name')->toString();

        $suggestions = VisitPoint::query()
            ->where('governorate_id', $governorateId)
            ->where('status', VisitPointStatus::Active)
            ->where('review_state', '!=', VisitPointReviewState::Rejected)
            ->whereDoesntHave('customer')
            ->get()
            ->map(fn (VisitPoint $point): array => ['point' => $point, 'similarity' => ArabicName::similarity($name, $point->name)])
            ->where('similarity', '>=', self::SIMILAR_FROM)
            ->sortByDesc('similarity')
            ->take(self::SUGGESTIONS);

        (new Collection($suggestions->pluck('point')))->load('creator');

        $suggestions = $suggestions->map(fn (array $match): array => [
            'visit_point_id' => $match['point']->id,
            'name' => $match['point']->name,
            'address' => $match['point']->address,
            'similarity' => round($match['similarity'], 2),
            'created_by' => new UserRefResource($match['point']->creator),
        ]);

        return new JsonResponse(['data' => $suggestions->values()]);
    }

    /**
     * When the linked point was last visited, rejected visits aside.
     *
     * @return array<string, Closure>
     */
    private function lastVisit(): array
    {
        return ['visitPoint' => fn (Relation $point) => $point->addSelect(['visit_points.*', 'last_visit_at' => VisitPoint::lastVisitAt()])];
    }

    private function loaded(Customer $customer): Customer
    {
        return $customer->load(Customer::RELATIONS)->load($this->lastVisit())->loadSum(self::UNPAID, 'estimated_value');
    }
}

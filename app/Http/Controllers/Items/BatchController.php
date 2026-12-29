<?php

namespace App\Http\Controllers\Items;

use App\Actions\SuspendBatch;
use App\Http\Controllers\Controller;
use App\Http\Requests\Batches\ListBatchesRequest;
use App\Http\Requests\Batches\RecallReasonRequest;
use App\Http\Requests\Batches\RecallTraceRequest;
use App\Http\Resources\BatchResource;
use App\Http\Resources\LocationRefResource;
use App\Http\Resources\UserRefResource;
use App\Http\Resources\UserResource;
use App\Models\Batch;
use App\Models\User;
use App\Support\Recalls\RecallReport;
use App\Support\Recalls\RecallTrace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class BatchController extends Controller
{
    public function index(ListBatchesRequest $request): AnonymousResourceCollection
    {
        return BatchResource::collection($request->paginate($request->applyFilters($this->batches())));
    }

    public function show(int $id): BatchResource
    {
        return new BatchResource($this->batches()->findOrFail($id));
    }

    public function suspend(int $id, RecallReasonRequest $request, SuspendBatch $batches, #[CurrentUser] User $user): BatchResource
    {
        $batches->suspend($user, Batch::query()->findOrFail($id), $request->string('reason')->value());

        return $this->show($id);
    }

    public function unsuspend(int $id, RecallReasonRequest $request, SuspendBatch $batches, #[CurrentUser] User $user): BatchResource
    {
        $batches->unsuspend($user, Batch::query()->findOrFail($id), $request->string('reason')->value());

        return $this->show($id);
    }

    public function recallTrace(int $id, RecallTraceRequest $request, RecallTrace $trace, RecallReport $report): Response
    {
        $batch = $this->batches()->findOrFail($id);
        $format = $request->validated('format') ?? 'json';

        if ($format === 'json') {
            return new JsonResponse(['data' => [
                'batch' => new BatchResource($batch),
                'generated_at' => now(),
                'holders' => array_map(
                    fn (array $holder): array => [...$holder, 'location' => new LocationRefResource($holder['location'])],
                    $trace->holders($batch),
                ),
                'customer_deliveries' => array_map(
                    fn (array $line): array => [
                        ...$line,
                        'agent' => ['id' => $line['agent']->id, 'name' => $line['agent']->name, 'governorates' => UserResource::governorates($line['agent'])],
                        'delivered_at' => $line['delivered_at']->toIso8601ZuluString(),
                    ],
                    $trace->customerDeliveries($batch),
                ),
                'visit_distributions' => array_map(
                    fn (array $line): array => [
                        ...$line,
                        'rep' => new UserRefResource($line['rep']),
                        'at' => $line['at']->toIso8601ZuluString(),
                    ],
                    $trace->visitDistributions($batch),
                ),
                'suspended_at' => $batch->suspended_at,
                'customer_returns' => array_map(
                    fn (array $line): array => [
                        ...$line,
                        'agent' => ['id' => $line['agent']->id, 'name' => $line['agent']->name, 'governorates' => UserResource::governorates($line['agent'])],
                        'at' => $line['at']->toIso8601ZuluString(),
                    ],
                    $trace->customerReturns($batch),
                ),
            ]]);
        }

        $content = $format === 'pdf' ? $report->pdf($batch) : $report->xlsx($batch);
        $name = $report->filename($batch, $format);

        return response()->streamDownload(
            function () use ($content): void {
                echo $content;
            },
            $name,
            ['Content-Type' => $format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    /**
     * @return Builder<Batch>
     */
    private function batches(): Builder
    {
        return Batch::query()->withTotals()->with(['item', 'suspender']);
    }
}

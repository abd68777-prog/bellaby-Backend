<?php

namespace App\Http\Controllers\Legal;

use App\Actions\SaveLegalDocument;
use App\Http\Controllers\Controller;
use App\Http\Requests\LegalDocuments\AddVersionRequest;
use App\Http\Requests\LegalDocuments\ListLegalDocumentsRequest;
use App\Http\Requests\LegalDocuments\MarkIntentionalExpiryRequest;
use App\Http\Requests\LegalDocuments\StoreLegalDocumentRequest;
use App\Http\Requests\LegalDocuments\UpdateLegalDocumentRequest;
use App\Http\Resources\LegalDocumentResource;
use App\Models\LegalDocument;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LegalDocumentController extends Controller
{
    public function index(ListLegalDocumentsRequest $request): AnonymousResourceCollection
    {
        return LegalDocumentResource::collection($request->paginate(
            $request->applyFilters(LegalDocument::query()->withStatus())->with(LegalDocument::RELATIONS),
        ));
    }

    public function store(StoreLegalDocumentRequest $request, SaveLegalDocument $documents, #[CurrentUser] User $user): JsonResponse
    {
        return $this->resource($documents->create($user, $request->validated()))->response()->setStatusCode(201);
    }

    /**
     * Takes the document from the URL, as the `log-access` middleware needs it.
     */
    public function show(LegalDocument $document): LegalDocumentResource
    {
        return $this->resource($document);
    }

    public function update(int $id, UpdateLegalDocumentRequest $request, SaveLegalDocument $documents): LegalDocumentResource
    {
        return $this->resource($documents->update(LegalDocument::query()->findOrFail($id), $request->validated()));
    }

    public function addVersion(int $id, AddVersionRequest $request, SaveLegalDocument $documents, #[CurrentUser] User $user): LegalDocumentResource
    {
        return $this->resource($documents->addVersion($user, LegalDocument::query()->findOrFail($id), $request->validated()));
    }

    public function markIntentionalExpiry(int $id, MarkIntentionalExpiryRequest $request, SaveLegalDocument $documents, #[CurrentUser] User $user): LegalDocumentResource
    {
        return $this->resource($documents->markIntentionalExpiry($user, LegalDocument::query()->findOrFail($id), $request->validated('reason')));
    }

    /**
     * Read again, for its status.
     */
    private function resource(LegalDocument $document): LegalDocumentResource
    {
        return new LegalDocumentResource(LegalDocument::query()->withStatus()->with(LegalDocument::RELATIONS)->findOrFail($document->id));
    }
}

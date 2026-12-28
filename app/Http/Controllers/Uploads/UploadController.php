<?php

namespace App\Http\Controllers\Uploads;

use App\Actions\StoreUpload;
use App\Enums\UploadPurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Uploads\StoreUploadRequest;
use App\Http\Resources\UploadResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

class UploadController extends Controller
{
    public function store(StoreUploadRequest $request, StoreUpload $uploads, #[CurrentUser] User $user): JsonResponse
    {
        /** @var UploadPurpose $purpose */
        $purpose = $request->enum('purpose', UploadPurpose::class);
        $visit = $purpose === UploadPurpose::VisitPhoto ? $request->string('visit_client_uuid')->toString() : null;

        $upload = $uploads->handle($user, $request->file('file'), $purpose, $visit);

        return (new UploadResource($upload))->response()->setStatusCode(201);
    }
}

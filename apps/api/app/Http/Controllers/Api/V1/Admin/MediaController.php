<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\MasterData\Services\MediaService;
use App\Http\Controllers\Controller;
use App\Http\Requests\UploadMediaRequest;
use App\Http\Resources\MediaFileResource;
use App\Models\MediaFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class MediaController extends Controller
{
    public function store(UploadMediaRequest $request, MediaService $media): JsonResponse
    {
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $mediaFile = $media->store($file, $request->user());

        return (new MediaFileResource($mediaFile))->response()->setStatusCode(201);
    }

    public function show(MediaFile $mediaFile): JsonResponse
    {
        return (new MediaFileResource($mediaFile))->response();
    }

    public function destroy(MediaFile $mediaFile): JsonResponse
    {
        $disk = Storage::disk($mediaFile->disk);
        $disk->delete($mediaFile->path);
        foreach (array_values((array) $mediaFile->variants) as $variant) {
            $disk->delete($variant);
        }
        $mediaFile->delete();

        return response()->json(['data' => null], 200);
    }
}
